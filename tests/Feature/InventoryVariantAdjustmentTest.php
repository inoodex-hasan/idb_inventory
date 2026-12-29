<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryVariantAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_adjust_requires_variant_for_variant_product_and_updates_exact_variant(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $teamId = $owner->currentTeam->id;

        $warehouse = Warehouse::create([
            'team_id' => $teamId,
            'name' => 'Main Store',
            'code' => 'WH-1',
            'is_default' => true,
            'is_active' => true,
        ]);

        $product = Product::create([
            'team_id' => $teamId,
            'name' => 'T-Shirt',
            'slug' => 't-shirt',
            'sku' => 'TS-1',
            'unit' => 'pcs',
            'cost_price' => 300,
            'unit_price' => 500,
            'has_variants' => true,
            'is_active' => true,
        ]);

        $red = ProductVariant::create([
            'team_id' => $teamId,
            'product_id' => $product->id,
            'name' => 'Red',
            'sku' => 'TS-1-RED',
            'cost_price' => 300,
            'unit_price' => 500,
            'is_active' => true,
        ]);

        $yellow = ProductVariant::create([
            'team_id' => $teamId,
            'product_id' => $product->id,
            'name' => 'Yellow',
            'sku' => 'TS-1-YLW',
            'cost_price' => 300,
            'unit_price' => 500,
            'is_active' => true,
        ]);

        StockLevel::create(['team_id' => $teamId, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'product_variant_id' => $red->id, 'quantity' => 1]);
        StockLevel::create(['team_id' => $teamId, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'product_variant_id' => $yellow->id, 'quantity' => 0]);

        // Missing variant must fail validation
        $this->actingAs($owner)
            ->post(route('inventory.adjust'), [
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'new_quantity' => 1,
                'reason' => 'Restock',
            ])
            ->assertSessionHasErrors('product_variant_id');

        // Adjusting Yellow updates Yellow specifically (no orphan NULL row created)
        $this->actingAs($owner)
            ->post(route('inventory.adjust'), [
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'product_variant_id' => $yellow->id,
                'new_quantity' => 1,
                'reason' => 'Restock Yellow',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stock_levels', [
            'product_id' => $product->id,
            'product_variant_id' => $yellow->id,
            'quantity' => 1,
        ]);

        $this->assertDatabaseMissing('stock_levels', [
            'product_id' => $product->id,
            'product_variant_id' => null,
        ]);
    }
}
