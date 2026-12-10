<?php

namespace App\Domain\Users\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class UserManagementService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Business $business, array $data, User $actor): User
    {
        return DB::transaction(function () use ($business, $data, $actor): User {
            $branch = $this->validateBranchForBusiness($business, $data['branch_id'] ?? null);
            $role = $this->resolveRole((string) $data['role']);

            $user = User::query()->create([
                'business_id' => $business->id,
                'branch_id' => $branch?->id,
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'password' => Hash::make((string) $data['password']),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'appearance_preferences' => [
                    'palette' => 'mercado',
                    'theme' => 'light',
                    'density' => 'comfortable',
                    'scale' => 'md',
                    'sidebar_collapsed' => false,
                ],
            ]);

            $user->syncRoles([$role]);
            $user->setRelation('roles', collect([$role]));
            $user->setRelation('branch', $branch);

            AuditLogger::record(
                action: 'user.created',
                subject: $user,
                old: null,
                new: $this->snapshot($user),
                user: $actor,
            );

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $target, array $data, User $actor): User
    {
        return DB::transaction(function () use ($target, $data, $actor): User {
            $target->loadMissing(['roles:id,name', 'branch:id,code,name']);
            $oldSnapshot = $this->snapshot($target);

            $business = Business::query()->findOrFail($target->business_id);
            $branch = $this->validateBranchForBusiness($business, $data['branch_id'] ?? null);
            $branchId = $branch?->id;
            $role = $this->resolveRole((string) $data['role']);

            $nextActive = array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : (bool) $target->is_active;

            if ((int) $target->id === (int) $actor->id && ! $nextActive) {
                throw ValidationException::withMessages([
                    'is_active' => 'No puede desactivar su propia cuenta mientras está en sesión.',
                ]);
            }

            $wasAdmin = $target->hasRole('administrador');
            $willBeAdmin = $role->name === 'administrador' && $nextActive;

            if ($wasAdmin && ! $willBeAdmin) {
                $this->ensureAnotherActiveAdminExists($target);
            }

            $target->fill([
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'branch_id' => $branchId,
                'is_active' => $nextActive,
            ]);

            $target->save();
            $target->syncRoles([$role]);

            if (! $nextActive) {
                $target->tokens()->delete();
            }

            $target->refresh()->load(['roles:id,name', 'branch:id,code,name']);

            AuditLogger::record(
                action: 'user.updated',
                subject: $target,
                old: $oldSnapshot,
                new: $this->snapshot($target),
                user: $actor,
            );

            return $target;
        });
    }

    public function toggleActive(User $target, User $actor): User
    {
        return DB::transaction(function () use ($target, $actor): User {
            if ((int) $target->id === (int) $actor->id) {
                throw ValidationException::withMessages([
                    'is_active' => 'No puede desactivar su propia cuenta.',
                ]);
            }

            $target->loadMissing(['roles:id,name', 'branch:id,code,name']);
            $oldSnapshot = $this->snapshot($target);
            $nextActive = ! $target->is_active;

            if (! $nextActive && $target->hasRole('administrador')) {
                $this->ensureAnotherActiveAdminExists($target);
            }

            $target->is_active = $nextActive;
            $target->save();

            if (! $nextActive) {
                $target->tokens()->delete();
            }

            $target->refresh()->load(['roles:id,name', 'branch:id,code,name']);

            AuditLogger::record(
                action: $nextActive ? 'user.activated' : 'user.deactivated',
                subject: $target,
                old: $oldSnapshot,
                new: $this->snapshot($target),
                user: $actor,
            );

            return $target;
        });
    }

    public function resetPassword(User $target, string $newPassword, User $actor): User
    {
        return DB::transaction(function () use ($target, $newPassword, $actor): User {
            $target->password = Hash::make($newPassword);
            $target->save();

            // Revoke API tokens so compromised or old sessions must re-authenticate
            $revokedTokens = $target->tokens()->delete();

            AuditLogger::record(
                action: 'user.password_reset',
                subject: $target,
                old: null,
                new: [
                    'target_email' => $target->email,
                    'revoked_tokens' => $revokedTokens,
                    'reset_by' => $actor->email,
                ],
                user: $actor,
            );

            return $target->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $preferences
     * @return array{palette: string, theme: string, density: string, scale: string, sidebar_collapsed: bool}
     */
    public function updateAppearance(User $user, array $preferences): array
    {
        $current = is_array($user->appearance_preferences) ? $user->appearance_preferences : [];

        $merged = [
            'palette' => (string) ($preferences['palette'] ?? $current['palette'] ?? 'mercado'),
            'theme' => (string) ($preferences['theme'] ?? $current['theme'] ?? 'light'),
            'density' => (string) ($preferences['density'] ?? $current['density'] ?? 'comfortable'),
            'scale' => (string) ($preferences['scale'] ?? $current['scale'] ?? 'md'),
            'sidebar_collapsed' => array_key_exists('sidebar_collapsed', $preferences)
                ? (bool) $preferences['sidebar_collapsed']
                : (bool) ($current['sidebar_collapsed'] ?? false),
        ];

        $user->appearance_preferences = $merged;
        $user->save();

        AuditLogger::record(
            action: 'user.appearance_updated',
            subject: $user,
            old: $current !== [] ? $current : null,
            new: $merged,
            user: $user,
        );

        return $merged;
    }

    private function validateBranchForBusiness(Business $business, mixed $branchId): ?Branch
    {
        if ($branchId === null || $branchId === '') {
            return null;
        }

        $branch = Branch::query()
            ->whereKey((int) $branchId)
            ->where('business_id', $business->id)
            ->first(['id', 'business_id', 'code', 'name', 'is_active']);

        if (! $branch instanceof Branch) {
            throw ValidationException::withMessages([
                'branch_id' => 'La sucursal seleccionada no pertenece a este negocio.',
            ]);
        }

        return $branch;
    }

    private function resolveRole(string $roleName): Role
    {
        $role = Role::query()
            ->where('name', trim($roleName))
            ->where('guard_name', 'web')
            ->first();

        if (! $role instanceof Role) {
            throw ValidationException::withMessages([
                'role' => 'El rol seleccionado no existe.',
            ]);
        }

        return $role;
    }

    private function ensureAnotherActiveAdminExists(User $excluding): void
    {
        $otherAdmins = User::query()
            ->where('business_id', $excluding->business_id)
            ->whereKeyNot($excluding->id)
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', 'administrador'))
            ->count();

        if ($otherAdmins === 0) {
            throw ValidationException::withMessages([
                'role' => 'Debe permanecer al menos un usuario Administrador activo en el negocio.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'branch_id' => $user->branch_id,
            'is_active' => (bool) $user->is_active,
            'roles' => $user->roles->pluck('name')->values()->all(),
        ];
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
