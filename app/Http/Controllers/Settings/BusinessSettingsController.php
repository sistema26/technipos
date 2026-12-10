<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Users\Services\BusinessSettingsService;
use App\Domain\Users\Services\UserContextResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateBusinessRequest;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BusinessSettingsController extends Controller
{
    public function __construct(
        private readonly BusinessSettingsService $businessService,
        private readonly UserContextResolver $contextResolver,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);

        abort_if(! $business instanceof Business, 404, 'Negocio no encontrado.');
        Gate::authorize('update', $business);

        return response()->json([
            'business' => $this->contextResolver->formatBusiness($business),
        ]);
    }

    public function update(UpdateBusinessRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);

        abort_if(! $business instanceof Business, 404, 'Negocio no encontrado.');
        Gate::authorize('update', $business);

        $updated = $this->businessService->updateBusiness(
            business: $business,
            data: $request->validated(),
            logo: $request->file('logo'),
            actor: $user,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'Configuración del negocio actualizada correctamente.',
                'business' => $this->contextResolver->formatBusiness($updated),
            ]);
        }

        return back()->with('success', 'Configuración del negocio actualizada correctamente.');
    }
}
