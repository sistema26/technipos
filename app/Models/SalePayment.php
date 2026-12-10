<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalePayment extends Model
{
    use HasFactory;

    public const string METHOD_CASH = 'cash';

    public const string METHOD_TRANSFER = 'transfer';

    public const string METHOD_CARD = 'card';

    public const string METHOD_OTHER = 'other';

    protected $fillable = [
        'sale_id',
        'method',
        'amount',
        'amount_received',
        'change_amount',
        'reference',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
