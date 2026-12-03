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

    public function test_external_inventory_driver_fetches_and_maps_remote_products(): void
    {
        config([
            'inventory.driver' => 'external',
            'inventory.external.base_url' => 'https://inventory.example.test/api',
            'inventory.external.cache_ttl_seconds' => 0,
        ]);

        Http::fake([
            'https://inventory.example.test/api/products' => Http::response([
                'data' => [
                    [
                        'id' => 'EXT-101',
                        'code' => 'EXT-101',
                        'sku' => 'EXT-SOFA-01',
                        'name' => 'External Luxury Sofa',
                        'category' => 'Sofa',
                        'size' => '200 x 90 x 80 cm',
                        'price' => 4500000,
                        'stock' => 7,
                        'color' => 'cream',
                    ],
                ],
            ], 200),
        ]);

        $token = $this->postJson('/api/auth/demo-login', ['portal' => 'sales'])
            ->assertOk()
            ->json('token');

        $res = $this->withToken($token)->getJson('/api/products')->assertOk();
        $this->assertSame('external', $res->json('meta.driver'));
        $this->assertSame('EXT-SOFA-01', $res->json('data.0.sku'));
        $this->assertSame(7, $res->json('data.0.stock'));
    }
}
