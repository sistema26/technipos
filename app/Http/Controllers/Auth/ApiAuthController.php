<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Users\Services\UserContextResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ApiLoginRequest;
use App\Models\Branch;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiAuthController extends Controller
{
    public function __construct(
        private readonly UserContextResolver $contextResolver,
    ) {}

    public function login(ApiLoginRequest $request): JsonResponse
    {
        $user = $request->authenticate();
        $deviceName = trim((string) ($request->input('device_name') ?: $request->userAgent() ?: 'technipos-api'));
        $deviceName = mb_substr($deviceName, 0, 120);

        $plainTextToken = $user->createToken($deviceName)->plainTextToken;

        $business = $this->contextResolver->resolveBusiness($user);
        $branch = $this->contextResolver->resolveActiveBranch($request, $user, $business);

        AuditLogger::record(
            action: 'auth.login',
            subject: $user,
            old: null,
            new: [
                'channel' => 'api',
                'device' => $deviceName,
                'branch_id' => $branch?->id,
            ],
            user: $user,
        );

        return response()->json([
            'token' => $plainTextToken,
            'token_type' => 'Bearer',
            'redirect_to' => $this->contextResolver->resolveLoginRedirect($user),
            'user' => $this->contextResolver->formatUser($user),
            'roles' => $user->getRoleNames()->values()->all(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            'business' => $business ? $this->contextResolver->formatBusiness($business) : null,
            'branch' => $branch ? $this->contextResolver->formatBranch($branch) : null,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);
        $branch = $this->contextResolver->resolveActiveBranch($request, $user, $business);

        $branches = $business !== null
            ? Branch::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderByDesc('is_main')
                ->orderBy('id')
                ->get()
                ->map(fn (Branch $item): array => $this->contextResolver->formatBranch($item))
                ->values()
                ->all()
            : [];

        return response()->json([
            'user' => $this->contextResolver->formatUser($user),
            'roles' => $user->getRoleNames()->values()->all(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            'business' => $business ? $this->contextResolver->formatBusiness($business) : null,
            'branch' => $branch ? $this->contextResolver->formatBranch($branch) : null,
            'branches' => $branches,
            'appearance' => $this->contextResolver->resolveAppearancePreferences($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        AuditLogger::record(
            action: 'auth.logout',
            subject: $user,
            old: null,
            new: ['channel' => 'api'],
            user: $user,
        );

        $currentToken = $user->currentAccessToken();
        if ($currentToken !== null && method_exists($currentToken, 'delete')) {
            $currentToken->delete();
        }

        return response()->json([
            'message' => 'Sesión API cerrada correctamente.',
        ]);
    }
}
