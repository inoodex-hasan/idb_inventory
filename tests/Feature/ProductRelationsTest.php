<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_related_products_returns_manual_and_falls_back_to_same_category(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $teamId = $owner->currentTeam->id;
        $cat = ProductCategory::create(['team_id' => $teamId, 'name' => 'Gadgets', 'slug' => 'gadgets']);

        $main = Product::create(['team_id' => $teamId, 'category_id' => $cat->id, 'name' => 'Main', 'slug' => 'main', 'sku' => 'M-1', 'unit' => 'pcs', 'cost_price' => 100, 'unit_price' => 200, 'is_active' => true, 'is_published' => true]);
        $manual = Product::create(['team_id' => $teamId, 'name' => 'Manual Pick', 'slug' => 'manual-pick', 'sku' => 'MP-1', 'unit' => 'pcs', 'cost_price' => 100, 'unit_price' => 300, 'is_active' => true, 'is_published' => true]);
        $sameCat = Product::create(['team_id' => $teamId, 'category_id' => $cat->id, 'name' => 'Same Cat', 'slug' => 'same-cat', 'sku' => 'SC-1', 'unit' => 'pcs', 'cost_price' => 100, 'unit_price' => 250, 'is_active' => true, 'is_published' => true]);
        $draft = Product::create(['team_id' => $teamId, 'category_id' => $cat->id, 'name' => 'Unpublished', 'slug' => 'unpub', 'sku' => 'UP-1', 'unit' => 'pcs', 'cost_price' => 100, 'unit_price' => 250, 'is_active' => true, 'is_published' => false]);

        DB::table('product_relations')->insert([
            'team_id' => $teamId,
            'product_id' => $main->id,
            'related_product_id' => $manual->id,
            'type' => 'related',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = $this->getJson('/api/v1/store/products/main/related?limit=4')->assertOk();
        $ids = collect($res->json('data'))->pluck('id')->all();

        $this->assertSame([$manual->id, $sameCat->id], $ids);
        $this->assertNotContains($draft->id, $ids);
        $this->assertSame(1, $res->json('meta.manual_count'));
        $this->assertSame(1, $res->json('meta.fallback_count'));
    }

    public function test_upsell_products_does_not_fallback(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $teamId = $owner->currentTeam->id;
        $cat = ProductCategory::create(['team_id' => $teamId, 'name' => 'Audio', 'slug' => 'audio']);

        $main = Product::create(['team_id' => $teamId, 'category_id' => $cat->id, 'name' => 'Main', 'slug' => 'main-a', 'sku' => 'MA-1', 'unit' => 'pcs', 'cost_price' => 100, 'unit_price' => 200, 'is_active' => true, 'is_published' => true]);
        Product::create(['team_id' => $teamId, 'category_id' => $cat->id, 'name' => 'Other', 'slug' => 'other-a', 'sku' => 'OA-1', 'unit' => 'pcs', 'cost_price' => 100, 'unit_price' => 500, 'is_active' => true, 'is_published' => true]);

        $this->getJson('/api/v1/store/products/main-a/related?type=upsell')
            ->assertOk()
            ->assertJson(['data' => [], 'meta' => ['type' => 'upsell', 'total' => 0, 'manual_count' => 0, 'fallback_count' => 0]]);
    }
}
