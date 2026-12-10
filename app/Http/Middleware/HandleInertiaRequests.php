<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\TenantContextCache;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Middleware;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        private readonly TenantContextCache $contextCache,
    ) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * Heavy props are wrapped in lazy closures so non-Inertia responses (POST/PUT/DELETE redirects,
     * JSON API calls, file downloads) execute ZERO shared context or RBAC queries.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var array{business: array<string, mixed>, branch: array<string, mixed>, branches: list<array<string, mixed>>}|null $resolvedTenant */
        $resolvedTenant = null;

        $tenant = function () use ($request, &$resolvedTenant): array {
            if ($resolvedTenant !== null) {
                return $resolvedTenant;
            }

            $user = $request->user();
            $businessModel = $this->resolveBusinessModel($request, $user);
            $activeBranches = $businessModel !== null
                ? $this->contextCache->activeBranches((int) $businessModel->id)
                : collect();
            $branchModel = $this->resolveBranchModel($request, $user, $businessModel, $activeBranches);

            $resolvedTenant = [
                'business' => $this->formatBusiness($businessModel),
                'branch' => $this->formatBranch($branchModel),
                'branches' => $activeBranches
                    ->map(fn (Branch $branch): array => $this->formatBranch($branch))
                    ->values()
                    ->all(),
            ];

            return $resolvedTenant;
        };

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name', 'TechNiPos'),
                'locale' => app()->getLocale(),
            ],
            'auth' => function () use ($request): array {
                $user = $request->user();

                return [
                    'user' => $user ? [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->getAttribute('phone'),
                        'business_id' => $user->getAttribute('business_id'),
                        'branch_id' => $user->getAttribute('branch_id'),
                        'is_active' => (bool) ($user->getAttribute('is_active') ?? true),
                        'appearance_preferences' => $user->getAttribute('appearance_preferences'),
                    ] : null,
                    'roles' => $this->resolveRoles($user),
                    'permissions' => $this->resolvePermissions($user),
                ];
            },
            'business' => fn (): array => $tenant()['business'],
            'branch' => fn (): array => $tenant()['branch'],
            'branches' => fn (): array => $tenant()['branches'],
            'currency' => function () use ($tenant): array {
                $businessPayload = $tenant()['business'];

                return [
                    'code' => $businessPayload['currency_code'],
                    'symbol' => $businessPayload['currency_symbol'],
                    'secondary_code' => $businessPayload['secondary_currency_code'],
                    'exchange_rate' => $businessPayload['exchange_rate'],
                    'locale' => config('technipos.currency.locale', 'es-NI'),
                    'decimals' => (int) config('technipos.currency.decimals', 2),
                ];
            },
            'appearance' => fn (): array => $this->resolveAppearance($request, $request->user()),
            'flash' => Inertia::always(static fn (): array => [
                'success' => $request->hasSession() ? $request->session()->get('success') : null,
                'error' => $request->hasSession() ? $request->session()->get('error') : null,
                'warning' => $request->hasSession() ? $request->session()->get('warning') : null,
                'info' => $request->hasSession() ? $request->session()->get('info') : null,
            ]),
        ];
    }

    /**
     * @return list<string>
     */
    protected function resolveRoles(mixed $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        try {
            $user->loadMissing('roles');

            return $user->roles->pluck('name')->values()->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    protected function resolvePermissions(mixed $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        try {
            $user->loadMissing('roles');

            $roleIds = [];
            foreach ($user->roles as $role) {
                $roleIds[(int) $role->id] = true;
            }

            $permissionNames = [];

            if ($roleIds !== []) {
                $cachedPermissions = app(PermissionRegistrar::class)->getPermissions();
                foreach ($cachedPermissions as $permission) {
                    foreach ($permission->roles as $permRole) {
                        if (isset($roleIds[(int) $permRole->id])) {
                            $permissionNames[$permission->name] = true;
                            break;
                        }
                    }
                }
            }

            if ($user->relationLoaded('permissions')) {
                foreach ($user->permissions as $directPermission) {
                    $permissionNames[$directPermission->name] = true;
                }
            }

            return array_keys($permissionNames);
        } catch (Throwable) {
            return [];
        }
    }

    protected function resolveBusinessModel(Request $request, mixed $user): ?Business
    {
        try {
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

            $sessionBusinessId = $request->hasSession()
                ? $request->session()->get('active_business_id')
                : null;

            if ($sessionBusinessId !== null) {
                $found = $this->contextCache->findBusiness((int) $sessionBusinessId);
                if ($found instanceof Business) {
                    return $found;
                }
            }

            return $this->contextCache->findDefaultActiveBusiness();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  Collection<int, Branch>  $activeBranches
     */
    protected function resolveBranchModel(
        Request $request,
        mixed $user,
        ?Business $business,
        Collection $activeBranches
    ): ?Branch {
        try {
            $sessionBranchId = $request->hasSession()
                ? $request->session()->get('active_branch_id')
                : null;

            if ($sessionBranchId !== null) {
                $sessionBranch = $activeBranches->first(
                    static fn (Branch $b): bool => (int) $b->id === (int) $sessionBranchId
                );

                if ($sessionBranch instanceof Branch) {
                    return $sessionBranch;
                }
            }

            if ($user instanceof User && $user->branch_id !== null) {
                $userBranch = $activeBranches->first(
                    static fn (Branch $b): bool => (int) $b->id === (int) $user->branch_id
                );

                if ($userBranch instanceof Branch) {
                    return $userBranch;
                }

                if ($user->relationLoaded('branch') && $user->branch instanceof Branch) {
                    return $user->branch;
                }
            }

            if ($business !== null) {
                return $activeBranches->first();
            }

            return null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatBusiness(?Business $business): array
    {
        if ($business !== null) {
            return [
                'id' => $business->id,
                'name' => $business->name,
                'legal_name' => $business->legal_name,
                'tax_id' => $business->tax_id,
                'currency_code' => $business->currency_code,
                'currency_symbol' => $business->currency_symbol,
                'secondary_currency_code' => $business->secondary_currency_code,
                'exchange_rate' => $business->exchange_rate,
                'tax_rate' => $business->tax_rate,
                'allow_negative_stock' => $business->allow_negative_stock,
                'logo_path' => $business->logo_path,
                'settings' => $business->settings ?? [],
                'is_active' => $business->is_active,
            ];
        }

        return [
            'id' => null,
            'name' => config('technipos.defaults.business_name', 'TechNiPos'),
            'legal_name' => null,
            'tax_id' => null,
            'currency_code' => config('technipos.currency.code', 'NIO'),
            'currency_symbol' => config('technipos.currency.symbol', 'C$'),
            'secondary_currency_code' => 'USD',
            'exchange_rate' => '36.6243',
            'tax_rate' => '0.00',
            'allow_negative_stock' => false,
            'logo_path' => null,
            'settings' => [],
            'is_active' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatBranch(?Branch $branch): array
    {
        if ($branch !== null) {
            return [
                'id' => $branch->id,
                'business_id' => $branch->business_id,
                'code' => $branch->code,
                'name' => $branch->name,
                'address' => $branch->address,
                'phone' => $branch->phone,
                'is_main' => $branch->is_main,
                'is_active' => $branch->is_active,
            ];
        }

        return [
            'id' => null,
            'business_id' => null,
            'code' => config('technipos.defaults.branch_code', 'MAIN'),
            'name' => config('technipos.defaults.branch_name', 'Sucursal Principal'),
            'address' => null,
            'phone' => null,
            'is_main' => true,
            'is_active' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveAppearance(Request $request, mixed $user): array
    {
        $prefs = ($user instanceof User && is_array($user->appearance_preferences))
            ? $user->appearance_preferences
            : [];

        return [
            'palette' => $request->session()->get(
                'appearance.palette',
                $prefs['palette'] ?? $request->cookie('technipos_palette', 'mercado')
            ),
            'theme' => $request->session()->get(
                'appearance.theme',
                $prefs['theme'] ?? $request->cookie('technipos_theme', config('technipos.appearance.theme', 'light'))
            ),
            'density' => $request->session()->get(
                'appearance.density',
                $prefs['density'] ?? config('technipos.appearance.density', 'comfortable')
            ),
            'scale' => $request->session()->get(
                'appearance.scale',
                $prefs['scale'] ?? 'md'
            ),
            'sidebar_collapsed' => (bool) $request->session()->get(
                'appearance.sidebar_collapsed',
                $prefs['sidebar_collapsed'] ?? false
            ),
        ];
    }
}
