<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Users\Services\BranchManagementService;
use App\Domain\Users\Services\UserContextResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreBranchRequest;
use App\Http\Requests\Settings\UpdateBranchRequest;
use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BranchSettingsController extends Controller
{
    public function __construct(
        private readonly BranchManagementService $branchService,
        private readonly UserContextResolver $contextResolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);

        abort_if(! $business instanceof Business, 404, 'Negocio no encontrado.');
        Gate::authorize('manageBranches', $business);

        $branches = Branch::query()
            ->where('business_id', $business->id)
            ->withCount('users')
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->get()
            ->map(fn (Branch $branch): array => $this->contextResolver->formatBranch($branch))
            ->values()
            ->all();

        return response()->json(['branches' => $branches]);
    }

    public function store(StoreBranchRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);

        abort_if(! $business instanceof Business, 404, 'Negocio no encontrado.');
        Gate::authorize('manageBranches', $business);

        $branch = $this->branchService->create($business, $request->validated(), $user);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Sucursal {$branch->name} creada correctamente.",
                'branch' => $this->contextResolver->formatBranch($branch),
            ], 201);
        }

        return back()->with('success', "Sucursal {$branch->name} creada correctamente.");
    }

    public function update(UpdateBranchRequest $request, Branch $branch): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);

        abort_if(! $business instanceof Business || (int) $branch->business_id !== (int) $business->id, 403, 'Acceso denegado a esta sucursal.');
        Gate::authorize('manageBranches', $business);

        $updated = $this->branchService->update($branch, $request->validated(), $user);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Sucursal {$updated->name} actualizada correctamente.",
                'branch' => $this->contextResolver->formatBranch($updated),
            ]);
        }

        return back()->with('success', "Sucursal {$updated->name} actualizada correctamente.");
    }

    public function toggleActive(Request $request, Branch $branch): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);

        abort_if(! $business instanceof Business || (int) $branch->business_id !== (int) $business->id, 403, 'Acceso denegado a esta sucursal.');
        Gate::authorize('manageBranches', $business);

        $updated = $this->branchService->toggleActive($branch, $user);

        // If the currently active session branch was deactivated, switch session to the main active branch
        if (! $updated->is_active && $request->hasSession() && (int) $request->session()->get('active_branch_id') === (int) $updated->id) {
            $fallback = Branch::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderByDesc('is_main')
                ->orderBy('id')
                ->first();
            if ($fallback instanceof Branch) {
                $request->session()->put('active_branch_id', $fallback->id);
            }
        }

        $statusLabel = $updated->is_active ? 'activada' : 'desactivada';

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Sucursal {$updated->name} {$statusLabel} correctamente.",
                'branch' => $this->contextResolver->formatBranch($updated),
            ]);
        }

        return back()->with('success', "Sucursal {$updated->name} {$statusLabel} correctamente.");
    }
}
