<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PosApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_sales_and_cashier_can_authenticate_and_share_order_lifecycle(): void
    {
        // 1. Sales login
        $salesLogin = $this->postJson('/api/auth/login', [
            'email' => 'firman@quarza.com',
            'password' => 'sales123',
            'portal' => 'sales',
        ])->assertOk();

        $salesToken = $salesLogin->json('token');
        $this->assertNotEmpty($salesToken);
        $this->assertSame('Firman Alif', $salesLogin->json('user.name'));

        // 2. Sales checks products via InventoryService
        $productsRes = $this->withToken($salesToken)
            ->getJson('/api/products')
            ->assertOk();
        $this->assertGreaterThanOrEqual(14, count($productsRes->json('data')));
        $this->assertSame('local', $productsRes->json('meta.driver'));

        $initialStock = Product::query()->where('sku', 'MT-SC')->firstOrFail()->stock;

        // 3. Sales creates a new order
        $orderRes = $this->withToken($salesToken)
            ->postJson('/api/orders', [
                'customer' => 'Citra Kirana',
                'phone' => '081234567890',
                'items' => [
                    ['sku' => 'MT-SC', 'qty' => 2],
                ],
            ])
            ->assertCreated();

        $orderId = $orderRes->json('data.id');
        $this->assertSame('Menunggu Pembayaran', $orderRes->json('data.status'));

        // 4. Cashier logs in and sees the order in pending queue
        $cashierLogin = $this->postJson('/api/auth/login', [
            'email' => 'kasir1@quarza.id',
            'password' => 'kasir123',
            'portal' => 'cashier',
        ])->assertOk();

        $cashierToken = $cashierLogin->json('token');

        $queueRes = $this->withToken($cashierToken)
            ->getJson('/api/orders?status=pending')
            ->assertOk();
        $this->assertTrue(collect($queueRes->json('data'))->pluck('id')->contains($orderId));

        // 5. Cashier updates delivery + shipping fee on the pending order
        $updateRes = $this->withToken($cashierToken)
            ->putJson("/api/orders/{$orderId}", [
                'delivery' => 'Cargo',
                'address' => 'Jl. Kemang Raya No. 10',
                'shipping' => 100000,
            ])
            ->assertOk();

        $expectedSubtotal = 2 * 950000;
        $expectedPpn = (int) round(($expectedSubtotal + 100000) * 0.11);
        $expectedTotal = $expectedSubtotal + 100000 + $expectedPpn;
        $this->assertSame($expectedTotal, $updateRes->json('data.total'));

        // 6. Cashier pays the order
        $payRes = $this->withToken($cashierToken)
            ->postJson("/api/orders/{$orderId}/pay", [
                'method' => 'cash',
                'received' => $expectedTotal + 50000,
            ])
            ->assertOk();

        $this->assertSame('paid', $payRes->json('data.status'));
        $this->assertSame(50000, $payRes->json('data.change'));

        // Stock was deducted
        $this->assertSame($initialStock - 2, Product::query()->where('sku', 'MT-SC')->firstOrFail()->stock);

        // 7. Sales immediately sees order status as Lunas
        $salesOrderCheck = $this->withToken($salesToken)
            ->getJson("/api/orders/{$orderId}")
            ->assertOk();
        $this->assertSame('Lunas', $salesOrderCheck->json('data.status'));

        // 8. Cashier sees it in transaction history
        $historyRes = $this->withToken($cashierToken)
            ->getJson('/api/transactions')
            ->assertOk();
        $this->assertTrue(collect($historyRes->json('data'))->pluck('trx')->contains($payRes->json('data.trx')));
    }

    public function test_cashier_can_merge_and_cancel_orders(): void
    {
        $cashierToken = $this->postJson('/api/auth/login', [
            'email' => 'kasir1@quarza.id',
            'password' => 'kasir123',
            'portal' => 'cashier',
        ])->json('token');

        $first = $this->withToken($cashierToken)->postJson('/api/orders', [
            'customer' => 'Andi Wijaya',
            'phone' => '081122334455',
            'items' => [['sku' => 'MT-SC', 'qty' => 1]],
        ])->assertCreated()->json('data');

        $second = $this->withToken($cashierToken)->postJson('/api/orders', [
            'customer' => 'Andi Wijaya',
            'phone' => '081122334455',
            'items' => [['sku' => 'MK-OAK', 'qty' => 2]],
        ])->assertCreated()->json('data');

        $merged = $this->withToken($cashierToken)
            ->postJson("/api/orders/{$first['id']}/merge", [
                'source_order_id' => $second['id'],
            ])
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $merged['items']);
        $this->assertContains($second['id'], $merged['mergedFrom']);

        $cancelled = $this->withToken($cashierToken)
            ->postJson("/api/orders/{$first['id']}/cancel", [
                'reason' => 'Pelanggan membatalkan pembelian',
            ])
            ->assertOk()
            ->json('data');

        $this->assertSame('cancelled', $cancelled['status']);
        $this->assertSame('Pelanggan membatalkan pembelian', $cancelled['reason']);
    }

    public function test_cashier_can_create_and_manage_stock_and_prices(): void
    {
        $cashierToken = $this->postJson('/api/auth/login', [
            'email' => 'kasir1@quarza.id',
            'password' => 'kasir123',
            'portal' => 'cashier',
        ])->assertOk()->json('token');

        // Tambah barang baru dengan barcode = id barang (code)
        $createRes = $this->withToken($cashierToken)->postJson('/api/products', [
            'name' => 'Meja Konsol Marmer Minimalis',
            'code' => 'BRG-8801',
            'group_id' => 'KLP-MJ-01',
            'category' => 'Meja',
            'brand' => 'QUARZA Signature',
            'cost_price' => 1400000,
            'price' => 2100000,
            'stock' => 10,
        ])->assertCreated();

        $this->assertSame('BRG-8801', $createRes->json('data.code'));
        $this->assertSame('BRG-8801', $createRes->json('data.barcode'));
        $this->assertSame('KLP-MJ-01', $createRes->json('data.group_id'));
        $this->assertSame('QUARZA Signature', $createRes->json('data.brand'));
        $this->assertSame(1400000, $createRes->json('data.cost_price'));
        $this->assertSame(2100000, $createRes->json('data.price'));

        // Update harga jual, harga pokok & stok
        $updateRes = $this->withToken($cashierToken)->putJson('/api/products/BRG-8801', [
            'cost_price' => 1500000,
            'price' => 2250000,
            'stock' => 15,
        ])->assertOk();

        $this->assertSame(2250000, $updateRes->json('data.price'));
        $this->assertSame(15, $updateRes->json('data.stock'));

        // Adjust stok (-3)
        $adjRes = $this->withToken($cashierToken)->patchJson('/api/products/BRG-8801/stock', [
            'delta' => -3,
        ])->assertOk();

        $this->assertSame(12, $adjRes->json('data.stock'));
    }

    public function test_only_admin_can_manage_sales_and_cashier_users(): void
    {
        // Kasir biasa tidak boleh akses /api/users
        $cashierToken = $this->postJson('/api/auth/login', [
            'email' => 'kasir1@quarza.id',
            'password' => 'kasir123',
        ])->assertOk()->json('token');

        $this->withToken($cashierToken)->getJson('/api/users')->assertForbidden();
        $this->withToken($cashierToken)->postJson('/api/users', [
            'name' => 'Ilegal User',
            'username' => 'ilegal',
            'email' => 'ilegal@quarza.id',
            'password' => '12345',
            'role' => 'sales',
        ])->assertForbidden();

        // Admin utama (admin / admin123) berhasil login & tambah user sales + kasir
        $adminLogin = $this->postJson('/api/auth/login', [
            'username' => 'admin',
            'password' => 'admin123',
            'portal' => 'cashier',
        ])->assertOk();

        $adminToken = $adminLogin->json('token');
        $this->assertSame('admin', $adminLogin->json('user.role'));

        $this->withToken($adminToken)->postJson('/api/users', [
            'name' => 'Bima Pratama',
            'username' => 'bima',
            'email' => 'bima@quarza.id',
            'password' => 'sales123',
            'role' => 'sales',
            'code' => 'Sales 05',
        ])->assertCreated();

        $this->withToken($adminToken)->postJson('/api/users', [
            'name' => 'Larasati',
            'username' => 'laras',
            'email' => 'laras@quarza.id',
            'password' => 'kasir123',
            'role' => 'cashier',
            'code' => 'Kasir 03',
        ])->assertCreated();

        // User sales baru bisa langsung login
        $this->postJson('/api/auth/login', [
            'username' => 'bima',
            'password' => 'sales123',
            'portal' => 'sales',
        ])->assertOk();
    }
}
