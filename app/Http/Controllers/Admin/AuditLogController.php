<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $action = (string) $request->query('action', '');
        $tenant = trim((string) $request->query('tenant', ''));

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($tenant !== '', fn ($q) => $q->where('tenant_id', 'like', "%{$tenant}%"))
            ->latest('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (AuditLog $l) => self::present($l));

        return Inertia::render('Admin/Audit/Index', [
            'logs' => Inertia::scroll($logs),
            'filters' => ['action' => $action, 'tenant' => $tenant],
            'actionLabels' => AuditLog::ACTION_LABELS,
        ]);
    }

    /** @return array<string, mixed> */
    public static function present(AuditLog $l): array
    {
        return [
            'id' => $l->id,
            'action' => $l->action,
            'action_label' => AuditLog::ACTION_LABELS[$l->action] ?? $l->action,
            'description' => $l->description,
            'tenant_id' => $l->tenant_id,
            'user' => $l->user?->name ?? 'النظام (مهمة مجدولة)',
            'ip' => $l->ip,
            'at' => $l->created_at?->toIso8601String(),
        ];
    }
}
