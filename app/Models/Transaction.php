<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    protected $fillable = [
        'trx_number',
        'order_id',
        'cashier_user_id',
        'cashier_name',
        'cashier_code',
        'status',
        'payment_method',
        'amount_received',
        'change_amount',
        'subtotal',
        'shipping_fee',
        'discount',
        'ppn',
        'total',
        'units_count',
        'cancel_reason',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_received' => 'integer',
            'change_amount' => 'integer',
            'subtotal' => 'integer',
            'shipping_fee' => 'integer',
            'discount' => 'integer',
            'ppn' => 'integer',
            'total' => 'integer',
            'units_count' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_user_id');
    }

    public function toFrontendArray(): array
    {
        $timestamp = $this->paid_at ?? $this->created_at ?? now();

        return [
            'trx' => $this->trx_number,
            'status' => $this->status,
            'reason' => $this->cancel_reason,
            'time' => $timestamp->toIso8601String(),
            'method' => $this->payment_method,
            'received' => (int) $this->amount_received,
            'change' => (int) $this->change_amount,
            'subtotal' => (int) $this->subtotal,
            'units' => (int) $this->units_count,
            'ppn' => (int) $this->ppn,
            'total' => (int) $this->total,
            'cashier' => [
                'name' => $this->cashier_name,
                'code' => $this->cashier_code ?? 'Kasir',
            ],
            'order' => $this->order ? $this->order->toFrontendArray() : null,
        ];
    }
}
