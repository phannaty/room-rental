<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\MeterType;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Building;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\User;
use App\Support\InvoiceMaker;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

class ReportTest extends TestCase
{
    private Account $account;

    private User $owner;

    private Lease $lease;

    private Invoice $invoice;

    /** January: 50 USD rent and 20 kWh at 1000 riel, made on 1 February. 4000 riel to the dollar. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-01 03:00:00');
        [$this->account, $this->owner] = $this->business();
        DB::table('accounts')->update(['exchange_rate' => 4000]);
        $this->account->refresh();
        $this->lease = $this->lease($this->account, start: true);
        $this->within($this->account, function () {
            $this->lease->room->building->changePrice(MeterType::Electricity, 1000, Currency::KHR);
            $this->lease->readings()->create(['type' => 'electricity', 'value' => 100, 'read_on' => '2027-01-01', 'is_start' => true]);
            $this->lease->readings()->create(['type' => 'electricity', 'value' => 120, 'read_on' => '2027-01-31']);
        });
        $this->room($this->house(), '102');
        $this->travelTo('2027-02-01 03:00:00');
        $this->invoice = $this->within($this->account, function () {
            app(InvoiceMaker::class)->makeAll($this->lease->fresh());

            return Invoice::sole();
        });
        $this->actingAs($this->owner);
    }

    public function test_billed_follows_the_period_and_received_follows_the_payment_date(): void
    {
        $this->travelTo('2027-02-05 03:00:00');
        $this->pay('10', 'USD', '2027-02-03');
        $this->pay('8000', 'KHR', '2027-02-04');
        $void = $this->pay('5', 'USD', '2027-02-04');
        $this->post("/payments/{$void}/void", ['reason' => 'Wrong'])->assertSessionHasNoErrors();

        $this->travelTo('2027-03-02 03:00:00');
        $this->report('2027-01')->assertInertia(fn (Page $page) => $page
            ->where('summary.billed.count', 1)->where('summary.billed.usd', 5000)->where('summary.billed.khr', 20000)->where('summary.billed.worth.usd', 5500)
            ->where('summary.billed.parts.1', ['type' => 'electricity', 'usd' => 0, 'khr' => 20000])
            ->where('summary.received.count', 0)->where('summary.owed.count', 0)); // the invoice was made on 1 February
        $this->report('2027-02')->assertInertia(fn (Page $page) => $page
            ->where('summary.billed.count', 0)->where('summary.received.count', 2)
            ->where('summary.received.cash', ['usd' => 1000, 'khr' => 8000])->where('summary.received.worth', ['usd' => 1200, 'khr' => 48000])
            ->where('summary.owed.usd', 4300)->has('owed', 1)->where('owed.0.code', 'INV-00001'));
    }

    public function test_what_was_owed_on_the_last_day_does_not_change_when_it_is_paid_later(): void
    {
        $this->travelTo('2027-02-05 03:00:00');
        $this->pay('10', 'USD', '2027-02-03');
        $this->travelTo('2027-03-05 03:00:00');
        $this->pay('45', 'USD', '2027-03-04');

        $this->report('2027-02')->assertInertia(fn (Page $page) => $page->where('summary.owed.usd', 4500));
        $this->report('2027-03')->assertInertia(fn (Page $page) => $page->where('summary.owed.count', 0)->where('over', false)->where('to', '2027-03-05'));
    }

    public function test_money_from_the_deposit_is_not_received_again(): void
    {
        $this->post("/leases/{$this->lease->ulid}/deposits", ['type' => 'received', 'amount' => '50', 'currency' => 'USD', 'happened_on' => '2027-01-01'])->assertSessionHasNoErrors();
        $this->pay('50', 'USD', '2027-02-01', 'deposit');
        $this->report('2027-02')->assertInertia(fn (Page $page) => $page
            ->where('summary.deposit', ['usd' => 5000, 'khr' => 0])->where('summary.received.count', 0)->where('summary.received.worth.usd', 0));
    }

    public function test_an_invoice_belongs_to_the_month_where_it_ends(): void
    {
        DB::table('invoices')->update(['period_from' => '2027-01-25', 'period_to' => '2027-02-24']);
        $this->travelTo('2027-03-02 03:00:00');
        $this->report('2027-01')->assertInertia(fn (Page $page) => $page->where('summary.billed.count', 0));
        $this->report('2027-02')->assertInertia(fn (Page $page) => $page->where('summary.billed.count', 1));
    }

    public function test_rooms_are_counted_on_the_last_day_of_the_month(): void
    {
        $this->room($this->house(), '9'); // added in February
        $this->room($this->house(), '103', 'repair');
        $this->report('2027-01')->assertInertia(fn (Page $page) => $page
            ->where('summary.rooms', ['rented' => 1, 'vacant' => 1, 'repair' => 0])->where('vacant.0.rooms.0.number', '102'));
        $this->report('2027-02')->assertInertia(fn (Page $page) => $page
            ->where('summary.rooms', ['rented' => 1, 'vacant' => 2, 'repair' => 1])->where('vacant.0.rooms.0.number', '9'));

        DB::table('leases')->update(['status' => 'ended', 'ended_on' => '2027-02-10']);
        $this->travelTo('2027-03-02 03:00:00');
        $this->report('2027-01')->assertInertia(fn (Page $page) => $page->where('summary.rooms.rented', 1));
        $this->report('2027-02')->assertInertia(fn (Page $page) => $page->where('summary.rooms.rented', 0)->has('vacant.0.rooms', 4));
    }

    public function test_one_building_can_be_chosen(): void
    {
        $empty = $this->building($this->account, 'House B');
        $this->report('2027-01', $empty->ulid)->assertInertia(fn (Page $page) => $page->where('building', $empty->ulid)->where('summary.billed.count', 0)->where('summary.rooms.rented', 0));
        $this->report('2027-01', $this->house()->ulid)->assertInertia(fn (Page $page) => $page->where('summary.billed.count', 1)->where('summary.rooms.rented', 1));
    }

    public function test_a_strange_or_future_month_shows_the_last_full_month(): void
    {
        foreach (['', 'x', '2027-13', '2027-03', '2027-01-01'] as $month) {
            $this->report($month)->assertOk()->assertInertia(fn (Page $page) => $page->where('month', '2027-01'));
        }
        $this->get('/report?month[]=x&building[]=x')->assertOk();
    }

    public function test_only_owners_and_managers_see_it_and_never_another_business(): void
    {
        [$other, $stranger] = $this->business('Other');
        $foreign = $this->building($other);
        $this->report('2027-01', $foreign->ulid)->assertNotFound();
        $this->get("/report/download?month=2027-01&building={$foreign->ulid}")->assertNotFound();
        $this->actingAs($stranger)->get('/report?month=2027-01')->assertInertia(fn (Page $page) => $page->where('summary.billed.count', 0)->where('summary.rooms.rented', 0)->has('owed', 0));

        $this->actingAs($this->member($this->account, Role::Manager))->get('/report')->assertOk();
        $this->get('/report/download')->assertOk();
        $this->actingAs($this->member($this->account, Role::Caretaker))->get('/report')->assertForbidden();
        $this->get('/report/download')->assertForbidden();
    }

    public function test_the_excel_file_has_real_numbers_and_never_a_formula(): void
    {
        DB::table('invoices')->update(['renter_name' => '=1+1', 'room_title' => 'ផ្ទះ / 101']);
        $this->pay('10', 'USD', '2027-01-31');
        $response = $this->get('/report/download?month=2027-01')->assertOk()->assertDownload('serei-rooms-2027-01.xlsx');
        $path = $response->baseResponse->getFile()->getPathname();
        $sheets = $this->read($path);

        // The reader guesses a formula from the "=", so look at the file itself.
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = implode('', array_map(fn (int $i) => $zip->getFromName("xl/worksheets/sheet{$i}.xml"), range(1, 7)));
        $this->assertStringContainsString('<t>=1+1</t>', $xml);
        $this->assertDoesNotMatchRegularExpression('/<f[ >]/', $xml);
        $this->assertCount(7, $sheets);
        [$summary, $invoices, $payments, , , , $vacant] = array_values($sheets);
        $this->assertContains(__('report.line_rent'), array_column($summary, 0));
        $this->assertSame('=1+1', $invoices[1][1]);
        $this->assertSame('ផ្ទះ / 101', $invoices[1][2]);
        $this->assertEquals([50, 20000], [$invoices[1][7], $invoices[1][8]]);
        $this->assertEquals([55, 220000], array_slice($invoices[1], -2));
        $this->assertEquals(10, $payments[1][6]);
        $this->assertSame('102', $vacant[1][1]);

        $log = DB::table('audit_logs')->where('action', 'account.report_downloaded')->sole();
        $this->assertSame([$this->owner->id, '2027-01'], [$log->user_id, json_decode($log->after, true)['month']]);
    }

    public function test_the_excel_file_works_in_both_languages(): void
    {
        foreach (['km', 'en'] as $language) {
            $this->owner->update(['language' => $language]);
            $response = $this->actingAs($this->owner->fresh())->get('/report/download?month=2027-01')->assertOk();
            $this->assertSame(__('report.summary', [], $language), array_key_first($this->read($response->baseResponse->getFile()->getPathname())));
        }
        $this->assertSame(array_keys(require lang_path('en/report.php')), array_keys(require lang_path('km/report.php')));
    }

    /** Sheet name => rows of plain values. */
    private function read(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[$sheet->getName()] = [];
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = array_map(fn ($cell) => $cell->getValue(), $row->cells);
            }
        }
        $reader->close();

        return $sheets;
    }

    private function report(string $month, string $building = '')
    {
        return $this->get("/report?month={$month}&building={$building}");
    }

    private function house(): Building
    {
        return $this->within($this->account, fn () => $this->lease->room->building);
    }

    /** Returns the link id of the payment. */
    private function pay(string $amount, string $currency, string $date, string $method = 'cash'): string
    {
        $this->post("/invoices/{$this->invoice->ulid}/payments", ['method' => $method, 'currency' => $currency, 'amount' => $amount, 'paid_on' => $date])
            ->assertRedirect()->assertSessionHasNoErrors();

        return DB::table('payments')->orderByDesc('id')->value('ulid');
    }
}
