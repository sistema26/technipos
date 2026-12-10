<?php

namespace App\Domain\Users\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantContextCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BranchManagementService
{
    public function __construct(
        private readonly TenantContextCache $contextCache,
    ) {}
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Business $business, array $data, User $actor): Branch
    {
        return DB::transaction(function () use ($business, $data, $actor): Branch {
            $isMain = (bool) ($data['is_main'] ?? false);
            $isActive = (bool) ($data['is_active'] ?? true);

            if ($isMain) {
                $isActive = true;
                Branch::query()
                    ->where('business_id', $business->id)
                    ->where('is_main', true)
                    ->update(['is_main' => false]);
            }

            $branch = Branch::query()->create([
                'business_id' => $business->id,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'is_main' => $isMain,
                'is_active' => $isActive,
            ]);

            AuditLogger::record(
                action: 'branch.created',
                subject: $branch,
                old: null,
                new: $this->snapshot($branch),
                user: $actor,
            );

            $this->contextCache->forgetBranches((int) $business->id);

            return $branch;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Branch $branch, array $data, User $actor): Branch
    {
        return DB::transaction(function () use ($branch, $data, $actor): Branch {
            $oldSnapshot = $this->snapshot($branch);
            $isMain = (bool) ($data['is_main'] ?? $branch->is_main);
            $isActive = (bool) ($data['is_active'] ?? $branch->is_active);

            if (! $isActive) {
                $this->ensureCanDeactivate($branch);
            }

            if ($isMain && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => 'La sucursal principal debe permanecer activa.',
                ]);
            }

            if ($isMain && ! $branch->is_main) {
                Branch::query()
                    ->where('business_id', $branch->business_id)
                    ->whereKeyNot($branch->id)
                    ->where('is_main', true)
                    ->update(['is_main' => false]);
            }

            $branch->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'is_main' => $isMain,
                'is_active' => $isActive,
            ]);

            $branch->save();

            AuditLogger::record(
                action: 'branch.updated',
                subject: $branch,
                old: $oldSnapshot,
                new: $this->snapshot($branch),
                user: $actor,
            );

            $this->contextCache->forgetBranches((int) $branch->business_id);

            return $branch->refresh();
        });
    }

    public function toggleActive(Branch $branch, User $actor): Branch
    {
        return DB::transaction(function () use ($branch, $actor): Branch {
            $oldSnapshot = $this->snapshot($branch);
            $nextActive = ! $branch->is_active;

            if (! $nextActive) {
                $this->ensureCanDeactivate($branch);
            }

            $branch->is_active = $nextActive;
            $branch->save();

            AuditLogger::record(
                action: $nextActive ? 'branch.activated' : 'branch.deactivated',
                subject: $branch,
                old: $oldSnapshot,
                new: $this->snapshot($branch),
                user: $actor,
            );

            $this->contextCache->forgetBranches((int) $branch->business_id);

            return $branch->refresh();
        });
    }

    private function ensureCanDeactivate(Branch $branch): void
    {
        if ($branch->is_main) {
            throw ValidationException::withMessages([
                'is_active' => 'No se puede desactivar la sucursal principal. Designe otra sucursal principal primero.',
            ]);
        }

        $otherActiveCount = Branch::query()
            ->where('business_id', $branch->business_id)
            ->whereKeyNot($branch->id)
            ->where('is_active', true)
            ->count();

        if ($otherActiveCount === 0) {
            throw ValidationException::withMessages([
                'is_active' => 'Debe existir al menos una sucursal activa en el negocio.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Branch $branch): array
    {
        return [
            'code' => $branch->code,
            'name' => $branch->name,
            'address' => $branch->address,
            'phone' => $branch->phone,
            'is_main' => (bool) $branch->is_main,
            'is_active' => (bool) $branch->is_active,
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
