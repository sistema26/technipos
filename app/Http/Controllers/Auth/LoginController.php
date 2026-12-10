<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Users\Services\UserContextResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(
        private readonly UserContextResolver $contextResolver,
    ) {}

    public function create(Request $request): Response
    {
        return Inertia::render('Auth/Login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $request->authenticate();

        $request->session()->regenerate();

        $business = $this->contextResolver->resolveBusiness($user);
        $branch = $this->contextResolver->resolveActiveBranch($request, $user, $business);

        if ($business !== null) {
            $request->session()->put('active_business_id', $business->id);
        }

        if ($branch !== null) {
            $request->session()->put('active_branch_id', $branch->id);
        }

        // Reset any stale session appearance keys so user's persisted preferences take effect
        $prefs = $this->contextResolver->resolveAppearancePreferences($user);
        $request->session()->put([
            'appearance.palette' => $prefs['palette'],
            'appearance.theme' => $prefs['theme'],
            'appearance.density' => $prefs['density'],
            'appearance.scale' => $prefs['scale'],
            'appearance.sidebar_collapsed' => $prefs['sidebar_collapsed'],
        ]);

        AuditLogger::record(
            action: 'auth.login',
            subject: $user,
            old: null,
            new: [
                'channel' => 'web',
                'branch_id' => $branch?->id,
                'roles' => $user->getRoleNames()->values()->all(),
            ],
            user: $user,
        );

        $redirectTo = $this->contextResolver->resolveLoginRedirect($user);

        return redirect()->intended($redirectTo);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            AuditLogger::record(
                action: 'auth.logout',
                subject: $user,
                old: null,
                new: [
                    'channel' => 'web',
                    'branch_id' => $request->session()->get('active_branch_id', $user->branch_id),
                ],
                user: $user,
            );
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('success', 'Sesión cerrada correctamente.');
    }
}
