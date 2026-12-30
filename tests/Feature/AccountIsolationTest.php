<?php

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Building;
use App\Models\Expense;
use App\Models\Renter;
use App\Support\InvoiceMaker;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/** One landlord must never reach another landlord's data. */
class AccountIsolationTest extends TestCase
{
    public function test_pages_of_another_business_are_not_found(): void
    {
        [, $owner] = $this->business('Mine');
        [$other] = $this->business('Other');
        $building = $this->building($other);
        $room = $this->room($building);
        $form = ['name' => 'Stolen', 'billing_day' => 1, 'due_days' => 1];

        $this->actingAs($owner);
        $this->get("/buildings/{$building->ulid}")->assertNotFound();
        $this->get("/buildings/{$building->ulid}/edit")->assertNotFound();
        $this->put("/buildings/{$building->ulid}", $form)->assertNotFound();
        $this->delete("/buildings/{$building->ulid}")->assertNotFound();
        $this->get("/buildings/{$building->ulid}/rooms/create")->assertNotFound();
        $this->get("/buildings/{$building->ulid}/direct-rooms")->assertNotFound();
        $this->put("/buildings/{$building->ulid}/direct-rooms", ['starts_on' => '2027-01-01', 'changes' => [['room' => $room->ulid, 'type' => 'water', 'direct' => true]]])->assertNotFound();
        $this->post("/buildings/{$building->ulid}/rooms", $this->roomForm())->assertNotFound();
        $this->get("/rooms/{$room->ulid}/edit")->assertNotFound();
        $this->put("/rooms/{$room->ulid}", $this->roomForm(['number' => '1', 'status' => 'active']))->assertNotFound();

        $this->assertDatabaseHas('buildings', ['id' => $building->id, 'name' => 'House A']);
        $this->assertDatabaseCount('rooms', 1);
        $this->assertDatabaseCount('room_meters', 0);
    }

    public function test_leases_renters_money_and_files_of_another_business_are_not_found(): void
    {
        [, $owner] = $this->business('Mine');
        [$other] = $this->business('Other');
        $lease = $this->lease($other, start: true);
        $house = $this->within($other, fn () => $lease->room->building);
        [$renter, $room, $occupant, $rent, $charge, $deposit, $document, $reading, $invoice] = $this->within($other, fn () => [
            $lease->mainRenter, $lease->room, $lease->occupants()->first(), $lease->rents()->first(),
            $lease->charges()->create(['name' => 'X', 'amount' => 1, 'currency' => 'USD', 'basis' => 'room', 'starts_on' => '2027-01-01']),
            $lease->deposits()->create(['type' => 'received', 'amount' => 1, 'currency' => 'USD', 'happened_on' => '2027-01-01']),
            $lease->documents()->create(['kind' => 'contract', 'private_path' => 'x.jpg']),
            $lease->readings()->create(['type' => 'water', 'value' => 1, 'read_on' => '2027-01-01']),
            $lease->invoices()->create([
                'number' => 1, 'renter_name' => 'X', 'room_title' => 'X', 'period_from' => '2027-01-01', 'period_to' => '2027-01-31', 'issued_on' => '2027-02-01',
                'due_on' => '2027-02-05', 'exchange_rate' => 4000, 'subtotal_usd' => 1, 'subtotal_khr' => 0, 'total_usd' => 1, 'total_khr' => 40,
            ]),
        ]);
        $payment = $this->within($other, fn () => $invoice->payments()->create(['method' => 'cash', 'amount' => 1, 'currency' => 'USD', 'value' => 1, 'paid_on' => '2027-02-01']));
        $advance = $this->within($other, fn () => $lease->advances()->create(['type' => 'received', 'method' => 'cash', 'amount' => 1, 'currency' => 'USD', 'exchange_rate' => 4000, 'value' => 4000, 'happened_on' => '2027-01-01']));
        $expense = $this->within($other, fn () => Expense::create(['type' => 'tax', 'amount' => 1, 'currency' => 'USD', 'exchange_rate' => 4000, 'value' => 4000, 'paid_on' => '2027-01-01', 'receipt_path' => 'x.jpg']));
        config(['services.telegram' => ['token' => 'x', 'username' => 'x_bot', 'webhook_secret' => 'x']]);
        $this->actingAs($owner);

        foreach ([
            "/rooms/{$room->ulid}", "/rooms/{$room->ulid}/leases/create", "/leases/{$lease->ulid}", "/leases/{$lease->ulid}/edit",
            "/renters/{$renter->ulid}", "/renters/{$renter->ulid}/edit", "/renters/{$renter->ulid}/merge", "/documents/{$document->ulid}",
            "/invoices/{$invoice->ulid}", "/buildings/{$house->ulid}/invoices", "/buildings/{$house->ulid}/readings",
            "/expenses/{$expense->ulid}/receipt", "/expenses?building={$house->ulid}", "/report?building={$house->ulid}",
        ] as $url) {
            $this->get($url)->assertNotFound();
        }
        foreach ([
            "/rooms/{$room->ulid}/leases", "/leases/{$lease->ulid}/start", "/leases/{$lease->ulid}/end", "/leases/{$lease->ulid}/rents",
            "/leases/{$lease->ulid}/occupants", "/leases/{$lease->ulid}/charges", "/leases/{$lease->ulid}/deposits", "/leases/{$lease->ulid}/documents",
            "/renters/{$renter->ulid}/documents", "/renters/{$renter->ulid}/merge", "/occupants/{$occupant->ulid}/report", "/occupants/{$occupant->ulid}/leave",
            "/rents/{$rent->ulid}/void", "/charges/{$charge->ulid}/stop", "/deposits/{$deposit->ulid}/void",
            "/leases/{$lease->ulid}/readings", "/readings/{$reading->ulid}/void", "/invoices/{$invoice->ulid}/void", "/invoices/{$invoice->ulid}/payments", "/payments/{$payment->ulid}/void", "/expenses/{$expense->ulid}/void",
            "/leases/{$lease->ulid}/advances", "/advances/{$advance->ulid}/void",
            "/invoices/{$invoice->ulid}/telegram", "/renters/{$renter->ulid}/telegram",
            "/buildings/{$house->ulid}/invoices", "/buildings/{$house->ulid}/readings",
        ] as $url) {
            $this->post($url, ['reason' => 'x'])->assertNotFound();
        }
        $this->put("/leases/{$lease->ulid}")->assertNotFound();
        $this->put("/renters/{$renter->ulid}", ['name' => 'Stolen'])->assertNotFound();
        $this->delete("/renters/{$renter->ulid}/telegram")->assertNotFound();
        $this->get('/expenses?month=2027-01')->assertInertia(fn (Page $page) => $page->has('expenses', 0)->where('summary.count', 0));
        $this->get('/debts')->assertInertia(fn (Page $page) => $page->has('invoices', 0));
        $this->delete("/leases/{$lease->ulid}")->assertNotFound();
        $this->delete("/documents/{$document->ulid}")->assertNotFound();
        $this->get('/renters')->assertInertia(fn (Page $page) => $page->has('renters', 0));
    }

