<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Customer;
use App\Models\Warehouse;
use App\Services\SalesOrderService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 1 — E-Commerce Schema & Media (ECOMMERCE_INTEGRATION_PLAN.md §6.1).
 */
class EcommercePhase1SchemaTest extends TestCase
{
    use RefreshDatabase;

    protected SalesOrderService $soService;
    protected $user;
    protected Warehouse $warehouse;
    protected Customer $customer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->soService = app(SalesOrderService::class);

        $creator = new CreateNewUser();
        $this->user = $creator->create([
            'name' => 'Ecommerce Admin',
            'email' => 'ecommerce@company.test',
            'phone' => '01711000005',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $this->actingAs($this->user);

        $this->warehouse = Warehouse::create(['name' => 'Online Fulfillment', 'code' => 'WH-ECM', 'is_default' => true]);
        $this->customer = Customer::create(['name' => 'Web Shopper', 'email' => 'shopper@example.test']);

        $this->product = Product::create([
            'name' => 'Ecommerce Test Product',
            'sku' => 'ECM-P-100',
            'cost_price' => 50.00,
            'unit_price' => 100.00,
        ]);
    }

    public function test_phase1_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('products', [
            'slug',
            'is_published',
            'short_description',
            'featured',
            'description',
        ]));

        $this->assertTrue(Schema::hasColumns('product_variants', ['image']));

        $this->assertTrue(Schema::hasColumns('sales_orders', [
            'channel',
            'shipping_address',
            'payment_gateway',
            'gateway_transaction_id',
            'order_tracking_code',
        ]));

        $this->assertTrue(
            DB::table('site_settings')->where('key', 'ecommerce_warehouse_id')->exists(),
            'ecommerce_warehouse_id setting key should be seeded'
        );
    }

    public function test_product_slug_is_auto_generated_and_unique_per_team(): void
    {
        $first = Product::create([
            'name' => 'Wireless Headphones',
            'sku' => 'SLUG-1',
            'cost_price' => 10.00,
            'unit_price' => 20.00,
        ]);
        $second = Product::create([
            'name' => 'Wireless Headphones',
            'sku' => 'SLUG-2',
            'cost_price' => 10.00,
            'unit_price' => 20.00,
        ]);

        $this->assertSame('wireless-headphones', $first->slug);
        $this->assertSame('wireless-headphones-2', $second->slug);

        // Explicit slugs are respected.
        $custom = Product::create([
            'name' => 'Something Else',
            'slug' => 'my-custom-slug',
            'sku' => 'SLUG-3',
            'cost_price' => 10.00,
            'unit_price' => 20.00,
        ]);
        $this->assertSame('my-custom-slug', $custom->slug);

        // Same name in another team must NOT get a suffix (uniqueness is per team).
        $creator = new CreateNewUser();
        $otherUser = $creator->create([
            'name' => 'Other Owner',
            'email' => 'other@company.test',
            'phone' => '01711000006',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $this->actingAs($otherUser);

        $otherTeamProduct = Product::create([
            'name' => 'Wireless Headphones',
            'sku' => 'SLUG-4',
            'cost_price' => 10.00,
            'unit_price' => 20.00,
        ]);
        $this->assertSame('wireless-headphones', $otherTeamProduct->slug);
    }

    public function test_product_variant_image_persists(): void
    {
        $variant = ProductVariant::create([
            'product_id' => $this->product->id,
            'name' => 'Red / XL',
            'sku' => 'ECM-P-100-RED',
            'image' => 'variants/red-xl.webp',
        ]);

        $this->assertSame('variants/red-xl.webp', $variant->fresh()->image);
    }

    public function test_sales_order_defaults_to_manual_channel(): void
    {
        $order = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_number' => 'SO-CH-1',
            'order_date' => now()->toDateString(),
        ]);

        $this->assertSame('manual', $order->fresh()->channel);
    }

    public function test_ecommerce_order_fields_persist(): void
    {
        $order = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'order_number' => 'SO-CH-2',
            'order_date' => now()->toDateString(),
            'channel' => 'ecommerce',
            'shipping_address' => [
                'line1' => 'House 12, Road 5',
                'city' => 'Dhaka',
                'phone' => '01711000000',
            ],
            'payment_gateway' => 'bkash',
            'gateway_transaction_id' => 'TXN-98765',
            'order_tracking_code' => 'TRK-ABC-123',
        ]);

        $fresh = $order->fresh();

        $this->assertSame('ecommerce', $fresh->channel);
        $this->assertSame('Dhaka', $fresh->shipping_address['city']);
        $this->assertSame('bkash', $fresh->payment_gateway);
        $this->assertSame('TXN-98765', $fresh->gateway_transaction_id);
        $this->assertSame('TRK-ABC-123', $fresh->order_tracking_code);
    }

    public function test_sales_order_service_passes_channel_through(): void
    {
        $ecommerceOrder = $this->soService->createOrder(
            data: [
                'customer_id' => $this->customer->id,
                'warehouse_id' => $this->warehouse->id,
                'channel' => 'ecommerce',
            ],
            items: [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ]
        );

        $this->assertSame('ecommerce', $ecommerceOrder->fresh()->channel);

        $manualOrder = $this->soService->createOrder(
            data: [
                'customer_id' => $this->customer->id,
                'warehouse_id' => $this->warehouse->id,
            ],
            items: [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ]
        );

        $this->assertSame('manual', $manualOrder->fresh()->channel);
    }

    public function test_migration_backfills_slugs_for_existing_products(): void
    {
        // Null the slug to simulate a row that existed before Phase 1.
        DB::table('products')->where('id', $this->product->id)->update(['slug' => null]);

        $path = 'database/migrations/2026_11_30_000000_add_ecommerce_phase1_fields.php';

        // Roll the Phase 1 migration back and re-run it to exercise down()/up(),
        // including the slug backfill and the settings seed.
        $this->artisan('migrate:rollback', ['--path' => $path, '--step' => 1])->assertSuccessful();
        $this->artisan('migrate', ['--path' => $path])->assertSuccessful();

        $slug = DB::table('products')->where('id', $this->product->id)->value('slug');
        $this->assertSame('ecommerce-test-product', $slug);

        $this->assertTrue(
            DB::table('site_settings')->where('key', 'ecommerce_warehouse_id')->exists(),
            'ecommerce_warehouse_id setting key should be re-seeded'
        );
    }
}
