<?php

namespace App\Domain\Reports\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;

class ReportScopeResolver
{
    /**
     * Resolve the active business and branch scope for web (Inertia) or stateless API requests.
     * Supports `branch_id=all` (returning null branch_id) while always enforcing `business_id`.
     *
     * @return array{business: Business, branch: ?Branch, branch_id: ?int, branch_scope: string}
     */
    public function resolve(Request $request): array
    {
        $user = $request->user();
        $business = $this->resolveBusiness($request, $user);

        abort_if($business === null, 404, 'No se encontró un comercio activo.');

        $branch = $this->resolveBranch($request, $user, $business);

        return [
            'business' => $business,
            'branch' => $branch,
            'branch_id' => $branch?->id,
            'branch_scope' => $branch !== null ? (string) $branch->id : 'all',
        ];
    }

    /**
     * Return active branches for the given business for filter dropdowns.
     *
     * @return list<array{id: int, code: string, name: string, is_main: bool}>
     */
    public function activeBranches(Business $business): array
    {
        return Branch::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'is_main'])
            ->map(fn (Branch $b): array => [
                'id' => $b->id,
                'code' => $b->code,
                'name' => $b->name,
                'is_main' => (bool) $b->is_main,
            ])
            ->values()
            ->all();
    }

    private function resolveBusiness(Request $request, mixed $user): ?Business
    {
        if ($user instanceof User && $user->business_id !== null) {
            $user->loadMissing('business');
            if ($user->business instanceof Business) {
                return $user->business;
            }
        }

        if ($request->hasSession()) {
            $sessionBusinessId = $request->session()->get('active_business_id');
            if (is_numeric($sessionBusinessId)) {
                $found = Business::query()->find((int) $sessionBusinessId);
                if ($found instanceof Business) {
                    return $found;
                }
            }
        }

        return Business::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    private function resolveBranch(Request $request, mixed $user, Business $business): ?Branch
    {
        if ($request->query->has('branch_id')) {
            $raw = trim((string) $request->query('branch_id', ''));

            if ($raw === '' || $raw === 'all' || $raw === '0') {
                return null;
            }

            if (ctype_digit($raw)) {
                $requested = Branch::query()
                    ->whereKey((int) $raw)
                    ->where('business_id', $business->id)
                    ->where('is_active', true)
                    ->first();

                if ($requested instanceof Branch) {
                    return $requested;
                }
            }
        }

        if ($request->hasSession()) {
            $sessionBranchId = $request->session()->get('active_branch_id');
            if (is_numeric($sessionBranchId)) {
                $sessionBranch = Branch::query()
                    ->whereKey((int) $sessionBranchId)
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

        return Branch::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->first();
    }
}
