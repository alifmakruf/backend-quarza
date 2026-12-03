<?php

namespace App\Services;

use App\Models\Product;

class InventoryService
{
    public function driver(): string
    {
        return 'local';
    }

    /**
     * Ambil daftar produk & stok dari database POS QUARZA.
     *
     * @param  array{search?: string, category?: string, status?: string}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function listProducts(array $filters = []): array
    {
        $products = Product::query()
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get()
            ->map(fn (Product $product) => $product->toUnifiedArray())
            ->all();

        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $category = trim((string) ($filters['category'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $lowThreshold = (int) config('pos.low_stock_threshold', 5);

        return array_values(array_filter($products, function (array $item) use ($search, $category, $status, $lowThreshold): bool {
            if ($category !== '' && $category !== 'Semua' && strcasecmp((string) ($item['category'] ?? ''), $category) !== 0) {
                return false;
            }

            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $item['name'] ?? '',
                    $item['sku'] ?? '',
                    $item['code'] ?? '',
                    $item['id'] ?? '',
                    $item['brand'] ?? '',
                    $item['group_id'] ?? '',
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            $stock = (int) ($item['stock'] ?? 0);
            if ($status === 'Habis' && $stock !== 0) {
                return false;
            }
            if ($status === 'Menipis' && ($stock <= 0 || $stock > $lowThreshold)) {
                return false;
            }
            if ($status === 'Tersedia' && $stock <= $lowThreshold) {
                return false;
            }

            return true;
        }));
    }

    /**
     * Cari 1 produk berdasarkan code/ID barang (juga barcode) atau SKU.
     */
    public function findProduct(string $identifier): ?array
    {
        $needle = mb_strtolower(trim($identifier));
        if ($needle === '') {
            return null;
        }

        $product = Product::query()
            ->where('is_active', true)
            ->where(function ($query) use ($needle): void {
                $query->whereRaw('LOWER(code) = ?', [$needle])
                    ->orWhereRaw('LOWER(sku) = ?', [$needle]);
            })
            ->first();

        return $product?->toUnifiedArray();
    }

    public function adjustStock(string $identifier, int $delta): ?array
    {
        $needle = mb_strtolower(trim($identifier));

        $product = Product::query()
            ->whereRaw('LOWER(code) = ?', [$needle])
            ->orWhereRaw('LOWER(sku) = ?', [$needle])
            ->first();

        if (! $product) {
            return null;
        }

        $product->stock = max(0, (int) $product->stock + $delta);
        $product->save();

        return $product->toUnifiedArray();
    }

    /**
     * Kurangi stok saat transaksi dibayar lunas di kasir.
     *
     * @param  array<int, array{sku: string, product_code?: string|null, qty: int}>  $items
     */
    public function deductItems(array $items): void
    {
        if (! config('pos.deduct_stock_on_paid', true) || empty($items)) {
            return;
        }

        foreach ($items as $item) {
            $sku = (string) ($item['sku'] ?? '');
            $code = (string) ($item['product_code'] ?? '');
            $qty = max(0, (int) ($item['qty'] ?? 0));
            if ($qty === 0 || ($sku === '' && $code === '')) {
                continue;
            }

            $product = Product::query()
                ->where(function ($query) use ($sku, $code): void {
                    if ($sku !== '') {
                        $query->orWhereRaw('LOWER(sku) = ?', [mb_strtolower($sku)]);
                    }
                    if ($code !== '') {
                        $query->orWhereRaw('LOWER(code) = ?', [mb_strtolower($code)]);
                    }
                })
                ->first();

            if ($product) {
                $product->stock = max(0, (int) $product->stock - $qty);
                $product->save();
            }
        }
    }
}
