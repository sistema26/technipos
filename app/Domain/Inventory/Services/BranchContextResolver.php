<?php

namespace App\Domain\Inventory\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\TenantContextCache;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BranchContextResolver
{
    public function __construct(
        private readonly TenantContextCache $contextCache,
    ) {}

    public function resolveBusiness(Request $request): Business
    {
        $user = $request->user();

        if ($user instanceof User && $user->business_id !== null) {
            if ($user->relationLoaded('business') && $user->business instanceof Business) {
                return $user->business;
            }

            $found = $this->contextCache->findBusiness((int) $user->business_id);
            if ($found instanceof Business) {
                $user->setRelation('business', $found);

                return $found;
            }
        }

        if ($request->hasSession()) {
            $sessionBusinessId = $request->session()->get('active_business_id');
            if ($sessionBusinessId !== null) {
                $business = $this->contextCache->findBusiness((int) $sessionBusinessId);
                if ($business instanceof Business) {
                    return $business;
                }
            }
        }

        $fallback = $this->contextCache->findDefaultActiveBusiness();
        if ($fallback instanceof Business) {
            return $fallback;
        }

        throw new HttpException(403, 'No se encontró un negocio activo asociado a la sesión.');
    }

    public function resolveBranch(Request $request, ?Business $business = null, ?int $requestedBranchId = null): Branch
    {
        $business ??= $this->resolveBusiness($request);
        $user = $request->user();
        $activeBranches = $this->contextCache->activeBranches((int) $business->id);

        if ($requestedBranchId !== null) {
            $branch = $activeBranches->first(
                static fn (Branch $b): bool => (int) $b->id === $requestedBranchId
            );

            if ($branch instanceof Branch) {
                return $branch;
            }

            throw new HttpException(403, 'La sucursal seleccionada no pertenece a este negocio o está inactiva.');
        }

        if ($request->hasSession()) {
            $sessionBranchId = $request->session()->get('active_branch_id');
            if ($sessionBranchId !== null) {
                $sessionBranch = $activeBranches->first(
                    static fn (Branch $b): bool => (int) $b->id === (int) $sessionBranchId
                );

                if ($sessionBranch instanceof Branch) {
                    return $sessionBranch;
                }
            }
        }

        if ($user instanceof User && $user->branch_id !== null) {
            $userBranch = $activeBranches->first(
                static fn (Branch $b): bool => (int) $b->id === (int) $user->branch_id
            );

            if ($userBranch instanceof Branch) {
                return $userBranch;
            }
        }

        $mainBranch = $activeBranches->first();

        if ($mainBranch instanceof Branch) {
            return $mainBranch;
        }

        throw new HttpException(403, 'No se encontró una sucursal activa para este negocio.');
    }
}
