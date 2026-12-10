<?php

namespace App\Domain\Inventory\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BranchContextResolver
{
    public function resolveBusiness(Request $request): Business
    {
        $user = $request->user();

        if ($user instanceof User && $user->business_id !== null) {
            $user->loadMissing('business');
            if ($user->business instanceof Business) {
                return $user->business;
            }
        }

        if ($request->hasSession()) {
            $sessionBusinessId = $request->session()->get('active_business_id');
            if ($sessionBusinessId !== null) {
                $business = Business::query()->find($sessionBusinessId);
                if ($business instanceof Business) {
                    return $business;
                }
            }
        }

        $fallback = Business::query()->where('is_active', true)->orderBy('id')->first();
        if ($fallback instanceof Business) {
            return $fallback;
        }

        throw new HttpException(403, 'No se encontró un negocio activo asociado a la sesión.');
    }

    public function resolveBranch(Request $request, ?Business $business = null, ?int $requestedBranchId = null): Branch
    {
        $business ??= $this->resolveBusiness($request);
        $user = $request->user();

        if ($requestedBranchId !== null) {
            $branch = Branch::query()
                ->whereKey($requestedBranchId)
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->first();

            if ($branch instanceof Branch) {
                return $branch;
            }

            throw new HttpException(403, 'La sucursal seleccionada no pertenece a este negocio o está inactiva.');
        }

        if ($request->hasSession()) {
            $sessionBranchId = $request->session()->get('active_branch_id');
            if ($sessionBranchId !== null) {
                $sessionBranch = Branch::query()
                    ->whereKey($sessionBranchId)
                    ->where('business_id', $business->id)
                    ->where('is_active', true)
                    ->first();

                if ($sessionBranch instanceof Branch) {
                    return $sessionBranch;
                }
            }
        }

        if ($user instanceof User && $user->branch_id !== null) {
            $userBranch = Branch::query()
                ->whereKey($user->branch_id)
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->first();

            if ($userBranch instanceof Branch) {
                return $userBranch;
            }
        }

        $mainBranch = Branch::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->first();

        if ($mainBranch instanceof Branch) {
            return $mainBranch;
        }

        throw new HttpException(403, 'No se encontró una sucursal activa para este negocio.');
    }
}
