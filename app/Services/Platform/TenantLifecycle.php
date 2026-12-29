<?php

namespace App\Services\Platform;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/** FR-PLT-06/07/12: status, plan and cancellation of a store. */
class TenantLifecycle
{
    public function suspend(Tenant $tenant, string $reason, ?string $note = null): void
    {
        if ($tenant->status === Tenant::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['status' => 'المتجر ملغي؛ استعده أولًا.']);
        }

        $tenant->update(['status' => Tenant::STATUS_SUSPENDED, 'suspended_reason' => $reason]);

        AuditLog::record('tenant.suspended', 'إيقاف المتجر: '.(Tenant::SUSPEND_REASONS[$reason] ?? $reason).($note ? " — {$note}" : ''), $tenant->id, [
            'reason' => $reason,
            'note' => $note,
        ]);
    }

    public function activate(Tenant $tenant): void
    {
        if ($tenant->status === Tenant::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['status' => 'المتجر ملغي؛ استخدم «استعادة».']);
        }

        $tenant->update(['status' => Tenant::STATUS_ACTIVE, 'suspended_reason' => null]);

        AuditLog::record('tenant.activated', 'إعادة تفعيل المتجر', $tenant->id);
    }

    public function changePlan(Tenant $tenant, Plan $plan, ?string $cycle = null): void
    {
        $from = ['plan' => $tenant->plan, 'billing_cycle' => $tenant->billing_cycle];

        $tenant->plan = $plan->key;

        // Only the annual plan runs on a yearly cycle; its term is managed by
        // BillingService::recordAnnualPayment(). Every other plan is monthly and
        // drops any previous annual term end.
        if ($plan->billingMode() === 'annual') {
            $tenant->billing_cycle = 'yearly';
        } else {
            $tenant->billing_cycle = 'monthly';
            $tenant->current_period_ends_at = null;
        }

        $tenant->save();
        $cycle = $tenant->billing_cycle;

        AuditLog::record('tenant.plan_changed', "تغيير الباقة إلى {$plan->name} (".Tenant::BILLING_CYCLES[$cycle].')', $tenant->id, [
            'from' => $from,
            'to' => ['plan' => $plan->key, 'billing_cycle' => $cycle],
        ]);
    }

    public function cancel(Tenant $tenant, ?string $note = null): void
    {
        $days = (int) config('plans.billing.retention_days', 30);

        $tenant->update([
            'status' => Tenant::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'purge_at' => now()->addDays($days),
        ]);

        AuditLog::record('tenant.cancelled', "إلغاء الاشتراك؛ الحذف النهائي بعد {$days} يومًا".($note ? " — {$note}" : ''), $tenant->id, [
            'purge_at' => $tenant->purge_at?->toIso8601String(),
            'note' => $note,
        ]);
    }

    public function restore(Tenant $tenant): void
    {
        if ($tenant->status !== Tenant::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['status' => 'المتجر غير ملغي.']);
        }

        $tenant->update([
            'status' => Tenant::STATUS_ACTIVE,
            'suspended_reason' => null,
            'cancelled_at' => null,
            'purge_at' => null,
        ]);

        AuditLog::record('tenant.restored', 'استعادة المتجر خلال فترة الاحتفاظ', $tenant->id);
    }

    /** Permanently deletes cancelled stores whose retention period has ended. Returns the deleted ids. */
    public function purgeExpired(): array
    {
        $purged = [];

        Tenant::query()
            ->where('status', Tenant::STATUS_CANCELLED)
            ->whereNotNull('purge_at')
            ->where('purge_at', '<=', now())
            ->get()
            ->each(function (Tenant $tenant) use (&$purged) {
                $id = $tenant->id;
                $name = $tenant->name;
                $storage = storage_path(config('tenancy.filesystem.suffix_base', 'tenant').$id);

                // TenantDeleted → DeleteDatabase job drops urcashop_tenant_{id}.
                $tenant->delete();

                if (File::isDirectory($storage)) {
                    File::deleteDirectory($storage);
                }

                AuditLog::record('tenant.purged', "حذف نهائي للمتجر {$name} بعد انتهاء فترة الاحتفاظ", $id);
                $purged[] = $id;
            });

        return $purged;
    }
}
