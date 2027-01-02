<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerPageSelectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_per_page_supports_options_all_and_safe_fallback(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        for ($i = 1; $i <= 25; $i++) {
            Product::create([
                'team_id' => $team->id,
                'name' => "Item {$i}",
                'sku' => "ITM-{$i}",
                'unit' => 'pcs',
                'cost_price' => 10,
                'unit_price' => 20,
                'is_active' => true,
            ]);
        }

        // Default: 15
        $this->actingAs($owner)
            ->get(route('products.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.per_page', '15')
                ->has('products.data', 15)
            );

        // 50 returns all 25
        $this->actingAs($owner)
            ->get(route('products.index', ['per_page' => '50']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.per_page', '50')
                ->has('products.data', 25)
            );

        // all returns all 25 and preserves paginator shape
        $this->actingAs($owner)
            ->get(route('products.index', ['per_page' => 'all']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.per_page', 'all')
                ->has('products.data', 25)
                ->where('products.total', 25)
            );

        // Invalid value falls back safely to 15
        $this->actingAs($owner)
            ->get(route('products.index', ['per_page' => '99999']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.per_page', '15')
                ->has('products.data', 15)
            );
    }
}