    public function test_a_lease_cannot_use_a_renter_of_another_business(): void
    {
        [$mine, $owner] = $this->business('Mine');
        [$other] = $this->business('Other');
        $theirs = $this->within($other, fn () => Renter::create(['name' => 'Theirs']));
        $lease = $this->lease($mine, start: true);

        $this->actingAs($owner)->post("/leases/{$lease->ulid}/occupants", ['renter' => $theirs->ulid, 'moved_in' => '2027-01-01'])->assertSessionHasErrors('renter');

        $this->expectException(QueryException::class);
        DB::table('leases')->where('id', $lease->id)->update(['main_renter_id' => $theirs->id]);
    }

    public function test_lists_show_only_the_current_business(): void
    {
        [$mine, $owner] = $this->business('Mine');
        [$other] = $this->business('Other');
        $this->building($mine, 'My house');
        $this->room($this->building($other, 'Other house'));

        $this->actingAs($owner)->get('/')->assertInertia(fn (Page $page) => $page
            ->has('buildings', 1)->where('buildings.0.name', 'My house')->where('full_plan', null));
    }

    public function test_the_dashboard_counts_only_the_current_business(): void
    {
        $this->travelTo('2027-02-01 03:00:00');
        [, $owner] = $this->business('Mine');
        [$other, $otherOwner] = $this->business('Other');
        $other->forceFill(['exchange_rate' => 4000])->saveQuietly();
        $lease = $this->lease($other, ['ends_on' => '2027-02-10'], start: true);
        $waiting = $this->lease($other, number: '102', start: true);
        $invoice = $this->within($other, function () use ($lease) {
            app(InvoiceMaker::class)->makeAll($lease);

            return $lease->invoices()->sole();
        });
        $this->actingAs($otherOwner)->post("/invoices/{$invoice->ulid}/payments", ['method' => 'cash', 'amount' => '50', 'currency' => 'USD', 'paid_on' => '2027-02-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Page $page) => $page->where('dashboard.received.5.usd', 5000)->has('dashboard.payments', 1)->has('dashboard.to_bill', 1));

        $this->actingAs($owner)->withSession(['account_id' => $waiting->account_id])->get('/')->assertInertia(fn (Page $page) => $page
            ->where('account.name', 'Mine')->where('dashboard.rent', ['usd' => 0, 'khr' => 0])->where('dashboard.received.5.usd', 0)
            ->has('dashboard.payments', 0)->has('dashboard.to_bill', 0)->where('dashboard.ending.count', 0));
    }

    public function test_the_activity_log_shows_only_the_current_business(): void
    {
        [, $owner] = $this->business('Mine');
        [$other] = $this->business('Other');
        $this->building($other, 'Other house');

        $this->actingAs($owner)->get('/activity')->assertInertia(fn (Page $page) => $page
            ->has('logs', 2)->where('logs.1.label', 'Mine')); // the business and its owner
    }

    public function test_staff_of_another_business_cannot_be_opened_or_changed(): void
    {
        [, $owner] = $this->business('Mine');
        [$other] = $this->business('Other');
        $membership = $other->memberships()->where('user_id', $this->member($other, Role::Manager)->id)->first();

        $this->actingAs($owner)->get("/staff/{$membership->ulid}/edit")->assertNotFound();
        $this->put("/staff/{$membership->ulid}", ['role' => 'caretaker', 'active' => false])->assertNotFound();
        $this->assertSame(Role::Manager, $membership->fresh()->role);
    }

    public function test_a_caretaker_cannot_be_given_another_business_building(): void
    {
        [$mine, $owner] = $this->business('Mine');
        [$other] = $this->business('Other');
        $building = $this->building($other);
        $caretaker = $this->member($mine, Role::Caretaker);
        $membership = $mine->memberships()->where('user_id', $caretaker->id)->first();

        $this->actingAs($owner)->put("/staff/{$membership->ulid}", ['role' => 'caretaker', 'active' => true, 'buildings' => [$building->ulid]]);

        $this->assertDatabaseCount('building_users', 0);
    }

    public function test_a_user_cannot_switch_to_a_business_they_are_not_in(): void
    {
        [, $owner] = $this->business('Mine');
        [$other] = $this->business('Other');
        $ulid = $other->memberships()->first()->ulid;

        $this->actingAs($owner)->post("/businesses/{$ulid}/switch")->assertNotFound();
        $this->withSession(['account_id' => $other->id])->get('/')
            ->assertInertia(fn (Page $page) => $page->where('account.name', 'Mine'));
    }

    public function test_losing_membership_takes_effect_on_the_next_page(): void
    {
        [$account] = $this->business();
        $manager = $this->member($account, Role::Manager);
        $building = $this->building($account);

        $this->actingAs($manager)->get("/buildings/{$building->ulid}")->assertOk();
        DB::table('account_users')->where('user_id', $manager->id)->update(['status' => MembershipStatus::Inactive->value]);
        $this->get("/buildings/{$building->ulid}")->assertRedirect('/businesses');
    }

    public function test_a_suspended_business_cannot_be_used(): void
    {
        [$account, $owner] = $this->business();
        DB::table('accounts')->where('id', $account->id)->update(['status' => 'suspended']);

        $this->actingAs($owner)->get('/')->assertRedirect('/businesses');
    }

    public function test_queries_without_an_account_fail_instead_of_showing_everything(): void
    {
        $this->expectException(RuntimeException::class);
        Building::count();
    }

    public function test_a_row_cannot_be_created_for_another_account(): void
    {
        [$mine] = $this->business('Mine');
        [$other] = $this->business('Other');

        $this->expectException(LogicException::class);
        $this->within($mine, function () use ($other) {
            $building = new Building(['name' => 'X', 'billing_day' => 1, 'due_days' => 1]);
            $building->account_id = $other->id;
            $building->save();
        });
    }

    public function test_a_row_cannot_move_to_another_account(): void
    {
        [$mine] = $this->business('Mine');
        [$other] = $this->business('Other');
        $building = $this->building($mine);

        $this->expectException(LogicException::class);
        $this->within($mine, fn () => $building->forceFill(['account_id' => $other->id])->save());
    }

    public function test_the_database_itself_refuses_a_room_in_another_landlords_building(): void
    {
        [$mine] = $this->business('Mine');
        [$other] = $this->business('Other');
        $building = $this->building($other);

        $this->expectException(QueryException::class);
        DB::table('rooms')->insert([
            'ulid' => (string) Str::ulid(), 'account_id' => $mine->id, 'building_id' => $building->id,
            'number' => '1', 'default_rent' => 1, 'currency' => 'USD', 'status' => 'active',
        ]);
    }

    public function test_audit_logs_cannot_be_changed(): void
    {
        [$account] = $this->business();

        $this->expectException(LogicException::class);
        $this->within($account, fn () => AuditLog::first()->update(['label' => 'changed']));
    }
}
