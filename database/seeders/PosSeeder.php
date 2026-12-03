<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Services\OrderCalculationService;
use Illuminate\Database\Seeder;

class PosSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedUsers();
        $this->seedProducts();
        $this->seedSampleOrdersAndTransactions();
    }

    private function seedUsers(): void
    {
        $users = [
            // Akun Admin Utama (Kelola User Sales & Kasir + POS)
            [
                'name' => 'Administrator',
                'username' => 'admin',
                'email' => 'admin',
                'password' => 'admin123',
                'role' => 'admin',
                'code' => 'Admin',
                'outlet_name' => 'Flagship Showroom - Senopati',
                'outlet_code' => 'QZ-JKT-01',
            ],
            // Akun Sales Portal
            [
                'name' => 'Firman Alif',
                'username' => 'firman',
                'email' => 'firman@quarza.com',
                'password' => 'sales123',
                'role' => 'sales',
                'code' => 'Sales 01',
                'outlet_name' => 'QUARZA Jakarta Central',
                'outlet_code' => 'QZ-JKT-01',
            ],
            [
                'name' => 'Dimas Aditya',
                'username' => 'dimas',
                'email' => 'dimas@quarza.id',
                'password' => 'sales123',
                'role' => 'sales',
                'code' => 'Sales 02',
                'outlet_name' => 'Consultation Desk 1 (Living Space)',
                'outlet_code' => 'QZ-JKT-01',
            ],
            [
                'name' => 'Siti Rahma',
                'username' => 'siti',
                'email' => 'siti@quarza.id',
                'password' => 'sales123',
                'role' => 'sales',
                'code' => 'Sales 03',
                'outlet_name' => 'Showroom Studio A (Lounge & Living)',
                'outlet_code' => 'QZ-JKT-01',
            ],
            [
                'name' => 'Keira Cenat',
                'username' => 'keira',
                'email' => 'keira@quarza.id',
                'password' => 'sales123',
                'role' => 'sales',
                'code' => 'Sales 04',
                'outlet_name' => 'Showroom Studio 2 (Master Bedroom)',
                'outlet_code' => 'QZ-JKT-01',
            ],
            // Akun Kasir Terminal
            [
                'name' => 'Sari',
                'username' => 'kasir1',
                'email' => 'kasir1@quarza.id',
                'password' => 'kasir123',
                'role' => 'cashier',
                'code' => 'Kasir 01',
                'outlet_name' => 'Flagship Showroom - Senopati',
                'outlet_code' => 'QZ-JKT-01',
            ],
            [
                'name' => 'Rudi',
                'username' => 'kasir2',
                'email' => 'kasir2@quarza.id',
                'password' => 'kasir123',
                'role' => 'cashier',
                'code' => 'Kasir 02',
                'outlet_name' => 'Flagship Showroom - Senopati',
                'outlet_code' => 'QZ-JKT-01',
            ],
            [
                'name' => 'Dewi',
                'username' => 'supervisor',
                'email' => 'supervisor@quarza.id',
                'password' => 'admin123',
                'role' => 'supervisor',
                'code' => 'Supervisor',
                'outlet_name' => 'Flagship Showroom - Senopati',
                'outlet_code' => 'QZ-JKT-01',
            ],
        ];

        foreach ($users as $data) {
            User::query()->updateOrCreate(
                ['email' => $data['email']],
                $data
            );
        }
    }

    private function seedProducts(): void
    {
        $products = [
            ['code' => 'QZ-001', 'sku' => 'LP-2P', 'name' => 'Kanso 2-Door Minimalist Wardrobe - Muted Oak', 'category' => 'Lemari', 'size' => '100 × 55 × 180 cm', 'price' => 2450000, 'stock' => 6, 'color' => 'wood', 'tag' => null],
            ['code' => 'QZ-002', 'sku' => 'MT-SC', 'name' => 'Nordic Round Fluted Coffee Table - Natural Ash', 'category' => 'Meja', 'size' => '90 × 50 × 45 cm', 'price' => 950000, 'stock' => 14, 'color' => 'sand', 'tag' => 'Best seller'],
            ['code' => 'QZ-003', 'sku' => 'KM-KY', 'name' => 'Kyoto Sculptural Dining Chair - Teak & Cane', 'category' => 'Kursi', 'size' => '45 × 45 × 90 cm', 'price' => 560000, 'stock' => 0, 'color' => 'brown', 'tag' => null],
            ['code' => 'QZ-004', 'sku' => 'RB-5T', 'name' => 'Linear Architectural 5-Tier Bookshelf - Natural Oak', 'category' => 'Rak', 'size' => '70 × 30 × 180 cm', 'price' => 1036000, 'stock' => 9, 'color' => 'oak', 'tag' => null],
            ['code' => 'QZ-005', 'sku' => 'SL-LS', 'name' => 'Haven Modular L-Shape Sectional Sofa - Taupe Linen', 'category' => 'Sofa', 'size' => '240 × 160 × 85 cm', 'price' => 5860000, 'stock' => 2, 'color' => 'cream', 'tag' => 'Popular'],
            ['code' => 'QZ-006', 'sku' => 'SF-2S-GR', 'name' => 'Sora 2-Seater Minimalist Sofa - Oat Bouclé', 'category' => 'Sofa', 'size' => '160 × 80 × 85 cm', 'price' => 2500000, 'stock' => 5, 'color' => 'cream', 'tag' => null],
            ['code' => 'QZ-007', 'sku' => 'MK-OAK', 'name' => 'Mori Low Coffee Table - Solid White Oak', 'category' => 'Meja', 'size' => '90 × 50 × 45 cm', 'price' => 650000, 'stock' => 14, 'color' => 'oak', 'tag' => null],
            ['code' => 'QZ-008', 'sku' => 'LP-3PS', 'name' => 'Forma 3-Door Sliding Wardrobe with Smoked Glass', 'category' => 'Lemari', 'size' => '150 × 55 × 200 cm', 'price' => 1600000, 'stock' => 6, 'color' => 'wood', 'tag' => null],
            ['code' => 'QZ-009', 'sku' => 'MM-6K', 'name' => 'Carrara Marble Dining Table 6-Seater - Matte Frame', 'category' => 'Meja', 'size' => '160 × 90 × 75 cm', 'price' => 6000000, 'stock' => 3, 'color' => 'sand', 'tag' => 'Best seller'],
            ['code' => 'QZ-010', 'sku' => 'KM-VT', 'name' => 'Velvet Sculptural Dining Chair - Desert Teal', 'category' => 'Kursi', 'size' => '45 × 50 × 90 cm', 'price' => 450000, 'stock' => 12, 'color' => 'slate', 'tag' => null],
            ['code' => 'QZ-011', 'sku' => 'KK-ERG', 'name' => 'Aero Ergonomic Task Chair - Slate Charcoal', 'category' => 'Kursi', 'size' => '65 × 65 × 115 cm', 'price' => 1600000, 'stock' => 4, 'color' => 'slate', 'tag' => 'Popular'],
            ['code' => 'QZ-012', 'sku' => 'MB-LPT-01', 'name' => 'Archi Minimalist Compact Desk - Matte Charcoal', 'category' => 'Meja', 'size' => '90 × 50 × 75 cm', 'price' => 100000, 'stock' => 12, 'color' => 'slate', 'tag' => null],
            ['code' => 'QZ-013', 'sku' => 'MB-LPT-02', 'name' => 'Archi Minimalist Compact Desk - Warm Cream', 'category' => 'Meja', 'size' => '90 × 50 × 75 cm', 'price' => 100000, 'stock' => 8, 'color' => 'cream', 'tag' => null],
            ['code' => 'QZ-014', 'sku' => 'LP-LED', 'name' => 'Aura Linear Sensor LED Warm Living Bar', 'category' => 'Aksesori', 'size' => '30 × 4 × 4 cm', 'price' => 225000, 'stock' => 25, 'color' => 'sand', 'tag' => null],
        ];

        foreach ($products as $item) {
            Product::query()->updateOrCreate(
                ['sku' => $item['sku']],
                $item + ['image' => '', 'is_active' => true]
            );
        }
    }

    private function seedSampleOrdersAndTransactions(): void
    {
        if (Order::query()->exists()) {
            return;
        }

        $calc = app(OrderCalculationService::class);
        $cashier = User::query()->where('email', 'kasir1@quarza.id')->first();

        $pendingSamples = [
            [
                'order_number' => 'SLS-21102801',
                'spk_number' => 'OGN-21102801',
                'customer_name' => 'Ranjar Granowo',
                'customer_phone' => '+62 857-0633-6657',
                'sales_name' => 'Dimas Aditya',
                'counter' => 'Consultation Desk 1 (Living Space)',
                'requested_method' => 'EDC Mandiri',
                'delivery_method' => 'Cargo',
                'delivery_address' => 'Jl. Senopati No. 42, Kebayoran Baru, Jakarta Selatan',
                'shipping_fee' => 150000,
                'discount' => 50000,
                'minutes_ago' => 3,
                'items' => [
                    ['sku' => 'MB-LPT-01', 'qty' => 2],
                    ['sku' => 'MB-LPT-02', 'qty' => 3],
                ],
            ],
            [
                'order_number' => 'SLS-21102802',
                'spk_number' => 'OGN-21102802',
                'customer_name' => 'Budi Santoso',
                'customer_phone' => '+62 812-9988-7766',
                'sales_name' => 'Siti Rahma',
                'counter' => 'Showroom Studio A (Lounge & Living)',
                'requested_method' => 'QRIS Dinamis',
                'delivery_method' => 'Ambil Mandiri di Toko',
                'delivery_address' => '-',
                'shipping_fee' => 0,
                'discount' => 0,
                'minutes_ago' => 14,
                'items' => [
                    ['sku' => 'SF-2S-GR', 'qty' => 1],
                    ['sku' => 'MK-OAK', 'qty' => 2],
                ],
            ],
            [
                'order_number' => 'SLS-21102803',
                'spk_number' => 'OGN-21102803',
                'customer_name' => 'Amanda Wijaya',
                'customer_phone' => '+62 813-1122-3344',
                'sales_name' => 'Keira Cenat',
                'counter' => 'Showroom Studio 2 (Master Bedroom)',
                'requested_method' => 'Tunai (Cash)',
                'delivery_method' => 'Cargo',
                'delivery_address' => 'Jl. Bumi No. 18, Kebayoran Baru, Jakarta Selatan',
                'shipping_fee' => 200000,
                'discount' => 0,
                'minutes_ago' => 26,
                'items' => [
                    ['sku' => 'LP-3PS', 'qty' => 2],
                ],
            ],
            [
                'order_number' => 'SLS-21102804',
                'spk_number' => 'OGN-21102804',
                'customer_name' => 'Hendra Kusuma',
                'customer_phone' => '+62 821-4455-8899',
                'sales_name' => 'Dimas Aditya',
                'counter' => 'Consultation Desk B (Dining & Kitchen)',
                'requested_method' => 'Transfer BCA VA',
                'delivery_method' => 'Cargo',
                'delivery_address' => 'Menteng Residence Kav. 4, Jakarta Pusat',
                'shipping_fee' => 250000,
                'discount' => 0,
                'minutes_ago' => 31,
                'items' => [
                    ['sku' => 'MM-6K', 'qty' => 1],
                    ['sku' => 'KM-VT', 'qty' => 4],
                ],
            ],
            [
                'order_number' => 'SLS-21102805',
                'spk_number' => 'OGN-21102805',
                'customer_name' => 'Dian Purnamasari',
                'customer_phone' => '+62 878-3344-9001',
                'sales_name' => 'Keira Cenat',
                'counter' => 'Showroom Studio 1 (Living Space)',
                'requested_method' => 'EDC BCA',
                'delivery_method' => 'Ambil Mandiri di Toko',
                'delivery_address' => '-',
                'shipping_fee' => 0,
                'discount' => 0,
                'minutes_ago' => 42,
                'items' => [
                    ['sku' => 'RB-5T', 'qty' => 1],
                ],
            ],
        ];

        foreach ($pendingSamples as $sample) {
            $this->createSampleOrder($sample, 'pending', null, $calc, $cashier);
        }

        // 1 transaksi lunas contoh agar tab Riwayat & status Lunas langsung terisi
        $this->createSampleOrder([
            'order_number' => 'SLS-21102798',
            'spk_number' => 'OGN-21102798',
            'customer_name' => 'Nadia Putri',
            'customer_phone' => '082198765432',
            'sales_name' => 'Firman Alif',
            'counter' => 'QUARZA Jakarta Central',
            'requested_method' => 'QRIS Dinamis',
            'delivery_method' => 'Ambil Mandiri di Toko',
            'delivery_address' => '-',
            'shipping_fee' => 0,
            'discount' => 0,
            'minutes_ago' => 120,
            'items' => [
                ['sku' => 'SF-2S-GR', 'qty' => 1],
                ['sku' => 'LP-LED', 'qty' => 2],
            ],
        ], 'paid', 'qris', $calc, $cashier);
    }

    /**
     * @param  array<string, mixed>  $sample
     */
    private function createSampleOrder(array $sample, string $status, ?string $paymentMethod, OrderCalculationService $calc, ?User $cashier): void
    {
        $items = [];
        foreach ($sample['items'] as $entry) {
            $product = Product::query()->where('sku', $entry['sku'])->first();
            if (! $product) {
                continue;
            }
            $qty = (int) $entry['qty'];
            $items[] = [
                'product_code' => $product->code,
                'sku' => $product->sku,
                'name' => $product->name,
                'unit_price' => $product->price,
                'qty' => $qty,
                'line_total' => $product->price * $qty,
                'color' => $product->color,
            ];
        }

        $totals = $calc->calculate($items, (int) $sample['shipping_fee'], (int) $sample['discount']);
        $customer = Customer::query()->create([
            'name' => $sample['customer_name'],
            'phone' => $sample['customer_phone'],
            'normalized_phone' => Customer::normalizePhone($sample['customer_phone']),
            'address' => $sample['delivery_address'] !== '-' ? $sample['delivery_address'] : null,
        ]);

        $timestamp = now()->subMinutes((int) $sample['minutes_ago']);

        $order = Order::query()->create([
            'order_number' => $sample['order_number'],
            'spk_number' => $sample['spk_number'],
            'customer_id' => $customer->id,
            'customer_name' => $sample['customer_name'],
            'customer_phone' => $sample['customer_phone'],
            'sales_name' => $sample['sales_name'],
            'counter' => $sample['counter'],
            'requested_method' => $sample['requested_method'],
            'delivery_method' => $sample['delivery_method'],
            'delivery_address' => $sample['delivery_address'],
            'shipping_fee' => $sample['shipping_fee'],
            'discount' => $sample['discount'],
            'subtotal' => $totals['subtotal'],
            'ppn' => $totals['ppn'],
            'total' => $totals['total'],
            'units_count' => $totals['units'],
            'status' => $status,
            'source' => 'sales',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        foreach ($items as $item) {
            $order->items()->create($item);
        }

        if ($status === 'paid') {
            Transaction::query()->create([
                'trx_number' => 'TRX-'.$timestamp->timezone('Asia/Jakarta')->format('Ymd').'-001',
                'order_id' => $order->id,
                'cashier_user_id' => $cashier?->id,
                'cashier_name' => $cashier?->name ?? 'Sari',
                'cashier_code' => $cashier?->code ?? 'Kasir 01',
                'status' => 'paid',
                'payment_method' => $paymentMethod ?? 'cash',
                'amount_received' => $totals['total'],
                'change_amount' => 0,
                'subtotal' => $totals['subtotal'],
                'shipping_fee' => $sample['shipping_fee'],
                'discount' => $sample['discount'],
                'ppn' => $totals['ppn'],
                'total' => $totals['total'],
                'units_count' => $totals['units'],
                'paid_at' => $timestamp->copy()->addMinutes(5),
                'created_at' => $timestamp->copy()->addMinutes(5),
                'updated_at' => $timestamp->copy()->addMinutes(5),
            ]);
        }
    }
}
