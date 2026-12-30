<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\ExpenseType;
use App\Http\Controllers\Concerns\ReadsMoney;
use App\Models\Building;
use App\Models\Document;
use App\Models\Expense;
use App\Support\CurrentAccount;
use App\Support\Money;
use App\Support\MonthlyReport;
use App\Support\Today;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** What the landlord pays. Owners and managers only. */
class ExpenseController extends Controller
{
    use ReadsMoney;

    public function __construct(private CurrentAccount $current) {}

    public function index(Request $request): Response
    {
        $report = MonthlyReport::fromRequest($request, MonthlyReport::thisMonth());

        return Inertia::render('Expenses', [
            ...$report->toArray(),
            'today' => Today::date(),
            'has_rate' => $this->current->account()->exchange_rate !== null,
            'types' => array_column(ExpenseType::cases(), 'value'),
            'summary' => $report->expenseSummary(),
            // Voided ones stay in the list, but not in the totals.
            'expenses' => $report->expenses(voided: true)->map(fn (Expense $expense) => [
                'id' => $expense->ulid,
                ...$expense->only(['type', 'amount', 'currency', 'paid_on', 'note', 'void_reason']),
                'building' => $expense->building?->name,
                'by' => $expense->creator?->name,
                'receipt' => $expense->receipt_path !== null,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $currency = $this->currency($request);
        $data = $request->validate([
            'type' => ['required', Rule::enum(ExpenseType::class)],
            'building' => ['nullable', 'string'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'amount' => $this->moneyRules($request, 'amount', $currency),
            'paid_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.Today::date()],
            'note' => ['nullable', 'required_if:type,other', 'string', 'max:255'],
            // "mimes" reads the file itself, not the name it was given.
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [...$this->moneyMessages('amount'), 'note.required_if' => __('messages.expense_note')]);

        $building = empty($data['building']) ? null : Building::visible()->firstWhere('ulid', $data['building']);
        if (! empty($data['building']) && ! $building) {
            throw ValidationException::withMessages(['building' => __('messages.building_unknown')]);
        }
        $rate = $this->current->account()->exchange_rate;
        if ($rate === null) {
            throw ValidationException::withMessages(['amount' => __('messages.expense_rate')]);
        }

        $amount = Money::toMinor($data['amount'], $currency);
        $path = $request->file('receipt')?->store('accounts/'.$this->current->id().'/receipts', Document::DISK);
        abort_if($path === false, 500, 'The file could not be saved.');

        try {
            $expense = new Expense([
                'type' => $data['type'],
                'amount' => $amount,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'value' => $currency === Currency::USD ? $amount * $rate : $amount * 100,
                'paid_on' => $data['paid_on'],
                'note' => $data['note'] ?? null,
                'receipt_path' => $path,
                'created_by' => $request->user()->id,
            ]);
            $expense->building()->associate($building);
            DB::transaction(fn () => $expense->save());
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk(Document::DISK)->delete($path);
            }
            throw $error;
        }

        // Show the month of this expense, so people see what they just saved.
        return redirect()->route('expenses.index', ['month' => substr($data['paid_on'], 0, 7)])->with('success', __('messages.saved'));
    }

    public function void(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($expense, $data) {
            $expense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();

            if ($expense->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => __('messages.already_voided')]);
            }

            $expense->void($data['reason']);
        });

        return back()->with('success', __('messages.voided'));
    }

    /** A receipt can show names and phone numbers, so every opening is logged. */
    public function receipt(Expense $expense): StreamedResponse
    {
        $disk = Storage::disk(Document::DISK);
        abort_unless($expense->receipt_path && $disk->exists($expense->receipt_path), 404);
        $expense->audit('opened');

        return $disk->response($expense->receipt_path, 'receipt.'.pathinfo($expense->receipt_path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
