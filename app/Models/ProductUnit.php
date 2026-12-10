<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'unit_id',
        'conversion_factor',
        'barcode',
        'sale_price',
        'is_sellable',
        'is_purchasable',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:4',
            'sale_price' => 'decimal:2',
            'is_sellable' => 'boolean',
            'is_purchasable' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
