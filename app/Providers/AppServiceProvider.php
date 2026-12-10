<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use App\Policies\BusinessPolicy;
use App\Policies\ProductPolicy;
use App\Policies\PurchasePolicy;
use App\Policies\SalePolicy;
use App\Policies\UserPolicy;
use App\Support\TenantContextCache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContextCache::class, static fn (): TenantContextCache => new TenantContextCache());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Gate::policy(Business::class, BusinessPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Purchase::class, PurchasePolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        Business::saved(static fn (Business $business) => app(TenantContextCache::class)->forgetBusiness($business->id));
        Business::deleted(static fn (Business $business) => app(TenantContextCache::class)->forgetBusiness($business->id));
        Branch::saved(static fn (Branch $branch) => app(TenantContextCache::class)->forgetBranches((int) $branch->business_id));
        Branch::deleted(static fn (Branch $branch) => app(TenantContextCache::class)->forgetBranches((int) $branch->business_id));
    }
}
