<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Support\CurrentAccount;
use App\Support\MonthlyReport;
use App\Support\ReportFile;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Owners and managers only. */
class ReportController extends Controller
{
    public function show(Request $request): Response
    {
        $report = MonthlyReport::fromRequest($request, MonthlyReport::lastMonth());

        return Inertia::render('Report', [
            ...$report->toArray(),
            'to' => $report->to,
            'over' => $report->isOver(),
            'summary' => $report->summary(),
            'owed' => $report->owed()->map(fn (Invoice $invoice) => [
                'id' => $invoice->ulid,
                'code' => $invoice->code(),
                'renter' => $invoice->renter_name,
                'room' => $invoice->room_title,
                'left' => $invoice->remaining(),
            ]),
            'vacant' => $report->rooms()->where('status', 'vacant')->groupBy('building')
                ->map(fn ($rooms, $name) => ['building' => $name, 'rooms' => $rooms->map(fn (array $room) => ['id' => $room['id'], 'number' => $room['number']])->values()])->values(),
        ]);
    }

    /** The file has names and money, so every download is in the activity log. */
    public function download(Request $request, CurrentAccount $current): BinaryFileResponse
    {
        $report = MonthlyReport::fromRequest($request, MonthlyReport::lastMonth());
        $path = tempnam(sys_get_temp_dir(), 'report');
        (new ReportFile($report, $current->account()->name))->save($path);
        $current->account()->audit('report_downloaded', [], ['month' => $report->month, ...($report->building ? ['building' => $report->building->name] : [])]);

        return response()->download($path, "serei-rooms-{$report->month}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }
}
