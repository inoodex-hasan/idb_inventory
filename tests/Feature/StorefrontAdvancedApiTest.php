<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\IncompleteCheckout;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SalesOrder;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StorefrontAdvancedApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedStorefront(): array
    {
        $user = User::factory()->withPersonalTeam()->create();
        $team = $user->currentTeam;
        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main Warehouse',
            'code' => 'WH-MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);
        $category = ProductCategory::create([
            'team_id' => $team->id,
            'name' => 'Gadgets',
            'slug' => 'gadgets',
        ]);
        $product = Product::create([
            'team_id' => $team->id,
            'category_id' => $category->id,
            'name' => 'USB Hub',
            'slug' => 'usb-hub',
            'sku' => 'HUB-001',
            'unit_price' => 1000,
            'cost_price' => 600,
            'is_active' => true,
            'is_published' => true,
        ]);
        $stock = StockLevel::create([
            'team_id' => $team->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        return compact('user', 'team', 'warehouse', 'product', 'stock');
    }

    public function test_coupon_outside_shipping_stock_reservation_draft_conversion_and_pii_masking(): void
    {
        $data = $this->seedStorefront();

        $coupon = Coupon::create([
            'team_id' => $data['team']->id,
            'code' => 'SAVE10',
            'type' => 'percent',
            'value' => 10,
            'min_order_amount' => 500,
            'max_uses' => 5,
            'used_count' => 0,
            'is_active' => true,
        ]);

        $draft = IncompleteCheckout::create([
            'team_id' => $data['team']->id,
            'customer_phone' => '01788887777',
            'cart_total' => 2000,
            'status' => 'pending',
        ]);

        $this->postJson('/api/v1/store/coupons/validate', [
            'code' => 'save10',
            'subtotal' => 2000,
        ])->assertOk()->assertJsonPath('discount_amount', 200);

        $orderRes = $this->postJson('/api/v1/store/orders', [
            'customer_name' => 'Nadia Rahman',
            'customer_phone' => '01788887777',
            'customer_email' => 'nadia@example.com',
            'shipping_address' => [
                'street' => 'House 42, Secret Road',
                'city' => 'Chattogram',
                'postal_code' => '4000',
            ],
            'payment_gateway' => 'cod',
            'shipping_zone' => 'outside',
            'coupon_code' => 'SAVE10',
            'items' => [
                ['product_id' => $data['product']->id, 'quantity' => 2],
            ],
        ]);

        $orderRes->assertCreated()
            ->assertJsonPath('subtotal', 2000)
            ->assertJsonPath('discount_amount', 200)
            ->assertJsonPath('shipping_cost', 120)
            ->assertJsonPath('total_amount', 1920);

        $this->assertEquals(1, $coupon->fresh()->used_count);
        $this->assertEquals('converted', $draft->fresh()->status);
        $this->assertEquals(2, (int) $data['stock']->fresh()->reserved_quantity);

        // Live catalog reflects available stock (5 - 2 = 3)
        $this->getJson('/api/v1/store/products')
            ->assertOk()
            ->assertJsonPath('data.0.stock', 3);

        // Unauthenticated GET masks PII
        $trackingCode = $orderRes->json('order_tracking_code');
        $trackRes = $this->getJson("/api/v1/store/orders/track/{$trackingCode}")->assertOk();
        $this->assertStringContainsString('***', (string) $trackRes->json('customer.name'));
        $this->assertStringEndsWith('7777', (string) $trackRes->json('customer.phone'));
        $this->assertStringStartsWith('***', (string) $trackRes->json('customer.phone'));
        $this->assertNull($trackRes->json('shipping_address.street'));
    }

    public function test_sslcommerz_ipn_validates_tran_id_and_amount(): void
    {
        $data = $this->seedStorefront();

        config([
            'sslcommerz.store_id' => 'testbox',
            'sslcommerz.store_password' => 'testpass',
            'sslcommerz.validation_url' => 'https://sandbox.sslcommerz.test/validator/api/validationserverAPI.php',
        ]);

        $customer = Customer::create([
            'team_id' => $data['team']->id,
            'name' => 'SSL Tester',
            'phone' => '01700001111',
            'is_active' => true,
        ]);

        $order = SalesOrder::create([
            'team_id' => $data['team']->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $data['warehouse']->id,
            'order_number' => 'WEB-SSL-001',
            'order_date' => now()->toDateString(),
            'status' => 'pending',
            'channel' => 'ecommerce',
            'payment_status' => 'unpaid',
            'payment_gateway' => 'sslcommerz',
            'order_tracking_code' => 'TRK-SSL12345',
            'subtotal' => 1000,
            'total_amount' => 1060,
            'paid_amount' => 0,
        ]);

        // Fake SSLCommerz validation server: VAL-1 returns wrong tran_id, VAL-2 returns matching tran_id
        Http::fake([
            'https://sandbox.sslcommerz.test/*' => function ($request) {
                $tranId = ($request['val_id'] ?? '') === 'VAL-2' ? 'TRK-SSL12345' : 'TRK-OTHER';

                return Http::response([
                    'status' => 'VALID',
                    'amount' => '1060.00',
                    'tran_id' => $tranId,
                ], 200);
            },
        ]);

        // Mismatched tran_id must be rejected
        $this->postJson('/api/v1/store/sslcommerz/ipn', [
            'tran_id' => 'TRK-SSL12345',
            'val_id' => 'VAL-1',
            'status' => 'VALID',
        ])->assertOk();

        $this->assertEquals('unpaid', $order->fresh()->payment_status);

        // Matching tran_id and amount marks order paid
        $this->postJson('/api/v1/store/sslcommerz/ipn', [
            'tran_id' => 'TRK-SSL12345',
            'val_id' => 'VAL-2',
            'status' => 'VALID',
        ])->assertOk();

        $this->assertEquals('paid', $order->fresh()->payment_status);
        $this->assertEquals('VAL-2', $order->fresh()->gateway_transaction_id);
    }
}
