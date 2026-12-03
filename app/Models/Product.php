<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'code',
        'sku',
        'name',
        'category',
        'size',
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
            'name' => $this->name,
            'category' => $this->category,
            'size' => $this->size ?? '-',
            'price' => (int) $this->price,
            'stock' => (int) $this->stock,
            'color' => $this->color ?? 'sand',
            'tag' => $this->tag,
            'image' => $this->image ?? '',
        ];
    }
}
