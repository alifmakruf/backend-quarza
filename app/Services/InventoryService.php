<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InventoryService
{
    public function driver(): string
    {
        return (string) config('inventory.driver', 'local');
    }

    /**
     * Ambil daftar produk & stok dari driver aktif ('local' atau 'external').
     * Ketika API stok eksternal sudah tersedia, set INVENTORY_DRIVER=external di .env.
     *
     * @param  array{search?: string, category?: string, status?: string}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function listProducts(array $filters = []): array
    {
        $products = $this->driver() === 'external'
            ? $this->fetchExternalProducts()
            : $this->fetchLocalProducts();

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
     * Cari 1 produk berdasarkan code/ID atau SKU (untuk pencarian ID & barcode scanner).
     */
    public function findProduct(string $identifier): ?array
    {
        $needle = mb_strtolower(trim($identifier));
        if ($needle === '') {
            return null;
        }

        if ($this->driver() === 'external' && $this->hasExternalConfig()) {
            try {
                $endpoint = str_replace(
                    '{identifier}',
                    urlencode($identifier),
                    (string) config('inventory.external.endpoints.detail', '/products/{identifier}')
                );
                $response = $this->externalRequest()->get($this->externalUrl($endpoint));
                if ($response->successful()) {
                    $payload = $response->json('data') ?? $response->json();
                    if (is_array($payload) && ! empty($payload)) {
                        return $this->mapExternalProduct($payload);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('External inventory detail lookup failed, falling back.', ['error' => $e->getMessage()]);
            }
        }

        foreach ($this->fetchLocalProducts() as $product) {
            if (
                mb_strtolower((string) $product['code']) === $needle ||
                mb_strtolower((string) $product['sku']) === $needle ||
                mb_strtolower((string) $product['id']) === $needle
            ) {
                return $product;
            }
        }

        return null;
    }

    /**
     * Sesuaikan stok barang secara manual (atau teruskan ke API eksternal jika aktif).
     */
    public function adjustStock(string $identifier, int $delta): ?array
    {
        if ($this->driver() === 'external' && $this->hasExternalConfig()) {
            try {
                $endpoint = str_replace(
                    '{identifier}',
                    urlencode($identifier),
                    (string) config('inventory.external.endpoints.adjust_stock', '/products/{identifier}/stock')
                );
                $response = $this->externalRequest()->patch($this->externalUrl($endpoint), ['delta' => $delta]);
                if ($response->successful()) {
                    Cache::forget('inventory.external.products');
                    $payload = $response->json('data') ?? $response->json();
                    if (is_array($payload)) {
                        return $this->mapExternalProduct($payload);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('External inventory stock adjustment failed.', ['error' => $e->getMessage()]);
                if (! config('inventory.external.fallback_to_local', true)) {
                    return null;
                }
            }
        }

        $product = Product::query()
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($identifier)])
            ->orWhereRaw('LOWER(sku) = ?', [mb_strtolower($identifier)])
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

        if ($this->driver() === 'external' && $this->hasExternalConfig()) {
            try {
                $endpoint = (string) config('inventory.external.endpoints.deduct_stock', '/stocks/deduct');
                $this->externalRequest()->post($this->externalUrl($endpoint), ['items' => $items]);
                Cache::forget('inventory.external.products');

                return;
            } catch (\Throwable $e) {
                Log::warning('External inventory deduction failed.', ['error' => $e->getMessage()]);
                if (! config('inventory.external.fallback_to_local', true)) {
                    return;
                }
            }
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

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchLocalProducts(): array
    {
        return Product::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product) => $product->toUnifiedArray())
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchExternalProducts(): array
    {
        if (! $this->hasExternalConfig()) {
            return $this->fetchLocalProducts();
        }

        $ttl = max(0, (int) config('inventory.external.cache_ttl_seconds', 30));

        $fetch = function (): ?array {
            try {
                $endpoint = (string) config('inventory.external.endpoints.list', '/products');
                $response = $this->externalRequest()->get($this->externalUrl($endpoint));

                if (! $response->successful()) {
                    return null;
                }

                $rows = $response->json('data') ?? $response->json();
                if (! is_array($rows)) {
                    return null;
                }

                return array_values(array_map(fn (array $row) => $this->mapExternalProduct($row), $rows));
            } catch (\Throwable $e) {
                Log::warning('External inventory fetch failed.', ['error' => $e->getMessage()]);

                return null;
            }
        };

        $result = $ttl > 0
            ? Cache::remember('inventory.external.products', $ttl, $fetch)
            : $fetch();

        if ($result === null) {
            return config('inventory.external.fallback_to_local', true)
                ? $this->fetchLocalProducts()
                : [];
        }

        return $result;
    }

    private function hasExternalConfig(): bool
    {
        return trim((string) config('inventory.external.base_url', '')) !== '';
    }

    private function externalUrl(string $endpoint): string
    {
        $base = rtrim((string) config('inventory.external.base_url', ''), '/');
        $path = '/'.ltrim($endpoint, '/');

        return $base.$path;
    }

    private function externalRequest()
    {
        $timeout = max(1, (int) config('inventory.external.timeout_seconds', 5));
        $token = (string) config('inventory.external.api_token', '');

        $request = Http::timeout($timeout)->acceptJson();

        if ($token !== '') {
            $request = $request->withToken($token);
        }

        return $request;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function mapExternalProduct(array $row): array
    {
        $map = config('inventory.external.field_map', []);

        $code = (string) ($row[$map['code'] ?? 'code'] ?? $row[$map['id'] ?? 'id'] ?? $row[$map['sku'] ?? 'sku'] ?? '');
        $sku = (string) ($row[$map['sku'] ?? 'sku'] ?? $code);

        return [
            'id' => $code !== '' ? $code : $sku,
            'code' => $code !== '' ? $code : $sku,
            'sku' => $sku,
            'name' => (string) ($row[$map['name'] ?? 'name'] ?? 'Produk'),
            'category' => (string) ($row[$map['category'] ?? 'category'] ?? 'Lainnya'),
            'size' => (string) ($row[$map['size'] ?? 'size'] ?? '-'),
            'price' => (int) ($row[$map['price'] ?? 'price'] ?? 0),
            'stock' => (int) ($row[$map['stock'] ?? 'stock'] ?? 0),
            'color' => (string) ($row[$map['color'] ?? 'color'] ?? 'sand'),
            'tag' => $row[$map['tag'] ?? 'tag'] ?? null,
            'image' => (string) ($row[$map['image'] ?? 'image'] ?? ''),
        ];
    }
}
