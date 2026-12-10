<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Users\Services\UserContextResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SwitchBranchRequest;
use App\Models\Branch;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ActiveBranchController extends Controller
{
    public function __construct(
        private readonly UserContextResolver $contextResolver,
    ) {}

    public function store(SwitchBranchRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $branch = Branch::query()
            ->whereKey($request->integer('branch_id'))
            ->where('business_id', $user->business_id)
            ->where('is_active', true)
            ->first();

        if (! $branch instanceof Branch) {
            throw ValidationException::withMessages([
                'branch_id' => 'La sucursal seleccionada no existe, está inactiva o no pertenece a su negocio.',
            ]);
        }

        $previousBranchId = $request->hasSession()
            ? $request->session()->get('active_branch_id', $user->branch_id)
            : $user->branch_id;

        if ($request->hasSession()) {
            $request->session()->put('active_branch_id', $branch->id);
        }

        AuditLogger::record(
            action: 'branch.switched',
            subject: $branch,
            old: ['branch_id' => $previousBranchId],
            new: [
                'branch_id' => $branch->id,
                'branch_code' => $branch->code,
                'branch_name' => $branch->name,
            ],
            user: $user,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Sucursal activa cambiada a {$branch->name}.",
                'branch' => $this->contextResolver->formatBranch($branch),
            ]);
        }

        return back()->with('success', "Sucursal activa cambiada a {$branch->name}.");
    }
}
