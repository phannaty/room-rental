<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\MeterType;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Building;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MeterReading;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use LogicException;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Lease $lease;

    private Building $building;

    /** Rent is 50 USD, electricity 1000 riel, water 2000 riel, 4000 riel to the dollar, bills on day 1. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-01 03:00:00');
        [$this->account, $this->owner] = $this->business();
        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->lease = $this->lease($this->account);
        $this->building = $this->within($this->account, fn () => $this->lease->room->building);
        $this->price('electricity', 1000);
        $this->price('water', 2000);
        $this->actingAs($this->owner);
    }

    public function test_the_meters_and_vehicles_are_recorded_on_move_in_day(): void
    {
        $url = "/leases/{$this->lease->ulid}/start";
        $this->post($url, ['bills_from' => '2027-01-01', 'vehicles' => 1])->assertSessionHasErrors(['electricity', 'water']);
        $this->post($url, ['bills_from' => '2026-12-31', 'vehicles' => '', 'electricity' => '1', 'water' => '1'])->assertSessionHasErrors(['bills_from', 'vehicles']);
        $this->assertDatabaseHas('leases', ['status' => 'draft']);

        $this->start();
        $this->assertDatabaseHas('leases', ['status' => 'active', 'vehicles' => 1, 'bills_from' => '2027-01-01']);
        $this->assertDatabaseHas('meter_readings', ['type' => 'electricity', 'value' => 100, 'read_on' => '2027-01-01', 'is_start' => true]);
    }

    public function test_a_full_month_is_billed_in_both_currencies(): void
    {
        $this->start();
        $this->post("/leases/{$this->lease->ulid}/charges", ['name' => 'Parking', 'amount' => '5', 'currency' => 'USD', 'basis' => 'vehicle']);
        $this->post("/leases/{$this->lease->ulid}/charges", ['name' => 'Rubbish', 'amount' => '4000', 'currency' => 'KHR', 'basis' => 'person']);

        $this->travelTo('2027-01-31 03:00:00');
        $this->read('150', '១០៥');
        $this->bill()->assertSessionHasErrors('invoices'); // the month is not over
        $this->travelTo('2027-02-01 03:00:00');
        $this->bill()->assertRedirect()->assertSessionHasNoErrors();

        // 50 + 5 dollars; 50 kWh and 95 m3 and rubbish in riel.
        $khr = 50 * 1000 + 95 * 2000 + 4000;
        $this->assertDatabaseHas('invoices', [
            'number' => 1, 'period_from' => '2027-01-01', 'period_to' => '2027-01-31', 'issued_on' => '2027-02-01', 'due_on' => '2027-02-06',
            'subtotal_usd' => 5500, 'subtotal_khr' => $khr, 'total_usd' => 5500 + 6100, 'total_khr' => 220000 + $khr,
        ]);
        $this->assertDatabaseHas('invoice_lines', ['type' => 'rent', 'amount' => 5000, 'days' => null]);

        $this->bill()->assertSessionHasErrors('invoices'); // never twice
        $this->assertDatabaseCount('invoices', 1);
        $invoice = $this->invoice();
        $this->get("/invoices/{$invoice->ulid}")->assertInertia(fn (Page $page) => $page->where('invoice.code', 'INV-00001')->has('lines', 5));
        $this->get("/buildings/{$this->building->ulid}/invoices")->assertInertia(fn (Page $page) => $page
            ->has('invoices', 1)->where('waiting.0.problem', 'not_due')->where('waiting.0.period.from', '2027-02-01'));
        $this->get("/leases/{$this->lease->ulid}")->assertInertia(fn (Page $page) => $page->has('invoices', 1)->has('readings', 4));
    }

    public function test_short_months_are_charged_by_the_day(): void
    {
        $this->start(['bills_from' => '2027-01-01']);
        DB::table('leases')->update(['bills_from' => '2027-01-22']); // 10 of 31 days
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('100', '10');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_lines', ['type' => 'rent', 'days' => 10, 'days_in_month' => 31, 'amount' => 1613]); // 16.129

        // The renter leaves on 14 February: 14 of 28 days, and the last units.
        $this->travelTo('2027-02-20 03:00:00');
        $this->post("/leases/{$this->lease->ulid}/end", ['ended_on' => '2027-02-14'])->assertSessionHasErrors(['electricity', 'water']);
        $this->post("/leases/{$this->lease->ulid}/end", ['ended_on' => '2027-02-14', 'electricity' => '130', 'water' => '12'])->assertRedirect()->assertSessionHasNoErrors();
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_lines', ['type' => 'rent', 'days' => 14, 'days_in_month' => 28, 'amount' => 2500]);
        $this->assertDatabaseHas('invoice_lines', ['type' => 'electricity', 'quantity' => 30, 'amount' => 30000]);
        $this->get("/buildings/{$this->building->ulid}/invoices")->assertInertia(fn (Page $page) => $page->has('waiting', 0)->has('invoices', 2));
    }

    public function test_the_month_follows_the_billing_day_of_the_building(): void
    {
        DB::table('buildings')->update(['billing_day' => 25]);
        $this->start();
        $this->travelTo('2027-01-25 03:00:00');
        $this->read('100', '10');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['period_from' => '2027-01-01', 'period_to' => '2027-01-24']);
        $this->assertDatabaseHas('invoice_lines', ['type' => 'rent', 'days' => 24, 'days_in_month' => 31]);
        $this->get("/buildings/{$this->building->ulid}/invoices")->assertInertia(fn (Page $page) => $page
            ->where('waiting.0.period', ['from' => '2027-01-25', 'to' => '2027-02-24', 'days_in_month' => 31]));
    }

    public function test_a_rent_change_inside_a_month_gives_two_rent_lines(): void
    {
        $this->start();
        $this->post("/leases/{$this->lease->ulid}/rents", ['amount' => '62', 'starts_on' => '2027-01-11'])->assertSessionHasNoErrors();
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('100', '10');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_lines', ['unit_price' => 5000, 'days' => 10, 'amount' => 1613]);
        $this->assertDatabaseHas('invoice_lines', ['unit_price' => 6200, 'days' => 21, 'amount' => 4200]);

        // Billed days cannot change behind the invoice.
        $this->post("/leases/{$this->lease->ulid}/rents", ['amount' => '70', 'starts_on' => '2027-01-20'])->assertSessionHasErrors('starts_on');
        $this->post("/leases/{$this->lease->ulid}/end", ['ended_on' => '2027-01-30', 'electricity' => '100', 'water' => '10'])->assertSessionHasErrors('ended_on');
    }

    public function test_an_invoice_waits_for_a_reading_near_the_end_of_the_month(): void
    {
        $this->start();
        $this->travelTo('2027-01-15 03:00:00');
        $this->read('120', '12');
        $this->travelTo('2027-02-03 03:00:00');
        $this->get("/buildings/{$this->building->ulid}/invoices")->assertInertia(fn (Page $page) => $page->where('waiting.0.problem', 'needs_reading'));
        $this->bill()->assertSessionHasErrors('invoices');

        $this->read('150', '15');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_lines', ['type' => 'electricity', 'meter_from' => 100, 'meter_to' => 150, 'quantity' => 50]);
    }

    public function test_an_invoice_needs_an_exchange_rate(): void
    {
        DB::table('accounts')->update(['exchange_rate' => null]);
        $this->start();
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('100', '10');
        $this->bill()->assertSessionHasErrors('invoices');

        $settings = ['name' => 'My Rooms', 'phone' => '', 'invoice_currency' => 'USD'];
        $this->put('/settings', [...$settings, 'exchange_rate' => '41'])->assertSessionHasErrors('exchange_rate');
        $this->put('/settings', [...$settings, 'exchange_rate' => '4,100'])->assertSessionHasNoErrors();
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['exchange_rate' => 4100, 'total_khr' => 205000]);
    }

    public function test_readings_cannot_go_down_unless_the_meter_is_new(): void
    {
        $this->start();
        $this->travelTo('2027-01-28 03:00:00');
        $this->read('99', '10')->assertSessionHasErrors('readings.0.electricity');
        $this->assertDatabaseCount('meter_readings', 2); // nothing is half saved

        $url = "/leases/{$this->lease->ulid}/readings";
        $this->post($url, ['type' => 'electricity', 'value' => '120', 'read_on' => '2027-01-20'])->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'electricity', 'value' => '5', 'read_on' => '2027-01-20'])->assertSessionHasErrors('value');
        $this->post($url, ['type' => 'electricity', 'value' => '5', 'read_on' => '2027-01-20', 'new_meter' => true])->assertSessionHasNoErrors();
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('15', '10');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_lines', ['type' => 'electricity', 'quantity' => 30]); // 20 on the old meter, 10 on the new
    }

    public function test_only_the_latest_unbilled_reading_can_be_voided(): void
    {
        $this->start();
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('500', '10');
        [$start, , $wrong] = $this->within($this->account, fn () => MeterReading::orderBy('id')->get()->all());

        $this->post("/readings/{$start->ulid}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post("/readings/{$wrong->ulid}/void", ['reason' => 'Typed wrong'])->assertRedirect()->assertSessionHasNoErrors();
        $this->read('150', '');
        $this->bill()->assertSessionHasNoErrors();
        $billed = $this->within($this->account, fn () => MeterReading::where('value', 150)->first());
        $this->post("/readings/{$billed->ulid}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
    }

    public function test_a_voided_invoice_can_be_made_again_with_a_new_number(): void
    {
        $this->start();
        $this->travelTo('2027-03-01 03:00:00');
        $this->read('150', '15', '2027-02-01');
        $this->read('170', '16');
        $this->bill()->assertSessionHasNoErrors(); // two months at once
        $this->assertDatabaseCount('invoices', 2);
        [$first, $second] = $this->within($this->account, fn () => Invoice::orderBy('number')->get()->all());

        $this->post("/invoices/{$first->ulid}/void", ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post("/invoices/{$second->ulid}/void", ['reason' => 'Wrong price'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/invoices/{$second->ulid}/void", ['reason' => 'Again'])->assertSessionHasErrors('reason');
        $this->price('electricity', 500, '2027-02-01');
        $this->bill()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('invoices', ['number' => 3, 'period_from' => '2027-02-01', 'voided_at' => null]);
        $this->assertDatabaseHas('invoice_lines', ['unit_price' => 500, 'quantity' => 20, 'amount' => 10000]);
        $this->assertDatabaseHas('invoice_lines', ['unit_price' => 1000, 'quantity' => 50, 'amount' => 50000]);
    }

    public function test_a_price_added_later_does_not_bill_old_months(): void
    {
        $this->price('water', null);
        $this->start();
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('100', '50', '2027-01-31');
        $this->bill()->assertSessionHasNoErrors();

        $this->price('water', 2000, '2027-02-01');
        $this->travelTo('2027-03-01 03:00:00');
        $this->read('100', '53');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_lines', ['type' => 'water', 'meter_from' => 50, 'quantity' => 3]);
    }

    public function test_a_month_keeps_the_price_of_its_last_day(): void
    {
        $this->start();
        $form = ['name' => 'House A', 'billing_day' => 1, 'due_days' => 5, 'electricity_billed' => true, 'water_billed' => true, 'electricity_currency' => 'KHR', 'water_price' => '2000', 'water_currency' => 'KHR'];
        $this->travelTo('2027-01-20 03:00:00');
        $this->put("/buildings/{$this->building->ulid}", [...$form, 'electricity_price' => '1500', 'prices_from' => 'soon'])->assertSessionHasErrors('prices_from');
        $this->put("/buildings/{$this->building->ulid}", [...$form, 'electricity_price' => '1500', 'prices_from' => '2027-02-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get("/buildings/{$this->building->ulid}/edit")->assertInertia(fn (Page $page) => $page
            ->where('building.electricity_price', '1500')->where('building.electricity_later', '2027-02-01')->where('building.water_later', null));

        $this->travelTo('2027-03-01 03:00:00');
        $this->read('110', '10', '2027-01-31');
        $this->read('130', '10', '2027-02-28');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_lines', ['type' => 'electricity', 'quantity' => 10, 'unit_price' => 1000]);
        $this->assertDatabaseHas('invoice_lines', ['type' => 'electricity', 'quantity' => 20, 'unit_price' => 1500]);
    }

    public function test_a_newer_price_replaces_one_that_has_not_started(): void
    {
        $this->price('electricity', 9000, '2027-03-01');
        $this->price('electricity', 1000, '2027-01-15');
        $prices = $this->within($this->account, fn () => $this->building->meterPrices('2027-03-31'));
        $this->assertSame(1000, $prices['electricity']['amount']);
    }

    public function test_one_late_reading_covers_the_missed_months(): void
    {
        $this->start();
        $this->travelTo('2027-04-01 03:00:00');
        $this->read('300', '40', '2027-03-31');
        $this->bill()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([200, 0, 0], $this->quantities('electricity')); // nothing is lost or billed twice

        $this->travelTo('2027-05-01 03:00:00');
        $this->bill()->assertSessionHasErrors('invoices'); // April needs its own reading
        $this->read('310', '41', '2027-04-30');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertSame([200, 0, 0, 10], $this->quantities('electricity'));
    }

    public function test_months_without_a_meter_price_are_not_billed_later(): void
    {
        $this->start();
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('200', '10', '2027-01-31');
        $this->bill()->assertSessionHasNoErrors();
        $this->price('electricity', null, '2027-02-01');

        $this->travelTo('2027-03-01 03:00:00');
        $this->read('', '10', '2027-02-28');
        $this->bill()->assertSessionHasNoErrors();
        $this->price('electricity', 1000, '2027-03-01');

        // Nobody read it in February, so counting starts with the first reading after it.
        $this->travelTo('2027-04-01 03:00:00');
        $this->read('300', '', '2027-03-01');
        $this->read('360', '10', '2027-03-31');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertSame([100, 60], $this->quantities('electricity'));
    }

    public function test_two_readings_near_the_end_of_a_month_lose_no_units(): void
    {
        $this->start();
        $this->travelTo('2027-03-01 03:00:00');
        $this->read('150', '10', '2027-01-27');
        $this->read('160', '10', '2027-01-31');
        $this->read('200', '10', '2027-02-28');
        $this->bill()->assertSessionHasNoErrors();
        $this->assertSame([50, 50], $this->quantities('electricity'));
    }

    public function test_a_building_without_rooms_can_be_deleted_with_its_prices(): void
    {
        $this->post('/buildings', ['name' => 'Empty', 'billing_day' => 1, 'due_days' => 5, 'electricity_billed' => true, 'water_billed' => false, 'electricity_price' => '900', 'electricity_currency' => 'KHR', 'water_price' => '', 'water_currency' => 'KHR'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('meter_prices', ['amount' => 900, 'starts_on' => null]);
        $empty = $this->within($this->account, fn () => Building::firstWhere('name', 'Empty'));
        $this->delete("/buildings/{$empty->ulid}")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('meter_prices', ['amount' => 900]);
    }

    public function test_the_invoice_page_stays_fast_and_shows_the_right_problem(): void
    {
        $this->start();
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('150', '15', '2027-01-31');
        $this->bill()->assertSessionHasNoErrors();
        $this->travelTo('2027-03-01 03:00:00');
        $url = "/buildings/{$this->building->ulid}/invoices";
        $queries = function () use ($url) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->lease($this->account, number: '102', start: true);
        $few = $queries();
        foreach (range(103, 112) as $number) {
            $this->lease($this->account, number: (string) $number, start: true);
        }
        $this->assertSame($few, $queries());

        // The page must agree with the slower check that is used to make the invoices.
        $this->get($url)->assertInertia(fn (Page $page) => $page->has('waiting', 12)
            ->where('waiting.0.period.from', '2027-02-01')->where('waiting.0.problem', 'needs_reading')
            ->where('waiting.1.period.from', '2027-01-01')->where('waiting.1.problem', 'needs_reading'));
        $this->read('170', '16', '2027-02-28');
        $this->get($url)->assertInertia(fn (Page $page) => $page->where('waiting.0.problem', null)->where('waiting.1.problem', 'needs_reading'));
        $this->bill()->assertSessionHasNoErrors();
        $this->assertSame([50, 20], $this->quantities('electricity'));
    }

    public function test_invoices_and_lines_cannot_be_changed(): void
    {
        $this->start();
        $this->travelTo('2027-02-01 03:00:00');
        $this->read('100', '10');
        $this->bill();
        $invoice = $this->invoice();
        $line = $this->within($this->account, fn () => $invoice->lines()->first());

        foreach ([fn () => $invoice->update(['total_usd' => 1]), fn () => $line->update(['amount' => 1]), fn () => $line->delete()] as $change) {
            try {
                $this->within($this->account, $change);
                $this->fail('An invoice was changed.');
            } catch (LogicException) {
                $this->assertDatabaseMissing('invoice_lines', ['amount' => 1]);
            }
        }
    }

    public function test_building_prices_are_saved_and_logged(): void
    {
        $form = ['name' => 'House A', 'billing_day' => 1, 'due_days' => 5, 'electricity_billed' => true, 'water_billed' => false, 'electricity_currency' => 'USD', 'water_price' => '', 'water_currency' => 'KHR'];
        $this->put("/buildings/{$this->building->ulid}", [...$form, 'electricity_price' => '0'])->assertSessionHasErrors('electricity_price');
        $this->put("/buildings/{$this->building->ulid}", [...$form, 'electricity_price' => '0.25'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('meter_prices', ['type' => 'electricity', 'amount' => 25, 'currency' => 'USD', 'starts_on' => '2027-01-01']);
        $this->assertDatabaseHas('meter_prices', ['type' => 'water', 'amount' => null]);
        $this->assertStringContainsString('0.25 USD', DB::table('audit_logs')->where('action', 'meter_price.created')->where('after', 'like', '%electricity%')->orderByDesc('id')->value('after'));

        // Saving the same prices again adds nothing.
        $this->put("/buildings/{$this->building->ulid}", [...$form, 'electricity_price' => '0.25'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('meter_prices', 4);
        $this->get("/buildings/{$this->building->ulid}/edit")->assertInertia(fn (Page $page) => $page->where('building.electricity_price', '0.25'));
    }

    public function test_renters_who_pay_edc_directly_have_no_electricity_on_the_invoice(): void
    {
        $url = "/buildings/{$this->building->ulid}";
        $form = ['name' => 'House A', 'billing_day' => 1, 'due_days' => 5, 'water_billed' => true, 'water_price' => '2000', 'water_currency' => 'KHR', 'electricity_currency' => 'KHR'];
        $this->put($url, $form)->assertSessionHasErrors(['electricity_billed' => __('messages.choose_who_is_paid')]);
        $this->put($url, [...$form, 'electricity_billed' => true, 'electricity_price' => ''])->assertSessionHasErrors('electricity_price');
        $this->start();

        // A price that is still in the hidden field is not used.
        $this->put($url, [...$form, 'electricity_billed' => false, 'electricity_price' => '1000', 'prices_from' => '2027-01-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get("$url/edit")->assertInertia(fn (Page $page) => $page->where('building.electricity_price', null)->where('building.water_price', '2000'));
        $this->get("$url/readings")->assertInertia(fn (Page $page) => $page->where('types', ['water']));

        $this->travelTo('2027-02-01 03:00:00');
        $this->post("$url/readings", ['read_on' => '2027-02-01', 'readings' => [['lease' => $this->lease->ulid, 'water' => '15']]])->assertRedirect()->assertSessionHasNoErrors();
        $this->bill()->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoice_lines', ['type' => 'water']);
        $this->assertDatabaseMissing('invoice_lines', ['type' => 'electricity']);
    }

    public function test_caretakers_read_meters_in_their_buildings_but_do_not_see_invoices(): void
    {
        $this->start();
        $hidden = $this->lease($this->account, number: '9', start: true, house: 'Hidden');
        $hiddenHouse = $this->within($this->account, fn () => $hidden->room->building);
        $caretaker = $this->member($this->account, Role::Caretaker);
        $this->within($this->account, fn () => $this->building->caretakers()->attach($caretaker->id, ['account_id' => $this->account->id]));
        $this->travelTo('2027-02-01 03:00:00');
        $this->actingAs($caretaker);

        $this->get("/buildings/{$this->building->ulid}/readings")->assertInertia(fn (Page $page) => $page->has('rooms', 1)->where('rooms.0.last.electricity.value', 100));
        $this->read('150', '15')->assertRedirect()->assertSessionHasNoErrors();
        $this->get("/buildings/{$hiddenHouse->ulid}/readings")->assertNotFound();
        $this->post("/buildings/{$this->building->ulid}/readings", ['read_on' => '2027-02-01', 'readings' => [['lease' => $hidden->ulid, 'electricity' => '5']]])->assertNotFound();
        $this->get("/buildings/{$this->building->ulid}/invoices")->assertForbidden();
        $this->bill()->assertForbidden();

        $this->actingAs($this->owner);
        $this->bill()->assertSessionHasNoErrors();
        $invoice = $this->invoice();
        $this->actingAs($caretaker)->get("/invoices/{$invoice->ulid}")->assertForbidden();
        $this->get("/leases/{$this->lease->ulid}")->assertInertia(fn (Page $page) => $page->has('invoices', 0));
    }

    private function price(string $type, ?int $amount, ?string $from = null): void
    {
        $this->within($this->account, fn () => $this->building->changePrice(MeterType::from($type), $amount, Currency::KHR, $from));
    }

    /** Units on each invoice, oldest first. */
    private function quantities(string $type): array
    {
        return DB::table('invoice_lines')->where('type', $type)->orderBy('id')->pluck('quantity')->all();
    }

    private function start(array $changes = []): void
    {
        $this->post("/leases/{$this->lease->ulid}/start", [...['bills_from' => '2027-01-01', 'electricity' => '100', 'water' => '10', 'vehicles' => 1], ...$changes])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function read(string $electricity, string $water, ?string $date = null)
    {
        return $this->post("/buildings/{$this->building->ulid}/readings", [
            'read_on' => $date ?? now('Asia/Phnom_Penh')->toDateString(),
            'readings' => [['lease' => $this->lease->ulid, 'electricity' => $electricity, 'water' => $water]],
        ]);
    }

    private function bill()
    {
        return $this->post("/buildings/{$this->building->ulid}/invoices");
    }

    private function invoice(): Invoice
    {
        return $this->within($this->account, fn () => Invoice::firstOrFail());
    }
}
