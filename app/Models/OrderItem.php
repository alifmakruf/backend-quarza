<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_code',
        'sku',
        'name',
        'unit_price',
        'qty',
        'line_total',
        'color',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'qty' => 'integer',
            'line_total' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function toFrontendArray(): array
    {
        return [
            'productId' => $this->product_code ?? $this->sku,
            'sku' => $this->sku,
            'name' => $this->name,
            'qty' => (int) $this->qty,
            'price' => (int) $this->unit_price,
            'line_total' => (int) $this->line_total,
            'color' => $this->color ?? 'sand',
        ];
    }
}
