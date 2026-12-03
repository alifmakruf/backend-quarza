<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'code',
        'sku',
        'group_id',
        'name',
        'category',
        'brand',
        'size',
        'cost_price',
        'price',
        'stock',
        'color',
        'tag',
        'image',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'integer',
            'price' => 'integer',
            'stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function toUnifiedArray(): array
    {
        return [
            'id' => $this->code,
            'code' => $this->code,
            'sku' => $this->sku,
            'barcode' => $this->code,
            'group_id' => $this->group_id ?? '',
            'name' => $this->name,
            'category' => $this->category,
            'brand' => $this->brand ?? '',
            'size' => $this->size ?? '-',
            'cost_price' => (int) $this->cost_price,
            'price' => (int) $this->price,
            'stock' => (int) $this->stock,
            'color' => $this->color ?? 'sand',
            'tag' => $this->tag,
            'image' => $this->image ?? '',
        ];
    }
}
