<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Users\Services\RolePermissionService;
use App\Domain\Users\Services\UserContextResolver;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(
        private readonly UserContextResolver $contextResolver,
        private readonly RolePermissionService $rolePermissionService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $business = $this->contextResolver->resolveBusiness($user);

        abort_if(! $business instanceof Business, 403, 'Su cuenta no está asociada a un negocio activo.');

        $canManageSettings = $user->can('settings.manage');
        $canManageUsers = $user->can('users.manage');
        $canViewAudit = $user->can('audit.view');

        $allowedTabs = [];
        if ($canManageSettings) {
            $allowedTabs[] = 'business';
            $allowedTabs[] = 'branches';
        }
        if ($canManageUsers) {
            $allowedTabs[] = 'users';
            $allowedTabs[] = 'roles';
        }
        $allowedTabs[] = 'appearance';
        if ($canViewAudit) {
            $allowedTabs[] = 'audit';
        }

        $requestedTab = (string) $request->query('tab', '');
        $activeTab = in_array($requestedTab, $allowedTabs, true)
            ? $requestedTab
            : $allowedTabs[0];

        $branches = ($canManageSettings || $canManageUsers)
            ? Branch::query()
                ->where('business_id', $business->id)
                ->withCount('users')
                ->orderByDesc('is_main')
                ->orderBy('id')
                ->get()
                ->map(fn (Branch $branch): array => $this->contextResolver->formatBranch($branch))
                ->values()
                ->all()
            : [];

        $users = $canManageUsers
            ? User::query()
                ->where('business_id', $business->id)
                ->with(['roles:id,name', 'branch:id,code,name'])
                ->orderBy('name')
                ->get()
                ->map(fn (User $item): array => $this->contextResolver->formatUser($item))
                ->values()
                ->all()
            : [];

        $roles = $canManageUsers
            ? $this->rolePermissionService->listRolesForBusiness($business->id)
            : [];

        $permissionGroups = $canManageUsers
            ? $this->rolePermissionService->listPermissionGroups()
            : [];

        $auditFilters = [
            'search' => trim((string) $request->query('audit_search', '')),
            'action' => trim((string) $request->query('audit_action', '')),
            'user_id' => trim((string) $request->query('audit_user_id', '')),
            'entity' => trim((string) $request->query('audit_entity', '')),
            'date_from' => trim((string) $request->query('audit_date_from', '')),
            'date_to' => trim((string) $request->query('audit_date_to', '')),
        ];

        $auditLogs = null;
        $auditFilterOptions = [
            'actions' => [],
            'entities' => [],
            'users' => [],
        ];

        if ($canViewAudit) {
            $auditLogs = $this->buildAuditPaginator($business->id, $auditFilters, $request);
            $auditFilterOptions = $this->buildAuditFilterOptions($business->id);
        }

        return Inertia::render('Settings/Index', [
            'activeTab' => $activeTab,
            'allowedTabs' => $allowedTabs,
            'capabilities' => [
                'canManageSettings' => $canManageSettings,
                'canManageUsers' => $canManageUsers,
                'canViewAudit' => $canViewAudit,
            ],
            'businessSettings' => $this->contextResolver->formatBusiness($business),
            'branches' => $branches,
            'users' => $users,
            'roles' => $roles,
            'permissionGroups' => $permissionGroups,
            'userAppearance' => $this->contextResolver->resolveAppearancePreferences($user),
            'auditLogs' => $auditLogs,
            'auditFilters' => $auditFilters,
            'auditFilterOptions' => $auditFilterOptions,
        ]);
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    private function buildAuditPaginator(int $businessId, array $filters, Request $request): array
    {
        $query = AuditLog::query()
            ->where('business_id', $businessId)
            ->with(['user:id,name,email', 'branch:id,code,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($filters['action'] !== '') {
            $query->where('action', $filters['action']);
        }

        if ($filters['user_id'] !== '' && ctype_digit($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }

        if ($filters['entity'] !== '') {
            $query->where('auditable_type', $filters['entity']);
        }

        if ($filters['date_from'] !== '') {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== '') {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        if ($filters['search'] !== '') {
            $term = '%'.$filters['search'].'%';
            $query->where(function ($sub) use ($term): void {
                $sub->where('action', 'like', $term)
                    ->orWhere('auditable_type', 'like', $term)
                    ->orWhere('ip_address', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        }

        $perPage = max(10, min(50, (int) $request->query('per_page', 15)));

        $paginator = $query->paginate($perPage, ['*'], 'audit_page')->withQueryString();

        return $paginator->through(function (AuditLog $log): array {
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
        })->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAuditFilterOptions(int $businessId): array
    {
        $actions = AuditLog::query()
            ->where('business_id', $businessId)
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->values()
            ->all();

        $entities = AuditLog::query()
            ->where('business_id', $businessId)
            ->whereNotNull('auditable_type')
            ->select('auditable_type')
            ->distinct()
            ->orderBy('auditable_type')
            ->pluck('auditable_type')
            ->map(fn (string $type): array => [
                'value' => $type,
                'label' => class_basename($type),
            ])
            ->values()
            ->all();

        $users = User::query()
            ->where('business_id', $businessId)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])
            ->values()
            ->all();

        return [
            'actions' => $actions,
            'entities' => $entities,
            'users' => $users,
        ];
    }
}
