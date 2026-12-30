<?php

namespace App\Support;

use App\Enums\Currency;
use App\Enums\LineType;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** The monthly report as an Excel file, in the language of the person who downloads it. */
class ReportFile
{
    private Writer $writer;

    private Style $bold;

    private bool $first = true;

    public function __construct(private MonthlyReport $report, private string $business) {}

    public function save(string $path): void
    {
        $this->writer = new Writer;
        $this->bold = (new Style)->withFontBold(true);
        $this->writer->openToFile($path);

        $this->summary();
        $this->invoices();
        $this->payments();
        $this->advances();
        $this->expenses();
        $this->owed();
        $this->vacant();
        $this->writer->close();
    }

    private function summary(): void
    {
        $sum = $this->report->summary();
        $money = fn (string $label, array $row) => $this->row([$this->text($this->say($label)), $this->usd($row['usd']), $this->khr($row['khr'])]);

        $this->sheet('summary', [42, 16, 18]);
        $this->row([$this->text($this->business, $this->bold)]);
        $this->row([$this->text($this->report->building?->name ?? $this->say('all_buildings'))]);
        $this->row([$this->date($this->report->from), $this->date($this->report->to)]);
        $this->row([]);

        $this->heading(['billed', 'usd', 'khr']);
        foreach ($sum['billed']['parts'] as $part) {
            $money('line_'.$part['type'], $part);
        }
        $money('total', $sum['billed']);
        $money('worth', $sum['billed']['worth']);
        $this->row([]);

        $this->heading(['received', 'usd', 'khr']);
        $money('method_cash', $sum['received']['cash']);
        $money('method_khqr', $sum['received']['khqr']);
        $money('total', $sum['received']);
        $money('worth', $sum['received']['worth']);
        $money('early', $sum['received']['early']);
        $money('method_deposit', $sum['deposit']);
        $money('method_advance', $sum['advance']);
        $this->row([]);

        $this->heading(['expenses', 'usd', 'khr']);
        foreach ($sum['expenses']['parts'] as $part) {
            $money('expense_'.$part['type'], $part);
        }
        $money('total', $sum['expenses']);
        $money('worth', $sum['expenses']['worth']);
        $this->row([]);

        $this->heading(['profit', 'usd', 'khr']);
        if ($sum['profit']) {
            $money('received', $sum['received']['worth']);
            $money('kept', $sum['kept']['worth']);
            $money('refunded_minus', $sum['refunded']['worth']);
            $money('expenses_minus', $sum['expenses']['worth']);
            $money('profit', $sum['profit']);
        } else {
            $this->row([$this->text($this->say('profit_needs_rate'))]);
        }
        $this->row([$this->text($this->say('profit_help'))]);
        if ($this->report->building) {
            $this->row([$this->text($this->say('expenses_one_building'))]);
        }
        $this->row([]);

        $this->heading(['owed', 'usd', 'khr']);
        $money('worth', $sum['owed']);
        $this->row([$this->text($this->say('owed_help'))]);
        $this->row([]);

        $this->heading(['rooms']);
        foreach ($sum['rooms'] as $status => $count) {
            $this->row([$this->text($this->say('rooms_'.$status)), new NumericCell($count)]);
        }
    }

    private function invoices(): void
    {
        $this->sheet('invoices', [13, 24, 26, 13, 13, 13, 13, 14, 14, 14, 14, 10, 14, 16]);
        $this->heading(['invoice', 'renter', 'room', 'from', 'to', 'issued', 'due', 'line_rent', 'line_electricity', 'line_water', 'line_charge', 'rate', 'worth_usd', 'worth_khr']);

        foreach ($this->report->invoices() as $invoice) {
            $this->row([
                $this->text($invoice->code()), $this->text($invoice->renter_name), $this->text($invoice->room_title),
                $this->date($invoice->period_from), $this->date($invoice->period_to), $this->date($invoice->issued_on), $this->date($invoice->due_on),
                ...array_map(fn (LineType $type) => $this->part($invoice, $type), LineType::cases()),
                new NumericCell($invoice->exchange_rate), $this->usd($invoice->total_usd), $this->khr($invoice->total_khr),
            ]);
        }
    }

    private function payments(): void
    {
        $this->sheet('payments', [13, 13, 24, 26, 22, 24, 14, 16]);
        $this->heading(['paid_on', 'invoice', 'renter', 'room', 'method', 'reference', 'usd', 'khr']);

        foreach ($this->report->payments() as $payment) {
            /** @var Payment $payment */
            $this->row([
                $this->date($payment->paid_on), $this->text($payment->invoice->code()), $this->text($payment->invoice->renter_name),
                $this->text($payment->invoice->room_title), $this->text($this->say('method_'.$payment->method->value)), $this->text($payment->reference),
                $payment->currency === Currency::USD ? $this->usd($payment->amount) : new EmptyCell(null),
                $payment->currency === Currency::KHR ? $this->khr($payment->amount) : new EmptyCell(null),
            ]);
        }
    }

