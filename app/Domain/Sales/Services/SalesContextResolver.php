<?php

namespace App\Domain\Sales\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class SalesContextResolver
{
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
            $user->loadMissing('business');
            if ($user->business instanceof Business) {
                return $user->business;
            }
        }

        if ($request->hasSession()) {
            $sessionBusinessId = $request->session()->get('active_business_id');
            if ($sessionBusinessId !== null) {
                $found = Business::query()->find($sessionBusinessId);
                if ($found instanceof Business) {
                    return $found;
                }
            }
        }

        return Business::query()->where('is_active', true)->orderBy('id')->first();
    }

    public function resolveBranch(
        Request $request,
        User $user,
        Business $business,
        ?int $requestedBranchId = null,
    ): ?Branch {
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
            $branch = Branch::query()
                ->whereKey($branchId)
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->first();

            if ($branch instanceof Branch) {
                return $branch;
            }
        }

        return Branch::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->first();
    }
}
