<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashMovement extends Model
{
    use HasFactory;

    public const string TYPE_IN = 'in';

    public const string TYPE_OUT = 'out';

    public const string TYPE_SALE = 'sale';

    public const string TYPE_REFUND = 'refund';

    public $timestamps = false;

    protected $fillable = [
        'cash_session_id',
        'business_id',
        'branch_id',
        'user_id',
        'type',
        'amount',
        'reference_type',
        'reference_id',
        'reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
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
}
