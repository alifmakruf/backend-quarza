<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Transaction;
use App\Services\InventoryService;
use App\Services\OrderCalculationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly OrderCalculationService $calculator,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'all');
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $sort = (string) $request->query('sort', 'newest');

        $query = Order::query()->with('items');

        if ($status !== '' && $status !== 'all') {
            $mapped = match (mb_strtolower($status)) {
                'menunggu pembayaran', 'pending' => 'pending',
                'lunas', 'paid' => 'paid',
                'dibatalkan', 'cancelled' => 'cancelled',
                default => $status,
            };
            $query->where('status', $mapped);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(order_number) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(customer_name, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(customer_phone, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(sales_name, '')) LIKE ?", [$like]);
            });
        }

        match ($sort) {
            'oldest' => $query->orderBy('created_at', 'asc')->orderBy('id', 'asc'),
            'amount' => $query->orderBy('total', 'desc')->orderBy('id', 'desc'),
            default => $query->orderBy('created_at', 'desc')->orderBy('id', 'desc'),
        };

        $orders = $query->get()->map(fn (Order $order) => $order->toFrontendArray())->values();

        return response()->json([
            'data' => $orders,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'sales' => ['nullable', 'string', 'max:255'],
            'counter' => ['nullable', 'string', 'max:255'],
            'requested' => ['nullable', 'string', 'max:100'],
            'delivery' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'shipping' => ['nullable', 'integer', 'min:0'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'source' => ['nullable', 'in:sales,cashier'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['nullable', 'string'],
            'items.*.sku' => ['nullable', 'string'],
            'items.*.name' => ['nullable', 'string'],
            'items.*.price' => ['nullable', 'integer', 'min:0'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.color' => ['nullable', 'string', 'max:40'],
        ]);

        $user = $request->user();
        $source = $validated['source'] ?? ($user?->role === 'cashier' || $user?->role === 'supervisor' ? 'cashier' : 'sales');

        if ($source === 'sales' && trim((string) ($validated['customer'] ?? '')) === '') {
            return response()->json(['message' => 'Nama customer wajib diisi untuk pesanan sales.'], 422);
        }

        $resolvedItems = $this->resolveItems($validated['items']);
        if (empty($resolvedItems)) {
            return response()->json(['message' => 'Minimal satu barang valid harus dipilih.'], 422);
        }

        $shipping = (int) ($validated['shipping'] ?? 0);
        $discount = (int) ($validated['discount'] ?? 0);
        $calc = $this->calculator->calculate($resolvedItems, $shipping, $discount);

        $order = DB::transaction(function () use ($validated, $user, $source, $resolvedItems, $shipping, $discount, $calc): Order {
            $customerName = trim((string) ($validated['customer'] ?? ''));
            $customerPhone = trim((string) ($validated['phone'] ?? ''));
            $customer = $this->syncCustomer($customerName, $customerPhone, $validated['address'] ?? null);

            $orderNumber = $this->generateOrderNumber();
            $spkNumber = str_replace(
                (string) config('pos.order_prefix', 'SLS'),
                (string) config('pos.spk_prefix', 'OGN'),
                $orderNumber
            );

            $salesName = trim((string) ($validated['sales'] ?? ''));
            if ($salesName === '') {
                $salesName = $source === 'cashier' ? '-' : ($user?->name ?? 'Sales');
            }

            $delivery = trim((string) ($validated['delivery'] ?? 'Ambil Mandiri di Toko'));
            if ($delivery === 'Kirim Ekspedisi Toko') {
                $delivery = 'Cargo';
            }

            $order = Order::query()->create([
                'order_number' => $orderNumber,
                'spk_number' => $spkNumber,
                'customer_id' => $customer?->id,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'sales_user_id' => $source === 'sales' ? $user?->id : null,
                'sales_name' => $salesName,
                'counter' => $validated['counter'] ?? ($source === 'cashier' ? 'Dibuat di kasir' : ($user?->outlet_name ?? 'Showroom Sales')),
                'requested_method' => $validated['requested'] ?? 'Tunai (Cash)',
                'delivery_method' => $delivery,
                'delivery_address' => ($delivery === 'Ambil Mandiri di Toko') ? '-' : (trim((string) ($validated['address'] ?? '')) ?: '-'),
                'shipping_fee' => $delivery === 'Ambil Mandiri di Toko' ? 0 : $shipping,
                'discount' => $discount,
                'subtotal' => $calc['subtotal'],
                'ppn' => $calc['ppn'],
                'total' => $calc['total'],
                'units_count' => $calc['units'],
                'status' => 'pending',
                'source' => $source,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($resolvedItems as $item) {
                $order->items()->create($item);
            }

            return $order->load('items');
        });

        return response()->json([
            'message' => 'Pesanan berhasil dibuat dan masuk antrean kasir.',
            'data' => $order->toFrontendArray(),
        ], 201);
    }

    public function show(string $identifier): JsonResponse
    {
        $order = $this->findOrder($identifier);

        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }

        return response()->json([
            'data' => $order->load('items')->toFrontendArray(),
        ]);
    }

    public function update(Request $request, string $identifier): JsonResponse
    {
        $order = $this->findOrder($identifier);
        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }
        if ($order->status !== 'pending') {
            return response()->json(['message' => 'Hanya pesanan yang menunggu pembayaran yang dapat diubah.'], 422);
        }

        $validated = $request->validate([
            'customer' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'sales' => ['nullable', 'string', 'max:255'],
            'delivery' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'shipping' => ['nullable', 'integer', 'min:0'],
            'discount' => ['nullable', 'integer', 'min:0'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.productId' => ['nullable', 'string'],
            'items.*.sku' => ['nullable', 'string'],
            'items.*.name' => ['nullable', 'string'],
            'items.*.price' => ['nullable', 'integer', 'min:0'],
            'items.*.qty' => ['required_with:items', 'integer', 'min:1', 'max:10000'],
            'items.*.color' => ['nullable', 'string', 'max:40'],
        ]);

        $updated = DB::transaction(function () use ($order, $validated): Order {
            $delivery = $validated['delivery'] ?? $order->delivery_method;
            if ($delivery === 'Kirim Ekspedisi Toko') {
                $delivery = 'Cargo';
            }

            $shipping = array_key_exists('shipping', $validated)
                ? (int) $validated['shipping']
                : (int) $order->shipping_fee;
            if ($delivery === 'Ambil Mandiri di Toko') {
                $shipping = 0;
            }

            $discount = array_key_exists('discount', $validated)
                ? (int) $validated['discount']
                : (int) $order->discount;

            $customerName = array_key_exists('customer', $validated)
                ? trim((string) $validated['customer'])
                : (string) $order->customer_name;
            $customerPhone = array_key_exists('phone', $validated)
                ? trim((string) $validated['phone'])
                : (string) $order->customer_phone;
            $address = array_key_exists('address', $validated)
                ? trim((string) $validated['address'])
                : (string) $order->delivery_address;

            if ($delivery === 'Ambil Mandiri di Toko') {
                $address = '-';
            }

            $resolvedItems = null;
            if (! empty($validated['items'])) {
                $resolvedItems = $this->resolveItems($validated['items']);
            }

            $itemsForCalc = $resolvedItems ?? $order->items()->get()->map(fn (OrderItem $it) => [
                'qty' => $it->qty,
                'unit_price' => $it->unit_price,
            ])->all();

            $calc = $this->calculator->calculate($itemsForCalc, $shipping, $discount);
            $customer = $this->syncCustomer($customerName, $customerPhone, $address);

            $order->fill([
                'customer_id' => $customer?->id ?? $order->customer_id,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'sales_name' => array_key_exists('sales', $validated) ? ((string) $validated['sales'] ?: '-') : $order->sales_name,
                'delivery_method' => $delivery,
                'delivery_address' => $address ?: '-',
                'shipping_fee' => $shipping,
                'discount' => $discount,
                'subtotal' => $calc['subtotal'],
                'ppn' => $calc['ppn'],
                'total' => $calc['total'],
                'units_count' => $calc['units'],
            ]);
            $order->save();

            if ($resolvedItems !== null) {
                $order->items()->delete();
                foreach ($resolvedItems as $item) {
                    $order->items()->create($item);
                }
            }

            return $order->load('items');
        });

        return response()->json([
            'data' => $updated->toFrontendArray(),
        ]);
    }

    public function merge(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'source_order_id' => ['required', 'string'],
        ]);

        $base = $this->findOrder($identifier);
        $source = $this->findOrder($validated['source_order_id']);

        if (! $base || ! $source) {
            return response()->json(['message' => 'Pesanan yang akan digabung tidak ditemukan.'], 404);
        }
        if ($base->id === $source->id) {
            return response()->json(['message' => 'Tidak dapat menggabungkan pesanan yang sama.'], 422);
        }
        if ($base->status !== 'pending' || $source->status !== 'pending') {
            return response()->json(['message' => 'Hanya pesanan berstatus menunggu pembayaran yang dapat digabung.'], 422);
        }

        $merged = DB::transaction(function () use ($base, $source): Order {
            $base->load('items');
            $source->load('items');

            $itemsBySku = [];
            foreach ($base->items as $item) {
                $itemsBySku[$item->sku] = [
                    'product_code' => $item->product_code,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'unit_price' => (int) $item->unit_price,
                    'qty' => (int) $item->qty,
                    'line_total' => (int) $item->line_total,
                    'color' => $item->color,
                ];
            }

            foreach ($source->items as $item) {
                if (isset($itemsBySku[$item->sku])) {
                    $itemsBySku[$item->sku]['qty'] += (int) $item->qty;
                    $itemsBySku[$item->sku]['line_total'] = $itemsBySku[$item->sku]['qty'] * $itemsBySku[$item->sku]['unit_price'];
                } else {
                    $itemsBySku[$item->sku] = [
                        'product_code' => $item->product_code,
                        'sku' => $item->sku,
                        'name' => $item->name,
                        'unit_price' => (int) $item->unit_price,
                        'qty' => (int) $item->qty,
                        'line_total' => (int) $item->line_total,
                        'color' => $item->color,
                    ];
                }
            }

            $baseShipped = $base->delivery_method !== 'Ambil Mandiri di Toko' && $base->delivery_address && $base->delivery_address !== '-';
            $sourceShipped = $source->delivery_method !== 'Ambil Mandiri di Toko' && $source->delivery_address && $source->delivery_address !== '-';
            $shipSource = $baseShipped ? $base : ($sourceShipped ? $source : $base);

            $shipping = max((int) $base->shipping_fee, (int) $source->shipping_fee);
            $discount = (int) $base->discount + (int) $source->discount;

            $salesNames = array_values(array_unique(array_filter(array_merge(
                array_map('trim', explode(',', (string) $base->sales_name)),
                array_map('trim', explode(',', (string) $source->sales_name))
            ), static fn (string $s): bool => $s !== '' && $s !== '-')));

            $mergedFrom = array_values(array_unique(array_merge(
                $base->merged_from ?? [],
                [$source->order_number],
                $source->merged_from ?? []
            )));

            $itemsList = array_values($itemsBySku);
            $calc = $this->calculator->calculate($itemsList, $shipping, $discount);

            $base->fill([
                'delivery_method' => $shipSource->delivery_method,
                'delivery_address' => $shipSource->delivery_address ?: '-',
                'shipping_fee' => $shipping,
                'discount' => $discount,
                'subtotal' => $calc['subtotal'],
                'ppn' => $calc['ppn'],
                'total' => $calc['total'],
                'units_count' => $calc['units'],
                'sales_name' => $salesNames ? implode(', ', $salesNames) : '-',
                'merged_from' => $mergedFrom,
            ]);
            $base->save();

            $base->items()->delete();
            foreach ($itemsList as $item) {
                $base->items()->create($item);
            }

            $source->delete();

            return $base->load('items');
        });

        return response()->json([
            'message' => 'Pesanan berhasil digabung.',
            'data' => $merged->toFrontendArray(),
        ]);
    }

    public function pay(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'method' => ['required', 'in:cash,qris,card,va'],
            'received' => ['nullable', 'integer', 'min:0'],
        ]);

        $order = $this->findOrder($identifier);
        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }
        if ($order->status !== 'pending') {
            return response()->json(['message' => 'Pesanan ini sudah diproses sebelumnya.'], 422);
        }

        $order->load('items');

        if (trim((string) $order->customer_name) === '' || trim((string) $order->customer_phone) === '') {
            return response()->json(['message' => 'Nama pelanggan dan nomor telepon wajib diisi sebelum pembayaran.'], 422);
        }

        if ($order->delivery_method !== 'Ambil Mandiri di Toko' && (trim((string) $order->delivery_address) === '' || $order->delivery_address === '-')) {
            return response()->json(['message' => 'Alamat pengiriman wajib diisi untuk Kurir Instan / Cargo.'], 422);
        }

        $total = (int) $order->total;
        $received = $validated['method'] === 'cash'
            ? (int) ($validated['received'] ?? 0)
            : $total;

        if ($received < $total) {
            return response()->json([
                'message' => 'Nominal pembayaran kurang dari total tagihan.',
            ], 422);
        }

        $user = $request->user();

        $transaction = DB::transaction(function () use ($order, $validated, $received, $total, $user): Transaction {
            $order->status = 'paid';
            $order->save();

            $trxNumber = $this->generateTransactionNumber((string) config('pos.paid_trx_prefix', 'TRX'));

            $trx = Transaction::query()->create([
                'trx_number' => $trxNumber,
                'order_id' => $order->id,
                'cashier_user_id' => $user?->id,
                'cashier_name' => $user?->name ?? 'Kasir',
                'cashier_code' => $user?->code ?? 'Kasir',
                'status' => 'paid',
                'payment_method' => $validated['method'],
                'amount_received' => $received,
                'change_amount' => max(0, $received - $total),
                'subtotal' => $order->subtotal,
                'shipping_fee' => $order->shipping_fee,
                'discount' => $order->discount,
                'ppn' => $order->ppn,
                'total' => $total,
                'units_count' => $order->units_count,
                'paid_at' => now(),
            ]);

            $this->inventory->deductItems($order->items->map(fn (OrderItem $item) => [
                'sku' => $item->sku,
                'product_code' => $item->product_code,
                'qty' => $item->qty,
            ])->all());

            return $trx->load('order.items');
        });

        return response()->json([
            'message' => 'Pembayaran berhasil diproses.',
            'data' => $transaction->toFrontendArray(),
        ]);
    }

    public function cancel(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $order = $this->findOrder($identifier);
        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }
        if ($order->status !== 'pending') {
            return response()->json(['message' => 'Pesanan ini sudah tidak berada di antrean aktif.'], 422);
        }

        $user = $request->user();

        $transaction = DB::transaction(function () use ($order, $validated, $user): Transaction {
            $order->status = 'cancelled';
            $order->save();

            $trxNumber = $this->generateTransactionNumber((string) config('pos.cancel_trx_prefix', 'BTL'));

            $trx = Transaction::query()->create([
                'trx_number' => $trxNumber,
                'order_id' => $order->id,
                'cashier_user_id' => $user?->id,
                'cashier_name' => $user?->name ?? 'Kasir',
                'cashier_code' => $user?->code ?? 'Kasir',
                'status' => 'cancelled',
                'payment_method' => null,
                'amount_received' => 0,
                'change_amount' => 0,
                'subtotal' => $order->subtotal,
                'shipping_fee' => $order->shipping_fee,
                'discount' => $order->discount,
                'ppn' => $order->ppn,
                'total' => $order->total,
                'units_count' => $order->units_count,
                'cancel_reason' => trim($validated['reason']),
                'paid_at' => now(),
            ]);

            return $trx->load('order.items');
        });

        return response()->json([
            'message' => 'Pesanan berhasil dibatalkan.',
            'data' => $transaction->toFrontendArray(),
        ]);
    }

    private function findOrder(string $identifier): ?Order
    {
        return Order::query()
            ->where('order_number', $identifier)
            ->when(ctype_digit($identifier), fn ($q) => $q->orWhere('id', (int) $identifier))
            ->first();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array<string, mixed>>
     */
    private function resolveItems(array $rawItems): array
    {
        $resolved = [];

        foreach ($rawItems as $raw) {
            $identifier = (string) ($raw['sku'] ?? $raw['productId'] ?? '');
            $product = $identifier !== '' ? $this->inventory->findProduct($identifier) : null;

            $sku = (string) ($raw['sku'] ?? $product['sku'] ?? $raw['productId'] ?? '');
            $code = (string) ($product['code'] ?? $raw['productId'] ?? $sku);
            $name = trim((string) ($raw['name'] ?? $product['name'] ?? $sku));
            $price = (int) ($raw['price'] ?? $product['price'] ?? 0);
            $qty = max(1, (int) ($raw['qty'] ?? 1));
            $color = (string) ($raw['color'] ?? $product['color'] ?? 'sand');

            if ($sku === '' || $name === '') {
                continue;
            }

            if (isset($resolved[$sku])) {
                $resolved[$sku]['qty'] += $qty;
                $resolved[$sku]['line_total'] = $resolved[$sku]['qty'] * $resolved[$sku]['unit_price'];
                continue;
            }

            $resolved[$sku] = [
                'product_code' => $code,
                'sku' => $sku,
                'name' => $name,
                'unit_price' => $price,
                'qty' => $qty,
                'line_total' => $price * $qty,
                'color' => $color,
            ];
        }

        return array_values($resolved);
    }

    private function syncCustomer(string $name, string $phone, ?string $address): ?Customer
    {
        if ($name === '') {
            return null;
        }

        $normalized = Customer::normalizePhone($phone);
        $query = Customer::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);
        if ($normalized !== '') {
            $query->where('normalized_phone', $normalized);
        }

        $customer = $query->first();
        if (! $customer) {
            return Customer::query()->create([
                'name' => $name,
                'phone' => $phone ?: null,
                'normalized_phone' => $normalized ?: null,
                'address' => ($address && $address !== '-') ? $address : null,
            ]);
        }

        $dirty = false;
        if ($phone !== '' && $customer->phone !== $phone) {
            $customer->phone = $phone;
            $customer->normalized_phone = $normalized;
            $dirty = true;
        }
        if ($address && $address !== '-' && $customer->address !== $address) {
            $customer->address = $address;
            $dirty = true;
        }
        if ($dirty) {
            $customer->save();
        }

        return $customer;
    }

    private function generateOrderNumber(): string
    {
        $prefix = (string) config('pos.order_prefix', 'SLS');
        $date = now('Asia/Jakarta')->format('ymd');
        $count = Order::query()->whereDate('created_at', today())->count() + 1;

        do {
            $candidate = sprintf('%s-%s%03d', $prefix, $date, $count);
            $exists = Order::query()->where('order_number', $candidate)->exists();
            $count++;
        } while ($exists);

        return $candidate;
    }

    private function generateTransactionNumber(string $prefix): string
    {
        $date = now('Asia/Jakarta')->format('Ymd');
        $count = Transaction::query()->whereDate('created_at', today())->count() + 1;

        do {
            $candidate = sprintf('%s-%s-%03d', $prefix, $date, $count);
            $exists = Transaction::query()->where('trx_number', $candidate)->exists();
            $count++;
        } while ($exists);

        return $candidate;
    }
}
