<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Users\Services\UserManagementService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateAppearanceRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class AppearanceController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function update(UpdateAppearanceRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('updateAppearance', $user);

        $appearance = $this->userService->updateAppearance($user, $request->validated());

        if ($request->hasSession()) {
            $request->session()->put([
                'appearance.palette' => $appearance['palette'],
                'appearance.theme' => $appearance['theme'],
                'appearance.density' => $appearance['density'],
                'appearance.scale' => $appearance['scale'],
                'appearance.sidebar_collapsed' => $appearance['sidebar_collapsed'],
            ]);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'Preferencias de apariencia guardadas correctamente.',
                'appearance' => $appearance,
            ]);
        }

        return back()->with('success', 'Preferencias de apariencia guardadas correctamente.');
    }
}
