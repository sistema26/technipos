<?php

namespace App\Domain\Reports\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\TenantContextCache;
use Illuminate\Http\Request;

class ReportScopeResolver
{
    public function __construct(
        private readonly TenantContextCache $contextCache,
    ) {}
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
        return $this->contextCache->activeBranches((int) $business->id)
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
            if (is_numeric($sessionBusinessId)) {
                $found = $this->contextCache->findBusiness((int) $sessionBusinessId);
                if ($found instanceof Business) {
                    return $found;
                }
            }
        }

        return $this->contextCache->findDefaultActiveBusiness();
    }

    private function resolveBranch(Request $request, mixed $user, Business $business): ?Branch
    {
        $activeBranches = $this->contextCache->activeBranches((int) $business->id);

        if ($request->query->has('branch_id')) {
            $raw = trim((string) $request->query('branch_id', ''));

            if ($raw === '' || $raw === 'all' || $raw === '0') {
                return null;
            }

            if (ctype_digit($raw)) {
                $requested = $activeBranches->first(
                    static fn (Branch $b): bool => (int) $b->id === (int) $raw
                );

                if ($requested instanceof Branch) {
                    return $requested;
                }
            }
        }

        if ($request->hasSession()) {
            $sessionBranchId = $request->session()->get('active_branch_id');
            if (is_numeric($sessionBranchId)) {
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

        return $activeBranches->first();
    }
}
