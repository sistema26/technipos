<?php

namespace App\Domain\Sales\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\TenantContextCache;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SalesContextResolver
{
    public function __construct(
        private readonly TenantContextCache $contextCache,
    ) {}
    /**
     * Resolve the active business and branch for the authenticated user and request.
     *
     * @return array{user: User, business: Business, branch: Branch}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function resolve(Request $request, ?int $requestedBranchId = null): array
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthorizationException('Debe iniciar sesión para operar el módulo de ventas.');
        }

        if ($user->is_active === false) {
            throw new AuthorizationException('Su usuario se encuentra inactivo.');
        }

        $business = $this->resolveBusiness($request, $user);
        if (! $business instanceof Business || ! $business->is_active) {
            throw ValidationException::withMessages([
                'business' => ['No se encontró un negocio activo asociado a su cuenta.'],
            ]);
        }

        $branch = $this->resolveBranch($request, $user, $business, $requestedBranchId);
        if (! $branch instanceof Branch || ! $branch->is_active) {
            throw ValidationException::withMessages([
                'branch' => ['No se encontró una sucursal activa para registrar la operación.'],
            ]);
        }

        return [
            'user' => $user,
            'business' => $business,
            'branch' => $branch,
        ];
    }

    public function resolveBusiness(Request $request, User $user): ?Business
    {
        if ($user->business_id !== null) {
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
                $found = $this->contextCache->findBusiness((int) $sessionBusinessId);
                if ($found instanceof Business) {
                    return $found;
                }
            }
        }

        return $this->contextCache->findDefaultActiveBusiness();
    }

    public function resolveBranch(
        Request $request,
        User $user,
        Business $business,
        ?int $requestedBranchId = null,
    ): ?Branch {
        $activeBranches = $this->contextCache->activeBranches((int) $business->id);
        $candidateIds = [];

        if ($requestedBranchId !== null) {
            $candidateIds[] = $requestedBranchId;
        }

        if ($request->hasSession()) {
            $sessionBranchId = $request->session()->get('active_branch_id');
            if ($sessionBranchId !== null) {
                $candidateIds[] = (int) $sessionBranchId;
            }
        }

        if ($user->branch_id !== null) {
            $candidateIds[] = (int) $user->branch_id;
        }

        foreach (array_unique($candidateIds) as $branchId) {
            $branch = $activeBranches->first(
                static fn (Branch $b): bool => (int) $b->id === (int) $branchId
            );

            if ($branch instanceof Branch) {
                return $branch;
            }
        }

        return $activeBranches->first();
    }
}
