<?php

namespace App\Domain\Users\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\TenantContextCache;
use Illuminate\Http\Request;

class UserContextResolver
{
    public function __construct(
        private readonly TenantContextCache $contextCache,
    ) {}

    public function resolveBusiness(User $user): ?Business
    {
        if ($user->business_id === null) {
            return null;
        }

        if ($user->relationLoaded('business') && $user->business instanceof Business) {
            return $user->business;
        }

        $business = $this->contextCache->findBusiness((int) $user->business_id);
        if ($business instanceof Business) {
            $user->setRelation('business', $business);
        }

        return $business;
    }

    public function resolveActiveBranch(Request $request, User $user, ?Business $business = null): ?Branch
    {
        $business ??= $this->resolveBusiness($user);

        if ($business === null) {
            return null;
        }

        $activeBranches = $this->contextCache->activeBranches((int) $business->id);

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

        if ($user->branch_id !== null) {
            $userBranch = $activeBranches->first(
                static fn (Branch $b): bool => (int) $b->id === (int) $user->branch_id
            );

            if ($userBranch instanceof Branch) {
                return $userBranch;
            }
        }

        return $activeBranches->first();
    }

    /**
     * Resolve post-login destination: /pos if user only holds the `vendedor` role, else /dashboard.
     */
    public function resolveLoginRedirect(User $user): string
    {
        $roleNames = $user->getRoleNames()
            ->map(fn (string $role): string => strtolower($role))
            ->values()
            ->all();

        if ($roleNames === ['vendedor']) {
            return '/pos';
        }

        return '/dashboard';
    }

    /**
     * Resolve the public URL for a stored business logo path.
     */
    public function resolveLogoUrl(?string $logoPath): ?string
    {
        if ($logoPath === null || trim($logoPath) === '') {
            return null;
        }

        if (str_starts_with($logoPath, 'http://') || str_starts_with($logoPath, 'https://') || str_starts_with($logoPath, '/')) {
            return $logoPath;
        }

        return '/storage/'.ltrim($logoPath, '/');
    }

    /**
     * @return array<string, mixed>
     */
    public function formatBusiness(Business $business): array
    {
        return [
            'id' => $business->id,
            'name' => $business->name,
            'legal_name' => $business->legal_name,
            'tax_id' => $business->tax_id,
            'currency_code' => $business->currency_code,
            'currency_symbol' => $business->currency_symbol,
            'secondary_currency_code' => $business->secondary_currency_code,
            'exchange_rate' => (string) $business->exchange_rate,
            'tax_rate' => (string) $business->tax_rate,
            'allow_negative_stock' => (bool) $business->allow_negative_stock,
            'logo_path' => $business->logo_path,
            'logo_url' => $this->resolveLogoUrl($business->logo_path),
            'settings' => $business->settings ?? [],
            'is_active' => (bool) $business->is_active,
            'updated_at' => $business->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatBranch(Branch $branch): array
    {
        return [
            'id' => $branch->id,
            'business_id' => $branch->business_id,
            'code' => $branch->code,
            'name' => $branch->name,
            'address' => $branch->address,
            'phone' => $branch->phone,
            'is_main' => (bool) $branch->is_main,
            'is_active' => (bool) $branch->is_active,
            'users_count' => isset($branch->users_count) ? (int) $branch->users_count : null,
            'created_at' => $branch->created_at?->toIso8601String(),
            'updated_at' => $branch->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatUser(User $user): array
    {
        $user->loadMissing(['roles:id,name', 'branch:id,code,name']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'business_id' => $user->business_id,
            'branch_id' => $user->branch_id,
            'branch' => $user->branch ? [
                'id' => $user->branch->id,
                'code' => $user->branch->code,
                'name' => $user->branch->name,
            ] : null,
            'is_active' => (bool) $user->is_active,
            'appearance_preferences' => $this->resolveAppearancePreferences($user),
            'roles' => $user->roles->pluck('name')->values()->all(),
            'created_at' => $user->created_at?->toIso8601String(),
            'updated_at' => $user->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{palette: string, theme: string, density: string, scale: string, sidebar_collapsed: bool}
     */
    public function resolveAppearancePreferences(?User $user): array
    {
        $prefs = ($user !== null && is_array($user->appearance_preferences))
            ? $user->appearance_preferences
            : [];

        return [
            'palette' => (string) ($prefs['palette'] ?? 'mercado'),
            'theme' => (string) ($prefs['theme'] ?? config('technipos.appearance.theme', 'light')),
            'density' => (string) ($prefs['density'] ?? config('technipos.appearance.density', 'comfortable')),
            'scale' => (string) ($prefs['scale'] ?? 'md'),
            'sidebar_collapsed' => (bool) ($prefs['sidebar_collapsed'] ?? false),
        ];
    }
}
