<?php

namespace App\Domain\Suppliers\Services;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class SupplierQueryService
{
    /**
     * @param  array{search?: ?string, status?: ?string, per_page?: ?int}  $filters
     */
    public function paginate(int $businessId, array $filters = []): LengthAwarePaginator
    {
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        $status = $filters['status'] ?? 'all';
        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 15)));

        $query = Supplier::query()
            ->where('business_id', $businessId)
            ->withCount([
                'purchases',
                'purchases as received_purchases_count' => fn (Builder $q) => $q->where('status', Purchase::STATUS_RECEIVED),
                'purchases as pending_purchases_count' => fn (Builder $q) => $q->where('status', Purchase::STATUS_PENDING),
            ])
            ->withSum([
                'purchases as received_purchases_total' => fn (Builder $q) => $q->where('status', Purchase::STATUS_RECEIVED),
            ], 'total')
            ->withSum('purchases as total_purchases_amount', 'total');

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('tax_id', 'like', $like);
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $paginator = $query
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        $paginator->through(fn (Supplier $supplier): array => $this->formatSupplier($supplier));

        return $paginator;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(int $businessId): array
    {
        $totalSuppliers = Supplier::query()
            ->where('business_id', $businessId)
            ->count();

        $activeSuppliers = Supplier::query()
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->count();

        $totalPurchasesCount = Purchase::query()
            ->where('business_id', $businessId)
            ->where('status', '!=', Purchase::STATUS_CANCELLED)
            ->count();

        $receivedTotals = Purchase::query()
            ->where('business_id', $businessId)
            ->where('status', Purchase::STATUS_RECEIVED)
            ->pluck('total');

        $receivedVolume = '0.00';
        foreach ($receivedTotals as $amount) {
            $receivedVolume = Money::add($receivedVolume, (string) $amount);
        }

        return [
            'total_suppliers' => $totalSuppliers,
            'active_suppliers' => $activeSuppliers,
            'inactive_suppliers' => max(0, $totalSuppliers - $activeSuppliers),
            'total_purchases_count' => $totalPurchasesCount,
            'received_purchases_volume' => $receivedVolume,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatSupplier(Supplier $supplier): array
    {
        $receivedTotal = $supplier->getAttribute('received_purchases_total');
        $allTotal = $supplier->getAttribute('total_purchases_amount');

        return [
            'id' => $supplier->id,
            'business_id' => $supplier->business_id,
            'name' => $supplier->name,
            'contact_name' => $supplier->contact_name,
            'phone' => $supplier->phone,
            'email' => $supplier->email,
            'tax_id' => $supplier->tax_id,
            'address' => $supplier->address,
            'notes' => $supplier->notes,
            'is_active' => (bool) $supplier->is_active,
            'purchases_count' => (int) ($supplier->getAttribute('purchases_count') ?? 0),
            'received_purchases_count' => (int) ($supplier->getAttribute('received_purchases_count') ?? 0),
            'pending_purchases_count' => (int) ($supplier->getAttribute('pending_purchases_count') ?? 0),
            'received_purchases_total' => $receivedTotal !== null ? Money::normalize((string) $receivedTotal) : '0.00',
            'total_purchases_amount' => $allTotal !== null ? Money::normalize((string) $allTotal) : '0.00',
            'created_at' => $supplier->created_at?->toIso8601String(),
            'updated_at' => $supplier->updated_at?->toIso8601String(),
        ];
    }
}
