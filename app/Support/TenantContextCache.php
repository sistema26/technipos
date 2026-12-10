<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Branch;
use App\Models\Business;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Low-latency, serializable_classes-safe cache for hot tenant metadata (businesses & active branches).
 *
 * Uses plain scalar arrays in the cache store (compatible with config('cache.serializable_classes') === false)
 * plus per-request in-memory memoization, and automatically avoids the remote `database` cache driver so
 * tenant context lookups never pay extra network round-trips to PostgreSQL.
 */
final class TenantContextCache
{
    private const int TTL_SECONDS = 300;

    private const string DEFAULT_BUSINESS_KEY = 'technipos:ctx:default_business_id';

    /** @var array<int, array<string, mixed>|null> */
    private array $businessMemo = [];

    /** @var array<int, list<array<string, mixed>>> */
    private array $activeBranchesMemo = [];

    private bool $defaultBusinessResolved = false;

    private ?int $defaultBusinessIdMemo = null;

    public function findBusiness(int $businessId): ?Business
    {
        if (array_key_exists($businessId, $this->businessMemo)) {
            return $this->hydrateBusiness($this->businessMemo[$businessId]);
        }

        $cacheKey = $this->businessKey($businessId);

        try {
            $store = $this->store();
            $cached = $store->get($cacheKey);

            if (is_array($cached)) {
                $attrs = ($cached['__missing'] ?? false) === true ? null : $cached;
                $this->businessMemo[$businessId] = $attrs;

                return $this->hydrateBusiness($attrs);
            }
        } catch (Throwable) {
            // Fall through to DB query
        }

        try {
            $row = Business::query()->toBase()->where('id', $businessId)->first();
        } catch (Throwable) {
            return null;
        }

        $attrs = $row !== null ? (array) $row : null;
        $this->businessMemo[$businessId] = $attrs;

        try {
            $this->store()->put($cacheKey, $attrs ?? ['__missing' => true], self::TTL_SECONDS);
        } catch (Throwable) {
            // Non-fatal if cache store is unavailable
        }

        return $this->hydrateBusiness($attrs);
    }

    public function findDefaultActiveBusiness(): ?Business
    {
        $id = $this->resolveDefaultActiveBusinessId();

        return $id !== null ? $this->findBusiness($id) : null;
    }

    public function resolveDefaultActiveBusinessId(): ?int
    {
        if ($this->defaultBusinessResolved) {
            return $this->defaultBusinessIdMemo;
        }

        try {
            $cached = $this->store()->get(self::DEFAULT_BUSINESS_KEY);
            if (is_array($cached) && array_key_exists('id', $cached)) {
                $this->defaultBusinessResolved = true;
                $this->defaultBusinessIdMemo = $cached['id'] !== null ? (int) $cached['id'] : null;

                return $this->defaultBusinessIdMemo;
            }
        } catch (Throwable) {
            // Fall through to DB query
        }

        try {
            $row = Business::query()
                ->toBase()
                ->where('is_active', true)
                ->orderBy('id')
                ->first();
        } catch (Throwable) {
            return null;
        }

        $this->defaultBusinessResolved = true;

        if ($row === null) {
            $this->defaultBusinessIdMemo = null;

            try {
                $this->store()->put(self::DEFAULT_BUSINESS_KEY, ['id' => null], 60);
            } catch (Throwable) {
            }

            return null;
        }

        $attrs = (array) $row;
        $id = (int) $attrs['id'];
        $this->defaultBusinessIdMemo = $id;
        $this->businessMemo[$id] = $attrs;

        try {
            $store = $this->store();
            $store->put(self::DEFAULT_BUSINESS_KEY, ['id' => $id], self::TTL_SECONDS);
            $store->put($this->businessKey($id), $attrs, self::TTL_SECONDS);
        } catch (Throwable) {
        }

        return $id;
    }

    /**
     * Return all active branches for a business, ordered by is_main DESC, id ASC.
     *
     * @return Collection<int, Branch>
     */
    public function activeBranches(int $businessId): Collection
    {
        if (array_key_exists($businessId, $this->activeBranchesMemo)) {
            return $this->hydrateBranches($this->activeBranchesMemo[$businessId]);
        }

        $cacheKey = $this->branchesKey($businessId);

        try {
            $cached = $this->store()->get($cacheKey);
            if (is_array($cached)) {
                $this->activeBranchesMemo[$businessId] = $cached;

                return $this->hydrateBranches($cached);
            }
        } catch (Throwable) {
            // Fall through to DB query
        }

        try {
            $rows = Branch::query()
                ->toBase()
                ->where('business_id', $businessId)
                ->where('is_active', true)
                ->orderByDesc('is_main')
                ->orderBy('id')
                ->get()
                ->map(static fn (object $row): array => (array) $row)
                ->values()
                ->all();
        } catch (Throwable) {
            return collect();
        }

        $this->activeBranchesMemo[$businessId] = $rows;

        try {
            $this->store()->put($cacheKey, $rows, self::TTL_SECONDS);
        } catch (Throwable) {
        }

        return $this->hydrateBranches($rows);
    }

    public function findActiveBranch(int $businessId, int $branchId): ?Branch
    {
        return $this->activeBranches($businessId)->first(
            static fn (Branch $branch): bool => (int) $branch->id === $branchId
        );
    }

    public function findMainOrFirstActiveBranch(int $businessId): ?Branch
    {
        return $this->activeBranches($businessId)->first();
    }

    public function forgetBusiness(?int $businessId = null): void
    {
        $this->defaultBusinessResolved = false;
        $this->defaultBusinessIdMemo = null;

        if ($businessId !== null) {
            unset($this->businessMemo[$businessId], $this->activeBranchesMemo[$businessId]);
        } else {
            $this->businessMemo = [];
            $this->activeBranchesMemo = [];
        }

        try {
            $store = $this->store();
            $store->forget(self::DEFAULT_BUSINESS_KEY);
            if ($businessId !== null) {
                $store->forget($this->businessKey($businessId));
                $store->forget($this->branchesKey($businessId));
            }
        } catch (Throwable) {
        }
    }

    public function forgetBranches(int $businessId): void
    {
        unset($this->activeBranchesMemo[$businessId]);

        try {
            $this->store()->forget($this->branchesKey($businessId));
        } catch (Throwable) {
        }
    }

    private function store(): CacheRepository
    {
        // Never route hot tenant context cache to a remote DB table; fall back to local file cache.
        if (config('cache.default') === 'database') {
            return Cache::store('file');
        }

        return Cache::store();
    }

    private function businessKey(int $businessId): string
    {
        return "technipos:ctx:business:{$businessId}";
    }

    private function branchesKey(int $businessId): string
    {
        return "technipos:ctx:branches:active:{$businessId}";
    }

    /**
     * @param  array<string, mixed>|null  $attrs
     */
    private function hydrateBusiness(?array $attrs): ?Business
    {
        if ($attrs === null) {
            return null;
        }

        /** @var Business $model */
        $model = (new Business())->newFromBuilder($attrs);

        return $model;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, Branch>
     */
    private function hydrateBranches(array $rows): Collection
    {
        $prototype = new Branch();

        return collect($rows)->map(static function (array $attrs) use ($prototype): Branch {
            /** @var Branch $model */
            $model = $prototype->newFromBuilder($attrs);

            return $model;
        });
    }
}
