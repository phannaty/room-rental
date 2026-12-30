<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Lease;
use App\Models\Renter;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** The same person was saved twice. */
class RenterMergeTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Lease $first;

    private Lease $second;

    private Renter $keep;

    private Renter $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 03:00:00');
        [$this->account, $this->owner] = $this->business();
        $this->first = $this->lease($this->account, start: true);
        $this->second = $this->lease($this->account, number: '102', start: true);
        [$this->keep, $this->other] = $this->within($this->account, fn () => [$this->first->mainRenter, $this->second->mainRenter]);
        $this->change($this->other, ['name' => 'Renter 101']);
        $this->actingAs($this->owner);
    }

    public function test_everything_moves_and_the_duplicate_is_deleted(): void
    {
        $this->change($this->other, ['phone' => '+85512345678', 'nationality' => 'Khmer', 'id_type' => 'passport', 'id_number' => 'N123']);
        $photo = $this->within($this->account, fn () => $this->other->documents()->create(['kind' => 'id_photo', 'private_path' => 'x.jpg']));
        $deposit = $this->within($this->account, fn () => $this->second->deposits()->create(['type' => 'received', 'amount' => 5000, 'currency' => 'USD', 'happened_on' => '2027-01-01']));

        $this->merge()->assertRedirect("/renters/{$this->keep->ulid}")->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('renters', ['id' => $this->other->id]);
        $this->assertDatabaseHas('leases', ['id' => $this->second->id, 'main_renter_id' => $this->keep->id]);
        $this->assertDatabaseHas('lease_occupants', ['lease_id' => $this->second->id, 'renter_id' => $this->keep->id]);
        $this->assertDatabaseHas('documents', ['id' => $photo->id, 'renter_id' => $this->keep->id]);
        $this->assertDatabaseHas('deposit_entries', ['id' => $deposit->id, 'lease_id' => $this->second->id]);
        // Empty details are filled in from the duplicate.
        $kept = $this->fresh();
        $this->assertSame(['+85512345678', 'Khmer', 'passport', 'N123'], [$kept->phone, $kept->nationality, $kept->id_type->value, $kept->id_number]);
        $this->get("/renters/{$this->keep->ulid}")->assertInertia(fn (Page $page) => $page->has('stays', 2)->has('documents', 1));
        $this->get("/leases/{$this->second->ulid}")->assertOk();
        $this->get("/renters/{$this->other->ulid}")->assertNotFound();
        $this->merge()->assertNotFound();
    }

    public function test_different_details_must_be_chosen(): void
    {
        $this->change($this->keep, ['name' => 'Dara', 'phone' => '+85512000001', 'nationality' => 'Khmer']);
        $this->change($this->other, ['name' => 'Sok Dara', 'phone' => '+85512000002', 'nationality' => 'Khmer']);

        $this->get($this->url().'?with='.$this->other->ulid)->assertInertia(fn (Page $page) => $page->where('conflicts', ['name', 'phone'])->where('different_ids', false));
        $this->merge()->assertSessionHasErrors(['name', 'phone']);
        $this->merge(['name' => 'both', 'phone' => ['keep']])->assertSessionHasErrors(['name', 'phone']);
        $this->assertDatabaseCount('renters', 2);

        $this->merge(['name' => 'other', 'phone' => 'keep'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['Sok Dara', '+85512000001'], [$this->fresh()->name, $this->fresh()->phone]);
    }

    public function test_different_id_numbers_need_a_tick_and_stay_out_of_the_log(): void
    {
        $this->change($this->keep, ['id_type' => 'national_id', 'id_number' => '010 111 222']);
        $this->change($this->other, ['id_type' => 'passport', 'id_number' => 'N999']);

        $this->merge(['id' => 'other'])->assertSessionHasErrors('same_person');
        $this->assertDatabaseCount('renters', 2);
        $this->merge(['id' => 'other', 'same_person' => true])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['passport', 'N999'], [$this->fresh()->id_type->value, $this->fresh()->id_number]);
        $logs = $this->within($this->account, fn () => AuditLog::where('record_type', 'Renter')->get());
        $this->assertTrue($logs->contains('action', 'renter.deleted'));
        $this->assertStringNotContainsString('N999', $logs->toJson());
        $this->assertStringNotContainsString('010 111 222', $logs->toJson());
        $merged = $logs->firstWhere('action', 'renter.merged');
        $this->assertSame([$this->keep->id, $this->owner->id, 'Renter 101', 0], [$merged->record_id, $merged->user_id, $merged->after['duplicate'], $merged->after['files']]);
        $this->assertStringContainsString('102', $merged->after['rooms']);
        $this->get('/activity')->assertOk();
    }

    public function test_the_same_id_written_differently_is_not_a_warning(): void
    {
        $this->change($this->keep, ['id_type' => 'national_id', 'id_number' => '010 111 222']);
        $this->change($this->other, ['id_type' => 'national_id', 'id_number' => '០១០១១១២២២']);
        $this->merge()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('010 111 222', $this->fresh()->id_number);
    }

    public function test_two_people_living_in_one_room_are_refused_until_one_moves_out(): void
    {
        $stay = $this->within($this->account, fn () => $this->first->occupants()->create(['renter_id' => $this->other->id, 'moved_in' => '2027-01-02']));
        $this->get($this->url().'?with='.$this->other->ulid)->assertInertia(fn (Page $page) => $page->where('shared_room', fn ($room) => str_contains($room, '101')));
        $this->merge()->assertSessionHasErrors('with');
        $this->assertDatabaseCount('renters', 2);

        $this->post("/occupants/{$stay->ulid}/leave", ['moved_out' => '2027-01-05'])->assertRedirect()->assertSessionHasNoErrors();
        $this->merge()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lease_occupants', 3);
        $this->get("/leases/{$this->first->ulid}")->assertOk();
    }

    public function test_telegram_moves_only_when_the_kept_renter_has_none(): void
    {
        DB::table('renters')->where('id', $this->other->id)->update(['telegram_chat_id' => '222']);
        $page = $this->url().'?with='.$this->other->ulid;
        $this->get($page)->assertInertia(fn (Page $page) => $page->where('telegram', 'moves'));
        DB::table('renters')->where('id', $this->keep->id)->update(['telegram_chat_id' => '111']);
        $this->get($page)->assertInertia(fn (Page $page) => $page->where('telegram', 'stops'));

        DB::table('renters')->where('id', $this->keep->id)->update(['telegram_chat_id' => null]);
        $this->merge()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('222', $this->fresh()->telegram_chat_id);
    }

    public function test_when_both_have_telegram_the_kept_one_stays(): void
    {
        DB::table('renters')->where('id', $this->other->id)->update(['telegram_chat_id' => '222']);
        DB::table('renters')->where('id', $this->keep->id)->update(['telegram_chat_id' => '111']);
        $this->merge()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('111', $this->fresh()->telegram_chat_id);
    }

    public function test_the_list_shows_likely_duplicates(): void
    {
        $this->within($this->account, fn () => Renter::create(['name' => 'Somebody else']));
        $this->get($this->url())->assertInertia(fn (Page $page) => $page->component('Renters/Merge')->where('other', null)
            ->has('renters', 2)->where('renters.0.likely', true)->where('renters.1.likely', false));
    }

    public function test_a_wrong_choice_is_not_found(): void
    {
        [$stranger] = $this->business('Other');
        $theirs = $this->within($stranger, fn () => Renter::create(['name' => 'Renter 101']));

        foreach ([$theirs->ulid, $this->keep->ulid, 'x', '', ['x']] as $with) {
            $this->get($this->url().'?'.http_build_query(['with' => $with]))->assertNotFound();
            $this->post($this->url(), ['with' => $with])->assertNotFound();
        }
        $this->post($this->url())->assertNotFound();
        $this->assertDatabaseCount('renters', 3);
    }

    public function test_only_an_owner_can_merge(): void
    {
        foreach ([Role::Manager, Role::Caretaker] as $role) {
            $member = $this->member($this->account, $role);
            // Even a caretaker of this building.
            $this->within($this->account, fn () => $this->first->room->building->caretakers()->attach($member->id, ['account_id' => $this->account->id]));
            $this->actingAs($member);
            $this->get($this->url())->assertForbidden();
            $this->merge()->assertForbidden();
        }
        $this->assertDatabaseCount('renters', 2);
    }

    private function url(): string
    {
        return "/renters/{$this->keep->ulid}/merge";
    }

    private function merge(array $form = [])
    {
        return $this->post($this->url(), ['with' => $this->other->ulid, ...$form]);
    }

    private function change(Renter $renter, array $details): void
    {
        $this->within($this->account, fn () => $renter->update($details));
    }

    private function fresh(): Renter
    {
        return $this->within($this->account, fn () => Renter::findOrFail($this->keep->id));
    }
}
