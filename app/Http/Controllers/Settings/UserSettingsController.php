<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Users\Services\UserContextResolver;
use App\Domain\Users\Services\UserManagementService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ResetUserPasswordRequest;
use App\Http\Requests\Settings\StoreUserRequest;
use App\Http\Requests\Settings\UpdateUserRequest;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserSettingsController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
        private readonly UserContextResolver $contextResolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        /** @var User $actor */
        $actor = $request->user();

        $users = User::query()
            ->where('business_id', $actor->business_id)
            ->with(['roles:id,name', 'branch:id,code,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $item): array => $this->contextResolver->formatUser($item))
            ->values()
            ->all();

        return response()->json(['users' => $users]);
    }

    public function store(StoreUserRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $business = $this->contextResolver->resolveBusiness($actor);

        abort_if(! $business instanceof Business, 404, 'Negocio no encontrado.');

        $created = $this->userService->create($business, $request->validated(), $actor);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Usuario {$created->name} creado correctamente.",
                'user' => $this->contextResolver->formatUser($created),
            ], 201);
        }

        return back()->with('success', "Usuario {$created->name} creado correctamente.");
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->userService->update($user, $request->validated(), $actor);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Usuario {$updated->name} actualizado correctamente.",
                'user' => $this->contextResolver->formatUser($updated),
            ]);
        }

        return back()->with('success', "Usuario {$updated->name} actualizado correctamente.");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse|JsonResponse
    {
        Gate::authorize('toggleActive', $user);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->userService->toggleActive($user, $actor);
        $statusLabel = $updated->is_active ? 'activado' : 'desactivado';

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Usuario {$updated->name} {$statusLabel} correctamente.",
                'user' => $this->contextResolver->formatUser($updated),
            ]);
        }

        return back()->with('success', "Usuario {$updated->name} {$statusLabel} correctamente.");
    }

    public function resetPassword(ResetUserPasswordRequest $request, User $user): RedirectResponse|JsonResponse
    {
        Gate::authorize('resetPassword', $user);

        /** @var User $actor */
        $actor = $request->user();

        $this->userService->resetPassword($user, (string) $request->validated('password'), $actor);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Contraseña restablecida para {$user->name}.",
            ]);
        }

        return back()->with('success', "Contraseña restablecida para {$user->name}.");
    }
}
