<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

final class AuditLogger
{
    /**
     * Record an immutable audit log entry for security and domain traceability.
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(
        string $action,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?User $user = null
    ): AuditLog {
        $actor = $user;
        if ($actor === null) {
            $authenticated = Auth::user();
            if ($authenticated instanceof User) {
                $actor = $authenticated;
            }
        }

        $businessId = self::resolveIntegerAttribute($subject, 'business_id')
            ?? $actor?->business_id;

        $branchId = self::resolveIntegerAttribute($subject, 'branch_id')
            ?? $actor?->branch_id;

        $request = app()->bound('request') ? request() : null;

        return AuditLog::query()->create([
            'business_id' => $businessId,
            'branch_id' => $branchId,
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }

    private static function resolveIntegerAttribute(?Model $model, string $attribute): ?int
    {
        if ($model === null) {
            return null;
        }

        $value = $model->getAttribute($attribute);

        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
