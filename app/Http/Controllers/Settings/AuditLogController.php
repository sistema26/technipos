<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Users\Services\UserContextResolver;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function __construct(
        private readonly UserContextResolver $contextResolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);

        abort_if(! $business instanceof Business, 404, 'Negocio no encontrado.');
        Gate::authorize('viewAudit', $business);

        $query = AuditLog::query()
            ->where('business_id', $business->id)
            ->with(['user:id,name,email', 'branch:id,code,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($action = trim((string) $request->query('action', ''))) {
            $query->where('action', $action);
        }

        $userId = trim((string) $request->query('user_id', ''));
        if ($userId !== '' && ctype_digit($userId)) {
            $query->where('user_id', (int) $userId);
        }

        if ($entity = trim((string) $request->query('entity', ''))) {
            $query->where('auditable_type', $entity);
        }

        if ($dateFrom = trim((string) $request->query('date_from', ''))) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = trim((string) $request->query('date_to', ''))) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $term = '%'.$search.'%';
            $query->where(function ($sub) use ($term): void {
                $sub->where('action', 'like', $term)
                    ->orWhere('auditable_type', 'like', $term)
                    ->orWhere('ip_address', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        }

        $perPage = max(10, min(100, (int) $request->query('per_page', 15)));
        $paginator = $query->paginate($perPage)->withQueryString();

        $paginator->through(function (AuditLog $log): array {
            return [
                'id' => $log->id,
                'business_id' => $log->business_id,
                'branch_id' => $log->branch_id,
                'branch' => $log->branch ? [
                    'id' => $log->branch->id,
                    'code' => $log->branch->code,
                    'name' => $log->branch->name,
                ] : null,
                'user_id' => $log->user_id,
                'user' => $log->user ? [
                    'id' => $log->user->id,
                    'name' => $log->user->name,
                    'email' => $log->user->email,
                ] : null,
                'action' => $log->action,
                'auditable_type' => $log->auditable_type,
                'auditable_label' => $log->auditable_type ? class_basename($log->auditable_type) : null,
                'auditable_id' => $log->auditable_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        });

        return response()->json($paginator);
    }
}
