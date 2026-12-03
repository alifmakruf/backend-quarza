<?php

namespace App\Services;

class OrderCalculationService
{
    /**
     * Hitung subtotal, PPN, total unit, dan total tagihan final.
     * Menyamai rumus frontend Kasir: PPN = round((subtotal + shipping - discount) * PPN_RATE)
     *
     * @param  array<int, array{qty: int, unit_price?: int, price?: int}>  $items
     * @return array{subtotal: int, units: int, ppn: int, total: int}
     */
    public function calculate(array $items, int $shipping = 0, int $discount = 0): array
    {
        $subtotal = 0;
        $units = 0;

        foreach ($items as $item) {
            $qty = max(1, (int) ($item['qty'] ?? 1));
            $price = max(0, (int) ($item['unit_price'] ?? $item['price'] ?? 0));
            $subtotal += $qty * $price;
            $units += $qty;
        }

        $base = max(0, $subtotal + max(0, $shipping) - max(0, $discount));
        $ppnRate = (float) config('pos.ppn_rate', 0.11);
        $ppn = (int) round($base * $ppnRate);

        return [
            'subtotal' => $subtotal,
            'units' => $units,
            'ppn' => $ppn,
            'total' => $base + $ppn,
        ];
    }
}
