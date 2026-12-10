<?php

use App\Domain\Users\Services\UserContextResolver;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes (TechNiPos)
|--------------------------------------------------------------------------
*/

Route::get('/', function (Request $request, UserContextResolver $contextResolver): RedirectResponse {
    $user = $request->user();

    if ($user instanceof User) {
        return redirect($contextResolver->resolveLoginRedirect($user));
    }

    return redirect()->route('login');
})->name('home');

require __DIR__.'/modules/auth_settings_web.php';
require __DIR__.'/modules/inventory_web.php';
require __DIR__.'/modules/purchases_web.php';
require __DIR__.'/modules/sales_web.php';
require __DIR__.'/modules/kardex_reports_web.php';
