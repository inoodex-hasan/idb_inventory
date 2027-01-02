<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductBulkPublishTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_page_filters_by_published_status(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        Product::create([
            'team_id' => $team->id,
            'name' => 'Published Item',
            'sku' => 'PUB-1',
            'unit' => 'pcs',
            'cost_price' => 100,
            'unit_price' => 150,
            'is_active' => true,
            'is_published' => true,
            'slug' => 'published-item',
        ]);

        Product::create([
            'team_id' => $team->id,
            'name' => 'Hidden Item',
            'sku' => 'HID-1',
            'unit' => 'pcs',
            'cost_price' => 100,
            'unit_price' => 150,
            'is_active' => true,
            'is_published' => false,
        ]);

        $this->actingAs($owner)
            ->get(route('products.index', ['published' => 'published']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.published', 'published')
                ->has('products.data', 1)
                ->where('products.data.0.sku', 'PUB-1')
            );

        $this->actingAs($owner)
            ->get(route('products.index', ['published' => 'unpublished']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.published', 'unpublished')
                ->has('products.data', 1)
                ->where('products.data.0.sku', 'HID-1')
            );
    }

    public function test_bulk_publish_and_unpublish_respects_team_scope_and_generates_slugs(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        $otherOwner = User::factory()->withPersonalTeam()->create();
        $otherTeam = $otherOwner->currentTeam;

        $p1 = Product::create([
            'team_id' => $team->id,
            'name' => 'Bulk Alpha',
            'sku' => 'BLK-1',
            'unit' => 'pcs',
            'cost_price' => 50,
            'unit_price' => 100,
            'is_active' => true,
            'is_published' => false,
        ]);

        $p2 = Product::create([
            'team_id' => $team->id,
            'name' => 'Bulk Beta',
            'sku' => 'BLK-2',
            'unit' => 'pcs',
            'cost_price' => 50,
            'unit_price' => 100,
            'is_active' => true,
            'is_published' => false,
            'slug' => 'custom-beta-slug',
        ]);

        $foreign = Product::create([
            'team_id' => $otherTeam->id,
            'name' => 'Foreign Product',
            'sku' => 'FOR-1',
            'unit' => 'pcs',
            'cost_price' => 50,
            'unit_price' => 100,
            'is_active' => true,
            'is_published' => false,
        ]);

        // Bulk publish
        $this->actingAs($owner)
            ->post(route('products.bulk-publish'), [
                'ids' => [$p1->id, $p2->id, $foreign->id],
                'publish' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($p1->fresh()->is_published);
        $this->assertNotEmpty($p1->fresh()->slug);
        $this->assertTrue($p2->fresh()->is_published);
        $this->assertSame('custom-beta-slug', $p2->fresh()->slug);
        $this->assertFalse($foreign->fresh()->is_published);

        // Bulk unpublish
        $this->actingAs($owner)
            ->post(route('products.bulk-publish'), [
                'ids' => [$p1->id, $p2->id],
                'publish' => false,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($p1->fresh()->is_published);
        $this->assertFalse($p2->fresh()->is_published);
    }

    public function test_unauthorized_user_cannot_bulk_publish(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $staff = User::factory()->create(['current_team_id' => $team->id]);
        $team->users()->attach($staff->id, ['role' => 'editor']);

        $product = Product::create([
            'team_id' => $team->id,
            'name' => 'Protected Product',
            'sku' => 'PROT-1',
            'unit' => 'pcs',
            'cost_price' => 50,
            'unit_price' => 100,
            'is_active' => true,
            'is_published' => false,
        ]);

        $this->actingAs($staff)
            ->post(route('products.bulk-publish'), [
                'ids' => [$product->id],
                'publish' => true,
            ])
            ->assertForbidden();

        $this->assertFalse($product->fresh()->is_published);
    }
}
