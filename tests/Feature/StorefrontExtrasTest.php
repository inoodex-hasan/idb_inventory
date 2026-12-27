<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductReview;
use App\Models\SiteSetting;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontExtrasTest extends TestCase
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
            'name' => 'Audio',
            'slug' => 'audio',
        ]);
        $product = Product::create([
            'team_id' => $team->id,
            'category_id' => $category->id,
            'name' => 'Studio Headset',
            'slug' => 'studio-headset',
            'sku' => 'AUD-001',
            'unit_price' => 5000,
            'cost_price' => 3000,
            'is_active' => true,
            'is_published' => true,
        ]);
        StockLevel::create([
            'team_id' => $team->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'reserved_quantity' => 0,
        ]);

        return compact('user', 'team', 'warehouse', 'product');
    }

    public function test_reviews_wishlist_and_free_shipping_threshold(): void
    {
        $data = $this->seedStorefront();
        $product = $data['product'];

        // 1. Reviews: submit (pending moderation) + approved visible
        $this->postJson("/api/v1/store/products/{$product->slug}/reviews", [
            'reviewer_name' => 'Arif',
            'rating' => 5,
            'comment' => 'Great sound!',
        ])->assertCreated();

        $this->getJson("/api/v1/store/products/{$product->slug}/reviews")
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        ProductReview::first()->update(['is_approved' => true]);

        $this->getJson("/api/v1/store/products/{$product->slug}/reviews")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.average_rating', 5);

        // 2. Wishlist sync (Sanctum token)
        $token = $data['user']->createToken('storefront')->plainTextToken;
        $headers = ['Authorization' => "Bearer {$token}"];

        $this->withHeaders($headers)
            ->postJson('/api/v1/store/wishlist', ['product_id' => $product->id])
            ->assertCreated();

        $this->withHeaders($headers)
            ->getJson('/api/v1/store/wishlist')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.product_id', $product->id);

        $this->withHeaders($headers)
            ->deleteJson("/api/v1/store/wishlist/{$product->id}")
            ->assertOk();

        $this->withHeaders($headers)
            ->getJson('/api/v1/store/wishlist')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        // 3. Free shipping threshold waives shipping cost
        SiteSetting::set('ecommerce_free_shipping_threshold', '4000');

        $this->getJson('/api/v1/store/settings')
            ->assertOk()
            ->assertJsonPath('free_shipping_threshold', 4000);

        $this->postJson('/api/v1/store/orders', [
            'customer_name' => 'Arif',
            'customer_phone' => '01722334455',
            'shipping_address' => ['street' => 'Road 1', 'city' => 'Dhaka'],
            'payment_gateway' => 'cod',
            'shipping_zone' => 'outside',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated()
            ->assertJsonPath('shipping_cost', 0)
            ->assertJsonPath('total_amount', 5000);

        // 4. Forgot password returns generic 200
        $this->postJson('/api/v1/store/auth/forgot-password', [
            'email' => 'nobody@example.com',
        ])->assertOk();
    }
}
