<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
