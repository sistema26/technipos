<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;
use Throwable;

class HandleInertiaRequests extends Middleware
{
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
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $businessModel = $this->resolveBusinessModel($request, $user);
        $branchModel = $this->resolveBranchModel($request, $user, $businessModel);
        $branches = $this->resolveBranchesPayload($businessModel);

        $businessPayload = $this->formatBusiness($businessModel);
        $branchPayload = $this->formatBranch($branchModel);

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name', 'TechNiPos'),
                'locale' => app()->getLocale(),
            ],
            'auth' => [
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
            ],
            'business' => $businessPayload,
            'branch' => $branchPayload,
            'branches' => $branches,
            'currency' => [
                'code' => $businessPayload['currency_code'],
                'symbol' => $businessPayload['currency_symbol'],
                'secondary_code' => $businessPayload['secondary_currency_code'],
                'exchange_rate' => $businessPayload['exchange_rate'],
                'locale' => config('technipos.currency.locale', 'es-NI'),
                'decimals' => (int) config('technipos.currency.decimals', 2),
            ],
            'appearance' => $this->resolveAppearance($request, $user),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'info' => fn () => $request->session()->get('info'),
            ],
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
            return $user->getRoleNames()->values()->all();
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
            return $user->getAllPermissions()->pluck('name')->values()->all();
        } catch (Throwable) {
            return [];
        }
    }

    protected function resolveBusinessModel(Request $request, mixed $user): ?Business
    {
        try {
            if (! Schema::hasTable('businesses')) {
                return null;
            }

            if ($user instanceof User && $user->business_id !== null) {
                $user->loadMissing('business');
                if ($user->business instanceof Business) {
                    return $user->business;
                }
            }

            $sessionBusinessId = $request->session()->get('active_business_id');
            if ($sessionBusinessId !== null) {
                $found = Business::query()->find($sessionBusinessId);
                if ($found instanceof Business) {
                    return $found;
                }
            }

            return Business::query()->where('is_active', true)->orderBy('id')->first();
        } catch (Throwable) {
            return null;
        }
    }

    protected function resolveBranchModel(Request $request, mixed $user, ?Business $business): ?Branch
    {
        try {
            if (! Schema::hasTable('branches')) {
                return null;
            }

            $sessionBranchId = $request->session()->get('active_branch_id');
            if ($sessionBranchId !== null) {
                $query = Branch::query()->whereKey($sessionBranchId)->where('is_active', true);
                if ($business !== null) {
                    $query->where('business_id', $business->id);
                }
                $sessionBranch = $query->first();
                if ($sessionBranch instanceof Branch) {
                    return $sessionBranch;
                }
            }

            if ($user instanceof User && $user->branch_id !== null) {
                $user->loadMissing('branch');
                if ($user->branch instanceof Branch) {
                    return $user->branch;
                }
            }

            if ($business !== null) {
                return Branch::query()
                    ->where('business_id', $business->id)
                    ->where('is_active', true)
                    ->orderByDesc('is_main')
                    ->orderBy('id')
                    ->first();
            }

            return null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function resolveBranchesPayload(?Business $business): array
    {
        if ($business === null) {
            return [];
        }

        try {
            return Branch::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderByDesc('is_main')
                ->orderBy('id')
                ->get()
                ->map(fn (Branch $branch): array => $this->formatBranch($branch))
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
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