    private function advances(): void
    {
        $this->sheet('advances', [13, 18, 24, 26, 22, 24, 14, 16]);
        $this->heading(['date', 'type', 'renter', 'room', 'method', 'reference', 'usd', 'khr']);

        foreach ($this->report->advances() as $entry) {
            $this->row([
                $this->date($entry->happened_on), $this->text($this->say('advance_'.$entry->type->value)),
                $this->text($entry->lease->mainRenter->name), $this->text($entry->lease->room->title()),
                $this->text($entry->method ? $this->say('method_'.$entry->method->value) : null), $this->text($entry->reference),
                $entry->currency === Currency::USD ? $this->usd($entry->amount) : new EmptyCell(null),
                $entry->currency === Currency::KHR ? $this->khr($entry->amount) : new EmptyCell(null),
            ]);
        }
    }

    private function expenses(): void
    {
        $this->sheet('expenses', [13, 24, 28, 40, 14, 16]);
        $this->heading(['paid_on', 'type', 'building', 'note', 'usd', 'khr']);

        foreach ($this->report->expenses() as $expense) {
            $this->row([
                $this->date($expense->paid_on), $this->text($this->say('expense_'.$expense->type->value)),
                $this->text($expense->building?->name ?? $this->say('whole_business')), $this->text($expense->note),
                $expense->currency === Currency::USD ? $this->usd($expense->amount) : new EmptyCell(null),
                $expense->currency === Currency::KHR ? $this->khr($expense->amount) : new EmptyCell(null),
            ]);
        }
    }

    private function owed(): void
    {
        $this->sheet('owed', [24, 26, 13, 13, 14, 16]);
        $this->heading(['renter', 'room', 'invoice', 'due', 'worth_usd', 'worth_khr']);

        foreach ($this->report->owed() as $invoice) {
            $left = $invoice->remaining();
            $this->row([
                $this->text($invoice->renter_name), $this->text($invoice->room_title), $this->text($invoice->code()),
                $this->date($invoice->due_on), $this->usd($left['usd']), $this->khr($left['khr']),
            ]);
        }
    }

    private function vacant(): void
    {
        $this->sheet('rooms_vacant', [28, 12, 10, 14, 16]);
        $this->heading(['building', 'room', 'floor', 'usd', 'khr']);

        foreach ($this->report->rooms()->where('status', 'vacant') as $room) {
            $this->row([
                $this->text($room['building']), $this->text($room['number']), $room['floor'] === null ? new EmptyCell(null) : new NumericCell($room['floor']),
                $room['currency'] === Currency::USD ? $this->usd($room['rent']) : new EmptyCell(null),
                $room['currency'] === Currency::KHR ? $this->khr($room['rent']) : new EmptyCell(null),
            ]);
        }
    }

    /** One kind of line on an invoice. When a kind has both currencies, it is shown as text so they are not mixed. */
    private function part(Invoice $invoice, LineType $type): Cell
    {
        $lines = $invoice->lines->where('type', $type);
        $usd = (int) $lines->where('currency', Currency::USD)->sum('amount');
        $khr = (int) $lines->where('currency', Currency::KHR)->sum('amount');

        return match (true) {
            $usd > 0 && $khr > 0 => $this->text(Money::display($usd, Currency::USD).' + '.Money::display($khr, Currency::KHR)),
            $khr > 0 => $this->khr($khr),
            default => $this->usd($usd),
        };
    }

    private function sheet(string $name, array $widths): void
    {
        $sheet = $this->first ? $this->writer->getCurrentSheet() : $this->writer->addNewSheetAndMakeItCurrent();
        $this->first = false;
        $sheet->setName($this->say($name));
        foreach ($widths as $i => $width) {
            $sheet->setColumnWidth($width, $i + 1);
        }
    }

    private function heading(array $labels): void
    {
        $this->row(array_map(fn (string $label) => $this->text($this->say($label), $this->bold), $labels));
    }

    private function row(array $cells): void
    {
        $this->writer->addRow(new Row($cells));
    }

    /** Always plain text: a name that starts with "=" must never become a formula. */
    private function text(?string $value, ?Style $style = null): Cell
    {
        return $value === null || $value === '' ? new EmptyCell(null) : new StringCell($value, $style);
    }

    /** Excel has no whole cents, so this is the only place where money becomes a decimal number. */
    private function usd(int $cents): Cell
    {
        return new NumericCell($cents / 100, (new Style)->withFormat('"$"#,##0.00'));
    }

    private function khr(int $riel): Cell
    {
        return new NumericCell($riel, (new Style)->withFormat('#,##0" ៛"'));
    }

    private function date(string $day): Cell
    {
        return new DateTimeCell(CarbonImmutable::parse($day), (new Style)->withFormat('dd/mm/yyyy'));
    }

    private function say(string $key): string
    {
        return __('report.'.$key);
    }
}
