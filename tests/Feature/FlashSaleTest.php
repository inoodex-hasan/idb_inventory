<?php

namespace Tests\Feature;

use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlashSaleTest extends TestCase
{
    use RefreshDatabase;

    private function seedProduct(): array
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

        $product = Product::create([
            'team_id' => $team->id,
            'name' => 'Flash Keyboard',
            'slug' => 'flash-keyboard',
            'sku' => 'FK-1',
            'unit' => 'pcs',
            'cost_price' => 500,
            'unit_price' => 1000,
            'is_active' => true,
            'is_published' => true,
        ]);
        StockLevel::create([
            'team_id' => $team->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);

        return compact('team', 'warehouse', 'product');
    }

    public function test_active_flash_sale_shows_in_api_and_applies_at_checkout(): void
    {
        $s = $this->seedProduct();

        $live = FlashSale::create([
            'team_id' => $s['team']->id,
            'title' => 'Weekend Deal',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'priority' => 10,
            'is_active' => true,
        ]);
        $item = FlashSaleItem::create([
            'flash_sale_id' => $live->id,
            'product_id' => $s['product']->id,
            'discount_type' => 'fixed',
            'discount_value' => 250,
            'max_qty' => 2,
            'sold_qty' => 0,
        ]);

        // Future sale must not appear
        FlashSale::create([
            'team_id' => $s['team']->id,
            'title' => 'Next Month',
            'starts_at' => now()->addDays(10),
            'ends_at' => now()->addDays(11),
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/store/flash-sales')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Weekend Deal')
            ->assertJsonPath('data.0.products.0.sale_price', 750);

        $this->getJson('/api/v1/store/products/flash-keyboard')
            ->assertOk()
            ->assertJsonPath('flash_sale.sale_price', 750);

        // Order qty 2 uses flash price (2 * 750 = 1500 + 60 shipping = 1560) and exhausts max_qty
        $this->postJson('/api/v1/store/orders', [
            'customer_name' => 'Karim',
            'customer_phone' => '01722223333',
            'shipping_address' => ['street' => 'Road 2', 'city' => 'Dhaka'],
            'payment_gateway' => 'cod',
            'shipping_zone' => 'inside',
            'items' => [['product_id' => $s['product']->id, 'quantity' => 2]],
        ])->assertStatus(201)->assertJson([
            'subtotal' => 1500.0,
            'shipping_cost' => 60.0,
            'total_amount' => 1560.0,
        ]);

        $this->assertSame(2, $item->fresh()->sold_qty);

        // Subsequent order reverts to base price (1000 + 60 = 1060)
        $this->postJson('/api/v1/store/orders', [
            'customer_name' => 'Salma',
            'customer_phone' => '01733334444',
            'shipping_address' => ['street' => 'Road 3', 'city' => 'Dhaka'],
            'payment_gateway' => 'cod',
            'shipping_zone' => 'inside',
            'items' => [['product_id' => $s['product']->id, 'quantity' => 1]],
        ])->assertStatus(201)->assertJson([
            'subtotal' => 1000.0,
            'total_amount' => 1060.0,
        ]);
    }
}
