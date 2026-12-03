<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'spk_number',
        'customer_id',
        'customer_name',
        'customer_phone',
        'sales_user_id',
        'sales_name',
        'counter',
        'requested_method',
        'delivery_method',
        'delivery_address',
        'shipping_fee',
        'discount',
        'subtotal',
        'ppn',
        'total',
        'units_count',
        'status',
        'source',
        'merged_from',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'shipping_fee' => 'integer',
            'discount' => 'integer',
            'subtotal' => 'integer',
            'ppn' => 'integer',
            'total' => 'integer',
            'units_count' => 'integer',
            'merged_from' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(Transaction::class)->latestOfMany();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'paid' => 'Lunas',
            'cancelled' => 'Dibatalkan',
            default => 'Menunggu Pembayaran',
        };
    }

    public function toFrontendArray(): array
    {
        $created = $this->created_at ?? now();

        return [
            'id' => $this->order_number,
            'db_id' => $this->id,
            'spk' => $this->spk_number ?? $this->order_number,
            'ago' => $created->copy()->locale('id')->diffForHumans(),
            'date' => $created->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i'),
            'created_at' => $created->toIso8601String(),
            'customer' => $this->customer_name ?? '',
            'phone' => $this->customer_phone ?? '',
            'sales' => $this->sales_name ?: '-',
            'counter' => $this->counter ?? ($this->source === 'cashier' ? 'Dibuat di kasir' : 'Showroom Sales'),
            'requested' => $this->requested_method ?? 'Tunai (Cash)',
            'delivery' => $this->delivery_method ?? 'Ambil Mandiri di Toko',
            'address' => $this->delivery_address ?: '-',
            'shipping' => (int) $this->shipping_fee,
            'discount' => (int) $this->discount,
            'subtotal' => (int) $this->subtotal,
            'ppn' => (int) $this->ppn,
            'total' => (int) $this->total,
            'units' => (int) $this->units_count,
            'status_code' => $this->status,
            'status' => $this->statusLabel(),
            'source' => $this->source,
            'mergedFrom' => $this->merged_from ?? [],
            'items' => $this->items->map(fn (OrderItem $item) => $item->toFrontendArray())->values()->all(),
        ];
    }
}
