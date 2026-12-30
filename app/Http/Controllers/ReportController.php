<?php

namespace App\Http\Controllers;

use App\Models\Building;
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
        $report = $this->report($request);

        return Inertia::render('Report', [
            'month' => $report->month,
            'this_month' => MonthlyReport::thisMonth(),
            'to' => $report->to,
            'over' => $report->isOver(),
            'building' => $report->building?->ulid ?? '',
            'buildings' => Building::orderBy('name')->get()->map(fn (Building $building) => ['id' => $building->ulid, 'name' => $building->name]),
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
        $report = $this->report($request);
        $path = tempnam(sys_get_temp_dir(), 'report');
        (new ReportFile($report, $current->account()->name))->save($path);
        $current->account()->audit('report_downloaded', [], ['month' => $report->month, ...($report->building ? ['building' => $report->building->name] : [])]);

        return response()->download($path, "serei-rooms-{$report->month}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    private function report(Request $request): MonthlyReport
    {
        $month = is_string($request->query('month')) ? $request->query('month') : '';
        $known = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= MonthlyReport::thisMonth();
        $building = is_string($request->query('building')) ? $request->query('building') : '';

        return new MonthlyReport(
            $known ? $month : MonthlyReport::lastMonth(),
            $building === '' ? null : Building::where('ulid', $building)->firstOrFail(),
        );
    }
}
