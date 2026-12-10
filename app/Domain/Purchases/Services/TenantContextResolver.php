<?php

namespace App\Domain\Purchases\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use RuntimeException;

final class TenantContextResolver
{
    public function resolveBusinessId(Request $request): int
    {
        $user = $request->user();

        if ($user instanceof User && $user->business_id !== null) {
            return (int) $user->business_id;
        }

        if ($request->hasSession()) {
            $sessionBusinessId = $request->session()->get('active_business_id');
            if ($sessionBusinessId !== null) {
                $exists = Business::query()->whereKey((int) $sessionBusinessId)->exists();
                if ($exists) {
                    return (int) $sessionBusinessId;
                }
            }
        }

        $fallbackId = Business::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->value('id');

        if ($fallbackId === null) {
            throw new RuntimeException('No se pudo resolver el negocio activo para la operación.');
        }

        return (int) $fallbackId;
    }

    public function resolveBranchId(Request $request, int $businessId, ?int $requestedBranchId = null): int
    {
        if ($requestedBranchId !== null) {
            $branchId = Branch::query()
                ->whereKey($requestedBranchId)
                ->where('business_id', $businessId)
                ->where('is_active', true)
                ->value('id');

            if ($branchId !== null) {
                return (int) $branchId;
            }
        }

        if ($request->hasSession()) {
            $sessionBranchId = $request->session()->get('active_branch_id');
            if ($sessionBranchId !== null) {
                $branchId = Branch::query()
                    ->whereKey((int) $sessionBranchId)
                    ->where('business_id', $businessId)
                    ->where('is_active', true)
                    ->value('id');

                if ($branchId !== null) {
                    return (int) $branchId;
                }
            }
        }

        $user = $request->user();
        if ($user instanceof User && $user->branch_id !== null) {
            $branchId = Branch::query()
                ->whereKey((int) $user->branch_id)
                ->where('business_id', $businessId)
                ->where('is_active', true)
                ->value('id');

            if ($branchId !== null) {
                return (int) $branchId;
            }
        }

        $mainBranchId = Branch::query()
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->value('id');

        if ($mainBranchId === null) {
            throw new RuntimeException('No se encontró una sucursal activa para el negocio.');
        }

        return (int) $mainBranchId;
    }

    public function isApiRequest(Request $request): bool
    {
        if ($request->is('api/*')) {
            return true;
        }

        return $request->wantsJson() && ! $request->header('X-Inertia');
    }
}
