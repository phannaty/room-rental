<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\DepositEntry;
use App\Models\Document;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Models\LeaseRent;
use App\Models\Renter;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use LogicException;
use Tests\TestCase;

class LeaseTest extends TestCase
{
    private Account $account;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // 20:00 UTC on 9 January is already 10 January in Phnom Penh.
        $this->travelTo('2027-01-09 20:00:00');
        [$this->account, $this->owner] = $this->business();
    }

    public function test_a_lease_starts_as_a_draft_and_then_occupies_the_room(): void
    {
        $building = $this->building($this->account);
        $room = $this->room($building);

        $this->actingAs($this->owner)->get("/rooms/{$room->ulid}/leases/create")
            ->assertInertia(fn (Page $page) => $page->where('defaults.starts_on', '2027-01-10')->where('defaults.rent', '50.00'));
        $this->post("/rooms/{$room->ulid}/leases", $this->leaseForm())->assertRedirect()->assertSessionHasNoErrors();
        $lease = $this->within($this->account, fn () => Lease::firstOrFail());

        $this->get('/')->assertInertia(fn (Page $page) => $page->where('buildings.0.vacant', 1));
        $this->post("/leases/{$lease->ulid}/start", $this->startForm())->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('buildings.0.vacant', 0));
        $this->get("/buildings/{$building->ulid}")->assertInertia(fn (Page $page) => $page->where('rooms.0.renter', 'Vanna'));
        $this->get("/rooms/{$room->ulid}")->assertInertia(fn (Page $page) => $page->where('room.occupied', true)->has('leases', 1));
        $this->assertDatabaseHas('renters', ['name' => 'Vanna', 'phone' => '+85512999888']);
        $this->assertDatabaseHas('lease_rents', ['lease_id' => $lease->id, 'amount' => 5000, 'starts_on' => '2027-01-01']);
    }

    public function test_a_failed_form_does_not_leave_a_new_renter_behind(): void
    {
        $room = $this->room($this->building($this->account));
        $this->actingAs($this->owner);

        $this->post("/rooms/{$room->ulid}/leases", $this->leaseForm(['ends_on' => '2026-01-01']))->assertSessionHasErrors('ends_on');
        $this->post("/rooms/{$room->ulid}/leases", $this->leaseForm(['rent' => '0']))->assertSessionHasErrors('rent');
        $this->post("/rooms/{$room->ulid}/leases", $this->leaseForm(['renter' => 'nobody']))->assertSessionHasErrors('renter');
        $this->post("/rooms/{$room->ulid}/leases", $this->leaseForm(['new_name' => '']))->assertSessionHasErrors('new_name');
        $this->post("/rooms/{$room->ulid}/leases", $this->leaseForm(['is_special' => true]))->assertSessionHasErrors('rent_locked_until');
        $this->assertDatabaseCount('renters', 0);
        $this->assertDatabaseCount('leases', 0);
    }

    public function test_a_room_has_one_active_lease(): void
    {
        $first = $this->lease($this->account, start: true);
        $second = $this->within($this->account, function () use ($first) {
            $lease = new Lease(['starts_on' => '2027-01-01', 'rent' => 1, 'currency' => 'USD']);
            $lease->forceFill(['room_id' => $first->room_id, 'main_renter_id' => $first->main_renter_id])->save();

            return $lease;
        });

        $this->actingAs($this->owner)->post("/leases/{$second->ulid}/start", $this->startForm())->assertSessionHasErrors('lease');

        // Even code that skips every check is stopped by the database.
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('leases')->where('id', $second->id)->update(['status' => 'active']);
    }

    public function test_a_lease_cannot_start_in_a_room_under_repair_and_an_occupied_room_cannot_be_retired(): void
    {
        $lease = $this->lease($this->account);
        DB::table('rooms')->update(['status' => 'repair']);
        $this->actingAs($this->owner)->post("/leases/{$lease->ulid}/start", $this->startForm())->assertSessionHasErrors('lease');

        DB::table('rooms')->update(['status' => 'active']);
        $this->post("/leases/{$lease->ulid}/start", $this->startForm())->assertRedirect()->assertSessionHasNoErrors();
        $form = ['number' => '101', 'floor' => 1, 'rent' => '50', 'currency' => 'USD'];
        $room = $this->within($this->account, fn () => $lease->room);
        $this->put("/rooms/{$room->ulid}", [...$form, 'status' => 'retired'])->assertSessionHasErrors('status');
        $this->put("/rooms/{$room->ulid}", [...$form, 'status' => 'repair'])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_only_a_draft_can_change_its_terms(): void
    {
        $lease = $this->lease($this->account);
        $form = [...$this->leaseForm(['rent' => '70', 'starts_on' => '2027-01-05'])];

        $this->actingAs($this->owner)->get("/leases/{$lease->ulid}/edit")->assertOk();
        $this->put("/leases/{$lease->ulid}", $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leases', ['id' => $lease->id, 'rent' => 7000]);
        $this->assertDatabaseHas('lease_occupants', ['lease_id' => $lease->id, 'moved_in' => '2027-01-05']);

        $this->post("/leases/{$lease->ulid}/start", $this->startForm())->assertRedirect()->assertSessionHasNoErrors();
        $this->put("/leases/{$lease->ulid}", [...$form, 'rent' => '99', 'ends_on' => '2028-01-01', 'vehicles' => 2])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leases', ['id' => $lease->id, 'rent' => 7000, 'ends_on' => '2028-01-01']);
    }

    public function test_ending_a_lease_moves_everyone_out_and_frees_the_room(): void
    {
        $lease = $this->lease($this->account, start: true);
        $this->actingAs($this->owner)->post("/leases/{$lease->ulid}/end", ['ended_on' => '2027-01-11'])->assertSessionHasErrors('ended_on');
        $this->post("/leases/{$lease->ulid}/end", ['ended_on' => '2027-01-10'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('leases', ['id' => $lease->id, 'status' => 'ended', 'ended_on' => '2027-01-10']);
        $this->assertDatabaseMissing('lease_occupants', ['moved_out' => null]);
        $this->get("/leases/{$lease->ulid}/edit")->assertNotFound();
        $this->post("/leases/{$lease->ulid}/end", ['ended_on' => '2027-01-10'])->assertSessionHasErrors('lease');
        $this->post("/leases/{$lease->ulid}/occupants", ['renter' => 'new', 'new_name' => 'X', 'moved_in' => '2027-01-10'])->assertSessionHasErrors('renter');
    }

    public function test_several_people_and_charges_are_handled_together(): void
    {
        $draft = $this->lease($this->account);
        $running = $this->lease($this->account, number: '102', start: true);
        $this->actingAs($this->owner);

        foreach ([$draft, $running] as $lease) {
            foreach (['A', 'B'] as $name) {
                $this->post("/leases/{$lease->ulid}/occupants", ['renter' => 'new', 'new_name' => $name, 'moved_in' => '2027-01-01'])->assertRedirect()->assertSessionHasNoErrors();
                $this->post("/leases/{$lease->ulid}/charges", ['name' => $name, 'amount' => '1', 'currency' => 'USD', 'basis' => 'room'])->assertRedirect()->assertSessionHasNoErrors();
            }
            $this->get("/leases/{$lease->ulid}")->assertOk();
        }

        $this->put("/leases/{$draft->ulid}", $this->leaseForm(['starts_on' => '2027-01-03']))->assertRedirect()->assertSessionHasNoErrors();
        $this->delete("/leases/{$draft->ulid}")->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/leases/{$running->ulid}/end", ['ended_on' => '2027-01-10'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lease_occupants', 3);
        $this->assertDatabaseMissing('lease_occupants', ['moved_out' => null]);
        $this->assertDatabaseMissing('lease_charges', ['stopped_on' => null]);
        $this->get('/activity')->assertOk();
    }

    public function test_cancelling_a_draft_removes_it_unless_money_is_attached(): void
    {
        $empty = $this->lease($this->account);
        $this->actingAs($this->owner)->delete("/leases/{$empty->ulid}")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('leases', 0);

        $paid = $this->lease($this->account, number: '102');
        $this->post("/leases/{$paid->ulid}/deposits", $this->depositForm())->assertRedirect()->assertSessionHasNoErrors();
        $this->delete("/leases/{$paid->ulid}")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('leases', ['id' => $paid->id, 'status' => 'ended']);
        $this->assertDatabaseCount('deposit_entries', 1);

        $running = $this->lease($this->account, number: '103', start: true);
        $this->delete("/leases/{$running->ulid}")->assertSessionHasErrors('lease');
    }

    public function test_roommates_share_a_lease(): void
    {
        $lease = $this->lease($this->account, start: true);
        $url = "/leases/{$lease->ulid}/occupants";
        $main = $this->within($this->account, fn () => $lease->mainRenter);

        $this->actingAs($this->owner)->post($url, ['renter' => $main->ulid, 'moved_in' => '2027-01-10'])->assertSessionHasErrors('renter');
        $this->post($url, ['renter' => 'new', 'new_name' => 'Roommate', 'moved_in' => '2027-01-08'])->assertRedirect()->assertSessionHasNoErrors();
        [$first, $second] = $this->within($this->account, fn () => $lease->occupants()->orderBy('id')->get()->all());

        $this->post("/occupants/{$second->ulid}/report", ['reported_on' => '2027-01-10'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/occupants/{$first->ulid}/leave", ['moved_out' => '2027-01-10'])->assertSessionHasErrors('moved_out');
        $this->post("/occupants/{$second->ulid}/leave", ['moved_out' => '2027-01-10'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('lease_occupants', ['id' => $second->id, 'moved_out' => '2027-01-10', 'reported_on' => '2027-01-10']);
    }

    public function test_rent_changes_apply_from_their_date(): void
    {
        $lease = $this->lease($this->account, start: true);
        $url = "/leases/{$lease->ulid}/rents";

        $this->actingAs($this->owner)->post($url, ['amount' => '60', 'starts_on' => '2027-01-01'])->assertSessionHasErrors('starts_on');
        $this->post($url, ['amount' => '60', 'starts_on' => '2027-02-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->within($this->account, function () use ($lease) {
            $lease = $lease->fresh();
            $this->assertSame(5000, $lease->rentOn('2027-01-31'));
            $this->assertSame(6000, $lease->rentOn('2027-02-01'));
        });

        [$first, $second] = $this->within($this->account, fn () => LeaseRent::orderBy('id')->get()->all());
        $this->post("/rents/{$first->ulid}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post("/rents/{$second->ulid}/void", ['reason' => 'Wrong amount'])->assertRedirect()->assertSessionHasNoErrors();
        $this->within($this->account, fn () => $this->assertSame(5000, $lease->fresh()->rentOn('2027-02-01')));
        $this->post($url, ['amount' => '55', 'starts_on' => '2027-02-01'])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_the_rent_of_a_locked_special_lease_cannot_go_up(): void
    {
        $lease = $this->lease($this->account, ['is_special' => true, 'rent_locked_until' => '2028-12-31'], start: true);
        $url = "/leases/{$lease->ulid}/rents";

        $this->actingAs($this->owner);
        $this->post($url, ['amount' => '60', 'starts_on' => '2027-06-01', 'approve' => true])->assertSessionHasErrors('amount');
        $this->post($url, ['amount' => '60', 'starts_on' => '2028-12-31'])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('lease_rents', 1);

        // It can go down, and it can go up after the lock.
        $this->post($url, ['amount' => '45', 'starts_on' => '2027-07-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, ['amount' => '70', 'starts_on' => '2029-01-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lease_rents', 3);
    }

    public function test_deposit_money_cannot_go_below_zero(): void
    {
        $lease = $this->lease($this->account, start: true);
        $url = "/leases/{$lease->ulid}/deposits";

        $this->actingAs($this->owner)->post($url, $this->depositForm())->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $this->depositForm(['type' => 'deducted', 'amount' => '20']))->assertSessionHasErrors('note');
        $this->post($url, $this->depositForm(['type' => 'deducted', 'amount' => '20', 'note' => 'Broken lock']))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $this->depositForm(['type' => 'refunded', 'amount' => '80.01']))->assertSessionHasErrors('amount');
        $this->post($url, $this->depositForm(['type' => 'refunded', 'amount' => '1000', 'currency' => 'KHR']))->assertSessionHasErrors('amount');

        // The deposit can still be returned after the lease ends, but no more can come in.
        $this->post("/leases/{$lease->ulid}/end", ['ended_on' => '2027-01-10'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $this->depositForm())->assertSessionHasErrors('type');
        $this->post($url, $this->depositForm(['type' => 'refunded', 'amount' => '80']))->assertRedirect()->assertSessionHasNoErrors();
        $this->within($this->account, fn () => $this->assertSame(['USD' => 0], $lease->fresh()->depositBalance()));

        $received = $this->within($this->account, fn () => DepositEntry::orderBy('id')->first());
        $this->post("/deposits/{$received->ulid}/void", ['reason' => 'Mistake'])->assertSessionHasErrors('reason');
    }

    public function test_voiding_keeps_the_row_with_who_and_why(): void
    {
        $lease = $this->lease($this->account, start: true);
        $this->actingAs($this->owner)->post("/leases/{$lease->ulid}/deposits", $this->depositForm());
        $entry = $this->within($this->account, fn () => DepositEntry::firstOrFail());

        $this->post("/deposits/{$entry->ulid}/void", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/deposits/{$entry->ulid}/void", ['reason' => 'Typed twice'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/deposits/{$entry->ulid}/void", ['reason' => 'Again'])->assertSessionHasErrors('reason');
        $this->assertDatabaseHas('deposit_entries', ['id' => $entry->id, 'voided_by' => $this->owner->id, 'void_reason' => 'Typed twice']);

        $log = $this->within($this->account, fn () => AuditLog::where('action', 'deposit_entry.voided')->firstOrFail());
        $this->assertSame('100.00 USD', $log->before['amount']);
        $this->within($this->account, fn () => $this->assertSame([], $lease->fresh()->depositBalance()));
    }

    public function test_money_rows_cannot_be_changed_or_deleted(): void
    {
        $this->lease($this->account, start: true);
        $rent = $this->within($this->account, fn () => LeaseRent::firstOrFail());

        foreach ([fn () => $rent->update(['amount' => 1]), fn () => $rent->delete()] as $change) {
            try {
                $this->within($this->account, $change);
                $this->fail('A money row was changed.');
            } catch (LogicException) {
                $this->assertDatabaseHas('lease_rents', ['id' => $rent->id, 'amount' => 5000]);
            }
        }
    }

    public function test_charges_are_stopped_not_deleted_while_the_lease_runs(): void
    {
        $lease = $this->lease($this->account, start: true);
        $form = ['name' => 'Parking', 'amount' => '20000', 'currency' => 'KHR', 'basis' => 'vehicle'];
        $this->actingAs($this->owner)->post("/leases/{$lease->ulid}/charges", $form)->assertRedirect()->assertSessionHasNoErrors();
        $charge = $this->within($this->account, fn () => LeaseCharge::firstOrFail());

        $this->post("/charges/{$charge->ulid}/stop")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('lease_charges', ['amount' => 20000, 'starts_on' => '2027-01-01', 'stopped_on' => '2027-01-10']);
    }

    public function test_id_numbers_are_encrypted_and_never_logged(): void
    {
        $form = ['name' => 'Vanna', 'phone' => '', 'nationality' => 'Khmer', 'id_type' => 'national_id', 'id_number' => '010203040'];
        $this->actingAs($this->owner)->post('/renters', $form)->assertRedirect()->assertSessionHasNoErrors();
        $renter = $this->within($this->account, fn () => Renter::firstOrFail());
        $this->put("/renters/{$renter->ulid}", [...$form, 'id_number' => '999888777'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('999888777', DB::table('renters')->value('id_number'));
        $this->assertStringNotContainsString('010203040', json_encode(DB::table('audit_logs')->get()));
        $this->assertStringNotContainsString('999888777', json_encode(DB::table('audit_logs')->get()));
        $this->get("/renters/{$renter->ulid}")->assertInertia(fn (Page $page) => $page->where('renter.id_number', '999888777'));
    }

    public function test_renters_are_found_by_name_or_phone(): void
    {
        $this->within($this->account, function () {
            Renter::create(['name' => 'Vanna', 'phone' => '+85512999888']);
            Renter::create(['name' => 'Bopha']);
        });

        $this->actingAs($this->owner);
        foreach (['vann', '012 999', '០១២៩៩៩'] as $search) {
            $this->get('/renters?q='.urlencode($search))->assertInertia(fn (Page $page) => $page->has('renters', 1)->where('renters.0.name', 'Vanna'));
        }
        $this->get('/renters')->assertInertia(fn (Page $page) => $page->has('renters', 2));
    }

    public function test_id_photos_are_private_and_every_opening_is_logged(): void
    {
        Storage::fake('local');
        $renter = $this->within($this->account, fn () => Renter::create(['name' => 'Vanna']));
        $url = "/renters/{$renter->ulid}/documents";
        $script = tempnam(sys_get_temp_dir(), 'id');
        file_put_contents($script, '<?php echo 1;');

        $this->actingAs($this->owner)->post($url, ['file' => new UploadedFile($script, 'id.jpg', 'image/jpeg', null, true)])->assertSessionHasErrors('file');
        $this->post($url, ['file' => UploadedFile::fake()->image('id.jpg')])->assertRedirect()->assertSessionHasNoErrors();
        $document = $this->within($this->account, fn () => Document::firstOrFail());
        Storage::disk('local')->assertExists($document->private_path);
        $this->assertStringStartsWith("accounts/{$this->account->id}/", $document->private_path);

        $response = $this->get("/documents/{$document->ulid}")->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.opened', 'user_id' => $this->owner->id, 'label' => 'Vanna']);

        $this->delete("/documents/{$document->ulid}")->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($document->private_path);
    }

    public function test_signed_agreements_show_on_the_renter_and_only_an_owner_deletes_them(): void
    {
        Storage::fake('local');
        $lease = $this->lease($this->account, start: true);
        $renter = $this->within($this->account, fn () => $lease->mainRenter);
        $manager = $this->member($this->account, Role::Manager);
        $page = "/renters/{$renter->ulid}";

        $this->actingAs($manager)->get($page)->assertInertia(fn (Page $p) => $p->has('agreements', 1)->has('agreements.0.files', 0));
        $this->post("/leases/{$lease->ulid}/documents", ['file' => UploadedFile::fake()->image('signed.jpg')])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("{$page}/documents", ['file' => UploadedFile::fake()->image('id.jpg')])->assertRedirect()->assertSessionHasNoErrors();
        [$agreement, $photo] = $this->within($this->account, fn () => Document::orderBy('id')->get()->all());
        $this->get($page)->assertInertia(fn (Page $p) => $p
            ->has('agreements.0.files', 1)->where('agreements.0.files.0.id', $agreement->ulid)->where('agreements.0.lease', $lease->ulid)
            ->has('documents', 1)->where('documents.0.id', $photo->ulid));

        $this->delete("/documents/{$agreement->ulid}")->assertForbidden();
        Storage::disk('local')->assertExists($agreement->private_path);
        $this->delete("/documents/{$photo->ulid}")->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->delete("/documents/{$agreement->ulid}")->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($agreement->private_path);
    }

    public function test_caretakers_see_running_leases_in_their_buildings_and_no_private_details(): void
    {
        Storage::fake('local');
        $mine = $this->lease($this->account, start: true);
        $draft = $this->lease($this->account, number: '102');
        $hidden = $this->lease($this->account, number: '201', start: true, house: 'Hidden');
        [$house, $renter, $hiddenRenter, $room, $hiddenRoom] = $this->within($this->account, function () use ($mine, $hidden) {
            $mine->mainRenter->update(['id_type' => 'passport', 'id_number' => 'N123']);

            return [$mine->room->building, $mine->mainRenter, $hidden->mainRenter, $mine->room, $hidden->room];
        });
        $caretaker = $this->member($this->account, Role::Caretaker);
        $this->within($this->account, fn () => $house->caretakers()->attach($caretaker->id, ['account_id' => $this->account->id]));
        $this->actingAs($this->owner)->post("/renters/{$renter->ulid}/documents", ['file' => UploadedFile::fake()->image('id.jpg')]);
        $this->post("/leases/{$mine->ulid}/documents", ['file' => UploadedFile::fake()->image('signed.jpg')]);
        $this->post("/leases/{$mine->ulid}/deposits", $this->depositForm());
        $document = $this->within($this->account, fn () => Document::firstOrFail());

        $this->actingAs($caretaker)->get('/renters')->assertInertia(fn (Page $page) => $page->has('renters', 1));
        $this->get("/renters/{$renter->ulid}")->assertInertia(fn (Page $page) => $page
            ->where('renter.id_number', null)->where('renter.id_type', null)->has('documents', 0)->has('agreements', 0));
        $this->get("/leases/{$mine->ulid}")->assertInertia(fn (Page $page) => $page->has('deposits', 0)->has('documents', 0)->has('renters', 0));
        $this->get("/rooms/{$room->ulid}")->assertOk();

        foreach (["/leases/{$draft->ulid}", "/leases/{$hidden->ulid}", "/renters/{$hiddenRenter->ulid}", "/rooms/{$hiddenRoom->ulid}"] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->get("/documents/{$document->ulid}")->assertForbidden();
        $this->get("/renters/{$renter->ulid}/edit")->assertForbidden();
        $this->post("/leases/{$mine->ulid}/end", ['ended_on' => '2027-01-10'])->assertForbidden();
        $this->post("/leases/{$mine->ulid}/deposits", $this->depositForm())->assertForbidden();
    }

    private function leaseForm(array $changes = []): array
    {
        return [...[
            'renter' => 'new', 'new_name' => 'Vanna', 'new_phone' => '012 999 888', 'starts_on' => '2027-01-01', 'ends_on' => '',
            'rent' => '50', 'currency' => 'USD', 'is_special' => false, 'certified_on' => '', 'rent_locked_until' => '',
        ], ...$changes];
    }

    private function startForm(): array
    {
        return ['bills_from' => '2027-01-05', 'electricity' => '', 'water' => '', 'vehicles' => 1];
    }

    private function depositForm(array $changes = []): array
    {
        return [...['type' => 'received', 'amount' => '100', 'currency' => 'USD', 'happened_on' => '2027-01-10', 'note' => ''], ...$changes];
    }
}
