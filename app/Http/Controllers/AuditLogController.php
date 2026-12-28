<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(): Response
    {
        $logs = AuditLog::with('user')->latest('id')->simplePaginate(30);

        return Inertia::render('Activity', [
            'logs' => $logs->getCollection()->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'label' => $log->label,
                'user' => $log->user?->name,
                'at' => $log->created_at->toIso8601String(),
                'before' => (object) $log->before,
                'after' => (object) $log->after,
            ]),
            'newer' => $logs->previousPageUrl(),
            'older' => $logs->nextPageUrl(),
        ]);
    }
}
