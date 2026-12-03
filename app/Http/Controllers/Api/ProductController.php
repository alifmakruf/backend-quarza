<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): JsonResponse
    {
        $products = $this->inventory->listProducts([
            'search' => $request->query('search', ''),
            'category' => $request->query('category', ''),
            'status' => $request->query('status', ''),
        ]);

        $categories = array_values(array_unique(array_filter(array_map(
            static fn (array $p) => $p['category'] ?? null,
            $this->inventory->listProducts()
        ))));

        return response()->json([
            'data' => $products,
            'meta' => [
                'driver' => $this->inventory->driver(),
                'total' => count($products),
                'low_stock_threshold' => (int) config('pos.low_stock_threshold', 5),
                'categories' => $categories,
            ],
        ]);
    }

    public function show(string $identifier): JsonResponse
    {
        $product = $this->inventory->findProduct($identifier);

        if (! $product) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        return response()->json(['data' => $product]);
    }

    /**
     * Tambah barang baru ke katalog & stok lokal.
     * ID Barang (`code`) otomatis menjadi barcode dan SKU default bila `sku` tidak diisi.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:80'],
            'sku' => ['nullable', 'string', 'max:80'],
            'group_id' => ['nullable', 'string', 'max:80'],
            'category' => ['required', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:120'],
            'size' => ['nullable', 'string', 'max:120'],
            'cost_price' => ['nullable', 'integer', 'min:0'],
            'price' => ['required', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'color' => ['nullable', 'string', 'max:40'],
            'tag' => ['nullable', 'string', 'max:60'],
        ]);

        $code = trim($validated['code']);
        $sku = trim((string) ($validated['sku'] ?? '')) ?: $code;

        $exists = Product::query()
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])
            ->orWhereRaw('LOWER(sku) = ?', [mb_strtolower($sku)])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => "ID Barang / SKU \"{$code}\" sudah terdaftar.",
            ], 422);
        }

        $product = Product::query()->create([
            'code' => $code,
            'sku' => $sku,
            'group_id' => trim((string) ($validated['group_id'] ?? '')) ?: null,
            'name' => trim($validated['name']),
            'category' => trim($validated['category']),
            'brand' => trim((string) ($validated['brand'] ?? '')) ?: null,
            'size' => trim((string) ($validated['size'] ?? '')) ?: '-',
            'cost_price' => (int) ($validated['cost_price'] ?? 0),
            'price' => (int) $validated['price'],
            'stock' => (int) $validated['stock'],
            'color' => $validated['color'] ?? 'sand',
            'tag' => $validated['tag'] ?? null,
            'image' => '',
            'is_active' => true,
        ]);

        return response()->json([
            'message' => 'Barang baru berhasil ditambahkan.',
            'data' => $product->toUnifiedArray(),
        ], 201);
    }

    /**
     * Kelola barang: ubah stok, harga jual, harga pokok, atau detail barang.
     */
    public function update(Request $request, string $identifier): JsonResponse
    {
        $needle = mb_strtolower(trim($identifier));
        $product = Product::query()
            ->whereRaw('LOWER(code) = ?', [$needle])
            ->orWhereRaw('LOWER(sku) = ?', [$needle])
            ->first();

        if (! $product) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'group_id' => ['nullable', 'string', 'max:80'],
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:120'],
            'size' => ['nullable', 'string', 'max:120'],
            'cost_price' => ['sometimes', 'integer', 'min:0'],
            'price' => ['sometimes', 'integer', 'min:0'],
            'stock' => ['sometimes', 'integer', 'min:0'],
        ]);

        $product->fill($validated);
        $product->save();

        return response()->json([
            'message' => 'Data barang berhasil diperbarui.',
            'data' => $product->toUnifiedArray(),
        ]);
    }

    public function adjustStock(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'delta' => ['required', 'integer', 'between:-10000,10000'],
        ]);

        $product = $this->inventory->adjustStock($identifier, (int) $validated['delta']);

        if (! $product) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        return response()->json(['data' => $product]);
    }
}
