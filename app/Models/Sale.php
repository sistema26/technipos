<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Sale extends Model
{
    use HasFactory;

    public const string STATUS_CONFIRMED = 'confirmed';

    public const string STATUS_VOIDED = 'voided';

    public const string STATUS_RETURNED = 'returned';

    public const string PAYMENT_PAID = 'paid';

    public const string PAYMENT_PENDING = 'pending';

    public const string PAYMENT_REFUNDED = 'refunded';

    protected $fillable = [
        'business_id',
        'branch_id',
        'user_id',
        'cash_session_id',
        'sale_number',
        'sale_date',
        'customer_name',
        'subtotal',
        'discount',
        'tax',
        'total',
        'currency_code',
        'payment_status',
        'status',
        'idempotency_key',
        'voided_by',
        'voided_at',
        'void_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'sale_date' => 'datetime',
            'voided_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $sale): void {
            if ($sale->status === self::STATUS_CONFIRMED) {
                throw new LogicException('Las ventas confirmadas no pueden eliminarse físicamente.');
            }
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }
}
