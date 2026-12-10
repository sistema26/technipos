<?php

namespace App\Domain\Purchases\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\TenantContextCache;
use Illuminate\Http\Request;
use RuntimeException;

final class TenantContextResolver
{
    public function __construct(
        private readonly TenantContextCache $contextCache,
    ) {}

    public function resolveBusinessId(Request $request): int
    {
        $user = $request->user();

        if ($user instanceof User && $user->business_id !== null) {
            return (int) $user->business_id;
        }

        if ($request->hasSession()) {
            $sessionBusinessId = $request->session()->get('active_business_id');
            if ($sessionBusinessId !== null) {
                if ($this->contextCache->findBusiness((int) $sessionBusinessId) instanceof Business) {
                    return (int) $sessionBusinessId;
                }
            }
        }

        $fallbackId = $this->contextCache->resolveDefaultActiveBusinessId();

        if ($fallbackId === null) {
            throw new RuntimeException('No se pudo resolver el negocio activo para la operación.');
        }

        return $fallbackId;
    }

    public function resolveBranchId(Request $request, int $businessId, ?int $requestedBranchId = null): int
    {
        $activeBranches = $this->contextCache->activeBranches($businessId);

        if ($requestedBranchId !== null) {
            $branch = $activeBranches->first(
                static fn (Branch $b): bool => (int) $b->id === $requestedBranchId
            );

            if ($branch instanceof Branch) {
                return (int) $branch->id;
            }
        }

        if ($request->hasSession()) {
            $sessionBranchId = $request->session()->get('active_branch_id');
            if ($sessionBranchId !== null) {
                $branch = $activeBranches->first(
                    static fn (Branch $b): bool => (int) $b->id === (int) $sessionBranchId
                );

                if ($branch instanceof Branch) {
                    return (int) $branch->id;
                }
            }
        }

        $user = $request->user();
        if ($user instanceof User && $user->branch_id !== null) {
            $branch = $activeBranches->first(
                static fn (Branch $b): bool => (int) $b->id === (int) $user->branch_id
            );

            if ($branch instanceof Branch) {
                return (int) $branch->id;
            }
        }

        $mainBranch = $activeBranches->first();

        if (! $mainBranch instanceof Branch) {
            throw new RuntimeException('No se encontró una sucursal activa para el negocio.');
        }

        return (int) $mainBranch->id;
    }

    public function isApiRequest(Request $request): bool
    {
        if ($request->is('api/*')) {
            return true;
        }

        return $request->wantsJson() && ! $request->header('X-Inertia');
    }
}
