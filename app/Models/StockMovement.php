<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class StockMovement extends Model
{
    use HasFactory;

    public const string TYPE_PURCHASE_RECEIVED = 'purchase_received';

    public const string TYPE_SALE_CONFIRMED = 'sale_confirmed';

    public const string TYPE_SALE_RETURN = 'sale_return';

    public const string TYPE_SALE_VOID = 'sale_void';

    public const string TYPE_SUPPLIER_RETURN = 'supplier_return';

    public const string TYPE_ADJUSTMENT_IN = 'adjustment_in';

    public const string TYPE_ADJUSTMENT_OUT = 'adjustment_out';

    public const string TYPE_INITIAL_STOCK = 'initial_stock';

    public $timestamps = false;

    protected $fillable = [
        'business_id',
        'branch_id',
        'product_id',
        'movement_type',
        'document_type',
        'document_id',
        'document_number',
        'quantity_in',
        'quantity_out',
        'balance_before',
        'balance_after',
        'unit_cost',
        'user_id',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity_in' => 'decimal:4',
            'quantity_out' => 'decimal:4',
            'balance_before' => 'decimal:4',
            'balance_after' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Los registros de kardex son inmutables.');
        });

        static::deleting(function (): void {
            throw new LogicException('Los registros de kardex son inmutables.');
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kardexEntry(): HasOne
    {
        return $this->hasOne(Kardex::class);
    }
}
