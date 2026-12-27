<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SalesOrder;
use App\Models\SiteSetting;
use App\Models\StockLevel;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CouponEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private function seedStore(): array
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main Hub',
            'code' => 'WH-MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);
        SiteSetting::set('ecommerce_warehouse_id', (string) $warehouse->id);
        SiteSetting::set('ecommerce_shipping_inside', '60');
        SiteSetting::set('checkout_guard_enabled', '0');

        $catA = ProductCategory::create(['team_id' => $team->id, 'name' => 'Audio', 'slug' => 'audio']);
        $catB = ProductCategory::create(['team_id' => $team->id, 'name' => 'Cables', 'slug' => 'cables']);
        $brand = Brand::create(['team_id' => $team->id, 'name' => 'Acme', 'slug' => 'acme']);

        $prodA = Product::create([
            'team_id' => $team->id,
            'category_id' => $catA->id,
            'brand_id' => $brand->id,
            'name' => 'Headset',
            'slug' => 'headset',
            'sku' => 'HS-1',
            'unit' => 'pcs',
            'cost_price' => 500,
            'unit_price' => 1000,
            'is_active' => true,
            'is_published' => true,
        ]);
        $prodB = Product::create([
            'team_id' => $team->id,
            'category_id' => $catB->id,
            'name' => 'Cable',
            'slug' => 'cable',
            'sku' => 'CB-1',
            'unit' => 'pcs',
            'cost_price' => 100,
            'unit_price' => 200,
            'is_active' => true,
            'is_published' => true,
        ]);

        StockLevel::create(['team_id' => $team->id, 'warehouse_id' => $warehouse->id, 'product_id' => $prodA->id, 'quantity' => 20]);
        StockLevel::create(['team_id' => $team->id, 'warehouse_id' => $warehouse->id, 'product_id' => $prodB->id, 'quantity' => 20]);

        return compact('team', 'warehouse', 'catA', 'catB', 'brand', 'prodA', 'prodB');
    }

    public function test_scheduled_coupon_rejects_before_starts_at(): void
    {
        $s = $this->seedStore();
        Coupon::create([
            'team_id' => $s['team']->id,
            'code' => 'FUTURE10',
            'type' => 'percent',
            'value' => 10,
            'starts_at' => now()->addDays(2),
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/store/coupons/validate', [
            'code' => 'FUTURE10',
            'subtotal' => 1000,
        ])->assertStatus(422)->assertJson(['valid' => false]);
    }

    public function test_free_shipping_first_order_and_per_customer_limit(): void
    {
        $s = $this->seedStore();
        Coupon::create([
            'team_id' => $s['team']->id,
            'code' => 'WELCOME',
            'type' => 'fixed',
            'value' => 100,
            'first_order_only' => true,
            'free_shipping' => true,
            'per_customer_limit' => 1,
            'is_active' => true,
        ]);

        // First order succeeds with free shipping
        $this->postJson('/api/v1/store/orders', [
            'customer_name' => 'Rahim',
            'customer_phone' => '01711110001',
            'shipping_address' => ['street' => 'Road 1', 'city' => 'Dhaka'],
            'payment_gateway' => 'cod',
            'shipping_zone' => 'inside',
            'coupon_code' => 'WELCOME',
            'items' => [['product_id' => $s['prodA']->id, 'quantity' => 1]],
        ])->assertStatus(201)->assertJson([
            'discount_amount' => 100.0,
            'shipping_cost' => 0.0,
            'total_amount' => 900.0,
        ]);

        // Second order with same phone is rejected
        $this->postJson('/api/v1/store/orders', [
            'customer_name' => 'Rahim',
            'customer_phone' => '01711110001',
            'shipping_address' => ['street' => 'Road 1', 'city' => 'Dhaka'],
            'payment_gateway' => 'cod',
            'shipping_zone' => 'inside',
            'coupon_code' => 'WELCOME',
            'items' => [['product_id' => $s['prodA']->id, 'quantity' => 1]],
        ])->assertStatus(422);
    }

    public function test_category_restricted_coupon_discounts_only_matching_items(): void
    {
        $s = $this->seedStore();
        Coupon::create([
            'team_id' => $s['team']->id,
            'code' => 'AUDIO10',
            'type' => 'percent',
            'value' => 10,
            'applicable_category_ids' => [$s['catA']->id],
            'is_active' => true,
        ]);

        // Non-matching item rejected
        $this->postJson('/api/v1/store/coupons/validate', [
            'code' => 'AUDIO10',
            'subtotal' => 200,
            'items' => [['product_id' => $s['prodB']->id, 'quantity' => 1, 'subtotal' => 200]],
        ])->assertStatus(422);

        // Mixed cart discounts only Audio item (10% of 1000 = 100, not 120)
        $this->postJson('/api/v1/store/coupons/validate', [
            'code' => 'AUDIO10',
            'subtotal' => 1200,
            'items' => [
                ['product_id' => $s['prodA']->id, 'quantity' => 1, 'subtotal' => 1000],
                ['product_id' => $s['prodB']->id, 'quantity' => 1, 'subtotal' => 200],
            ],
        ])->assertOk()->assertJson([
            'valid' => true,
            'discount_amount' => 100.0,
        ]);
    }
}
