<?php

namespace App\Domain\Kardex\Services;

use App\Models\Kardex;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

class KardexQueryService
{
    /**
     * Canonical Kardex movement types with Spanish display labels and semantic tones.
     *
     * @var array<string, array{label: string, direction: 'in'|'out', tone: string}>
     */
    public const array MOVEMENT_TYPES = [
        StockMovement::TYPE_PURCHASE_RECEIVED => [
            'label' => 'Compra recibida',
            'direction' => 'in',
            'tone' => 'success',
        ],
        StockMovement::TYPE_SALE_CONFIRMED => [
            'label' => 'Venta confirmada',
            'direction' => 'out',
            'tone' => 'primary',
        ],
        StockMovement::TYPE_SALE_RETURN => [
            'label' => 'Devolución de venta',
            'direction' => 'in',
            'tone' => 'warning',
        ],
        StockMovement::TYPE_SALE_VOID => [
            'label' => 'Anulación de venta',
            'direction' => 'in',
            'tone' => 'danger',
        ],
        StockMovement::TYPE_SUPPLIER_RETURN => [
            'label' => 'Devolución a proveedor',
            'direction' => 'out',
            'tone' => 'warning',
        ],
        StockMovement::TYPE_ADJUSTMENT_IN => [
            'label' => 'Ajuste de entrada',
            'direction' => 'in',
            'tone' => 'success',
        ],
        StockMovement::TYPE_ADJUSTMENT_OUT => [
            'label' => 'Ajuste de salida',
            'direction' => 'out',
            'tone' => 'danger',
        ],
        StockMovement::TYPE_INITIAL_STOCK => [
            'label' => 'Inventario inicial',
            'direction' => 'in',
            'tone' => 'neutral',
        ],
    ];

    /**
     * Return movement type options for frontend filters.
     *
     * @return list<array{value: string, label: string, direction: string, tone: string}>
     */
    public function movementTypeOptions(): array
    {
        $options = [];
        foreach (self::MOVEMENT_TYPES as $value => $meta) {
            $options[] = [
                'value' => $value,
                'label' => $meta['label'],
                'direction' => $meta['direction'],
                'tone' => $meta['tone'],
            ];
        }

        return $options;
    }

    public static function labelForType(string $type): string
    {
        return self::MOVEMENT_TYPES[$type]['label'] ?? ucfirst(str_replace('_', ' ', $type));
    }

    /**
     * Build a strictly scoped, immutable read query over the kardex ledger.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Kardex>
     */
    public function buildFilteredQuery(int $businessId, ?int $branchId, array $filters = []): Builder
    {
        $query = Kardex::query()
            ->where('business_id', $businessId);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $productId = isset($filters['product_id']) && is_numeric($filters['product_id'])
            ? (int) $filters['product_id']
            : null;
        if ($productId !== null && $productId > 0) {
            $query->where('product_id', $productId);
        }

        $movementType = isset($filters['movement_type']) ? trim((string) $filters['movement_type']) : '';
        if ($movementType !== '' && array_key_exists($movementType, self::MOVEMENT_TYPES)) {
            $query->where('movement_type', $movementType);
        }

        $from = $this->parseDate($filters['from'] ?? null);
        if ($from !== null) {
            $query->where('movement_date', '>=', $from->startOfDay());
        }

        $to = $this->parseDate($filters['to'] ?? null);
        if ($to !== null) {
            $query->where('movement_date', '<=', $to->endOfDay());
        }

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function (Builder $sub) use ($like): void {
                $sub->whereRaw('LOWER(document_reference) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(notes, \'\')) LIKE ?', [$like])
                    ->orWhereHas('product', function (Builder $prod) use ($like): void {
                        $prod->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(sku) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(barcode, \'\')) LIKE ?', [$like]);
                    });
            });
        }

        return $query
            ->orderByDesc('movement_date')
            ->orderByDesc('id');
    }

    /**
     * Paginate kardex movements along with bcmath-exact period totals.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     entries: LengthAwarePaginator<int, Kardex>,
     *     summary: array{total_movements: int, total_in: string, total_out: string, total_cost: string},
     *     movement_types: list<array{value: string, label: string, direction: string, tone: string}>
     * }
     */
    public function paginate(int $businessId, ?int $branchId, array $filters = [], int $perPage = 25): array
    {
        $clampedPerPage = max(10, min(100, $perPage));
        $baseQuery = $this->buildFilteredQuery($businessId, $branchId, $filters);

        // Compute bcmath-exact summary across all matched rows
        $summaryRows = (clone $baseQuery)
            ->reorder()
            ->get(['quantity_in', 'quantity_out', 'total_cost']);

        $totalIn = '0.0000';
        $totalOut = '0.0000';
        $totalCost = '0.00';

        foreach ($summaryRows as $row) {
            $totalIn = Money::add($totalIn, (string) $row->quantity_in, Money::QUANTITY_SCALE);
            $totalOut = Money::add($totalOut, (string) $row->quantity_out, Money::QUANTITY_SCALE);
            $totalCost = Money::add($totalCost, (string) $row->total_cost, Money::MONEY_SCALE);
        }

        $entries = $baseQuery
            ->with([
                'product:id,sku,name,barcode,base_unit_id',
                'product.baseUnit:id,name,abbreviation',
                'branch:id,code,name',
                'user:id,name',
            ])
            ->paginate($clampedPerPage)
            ->withQueryString();

        return [
            'entries' => $entries,
            'summary' => [
                'total_movements' => $summaryRows->count(),
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'total_cost' => $totalCost,
            ],
            'movement_types' => $this->movementTypeOptions(),
        ];
    }

    /**
     * Retrieve kardex rows for commercial reports and PDF/Excel exports.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Kardex>
     */
    public function getForReport(int $businessId, ?int $branchId, array $filters = [], int $limit = 1000): Collection
    {
        return $this->buildFilteredQuery($businessId, $branchId, $filters)
            ->with([
                'product:id,sku,name,barcode,base_unit_id',
                'product.baseUnit:id,name,abbreviation',
                'branch:id,code,name',
                'user:id,name',
            ])
            ->limit(max(1, min(5000, $limit)))
            ->get();
    }

    /**
     * Compact product catalog list for searchable Kardex/Report product selectors.
     *
     * @return list<array{id: int, sku: string, name: string, barcode: string|null}>
     */
    public function productOptions(int $businessId): array
    {
        return Product::query()
            ->where('business_id', $businessId)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'barcode'])
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'barcode' => $product->barcode,
            ])
            ->values()
            ->all();
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse(trim($value));
        } catch (Throwable) {
            return null;
        }
    }
}
