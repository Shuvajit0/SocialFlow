<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The audit log, read-only (there is no route that changes it).
 */
class AdminAuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'admin' => trim((string) $request->query('admin', '')),
            'action' => trim((string) $request->query('action', '')),
            'subject_type' => trim((string) $request->query('subject_type', '')),
            'subject_id' => $request->integer('subject_id') ?: null,
        ];

        $logs = AdminAuditLog::query()
            ->when($filters['admin'] !== '', fn ($q) => $q->whereRaw('lower(admin_email) = ?', [mb_strtolower($filters['admin'])]))
            ->when($filters['action'] !== '', fn ($q) => $q->where('action', $filters['action']))
            ->when($filters['subject_type'] !== '', fn ($q) => $q->where('subject_type', $filters['subject_type']))
            ->when($filters['subject_id'] !== null, fn ($q) => $q->where('subject_id', $filters['subject_id']))
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (AdminAuditLog $log) => self::present($log));

        return Inertia::render('admin/audit-log', [
            'logs' => $logs,
            'filters' => $filters,
            'actions' => AdminAuditLog::query()->distinct()->orderBy('action')->pluck('action'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(AdminAuditLog $log): array
    {
        return [
            'id' => $log->id,
            'admin_email' => $log->admin_email,
            'action' => $log->action,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'subject_label' => $log->subject_label,
            'reason' => $log->reason,
            'metadata' => $log->metadata,
            'ip' => $log->ip,
            'created_at' => $log->created_at->toIso8601String(),
        ];
    }
}
