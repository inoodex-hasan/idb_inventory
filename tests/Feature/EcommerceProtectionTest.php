<?php

namespace Tests\Feature;

use App\Models\BlockedCustomer;
use App\Models\IncompleteCheckout;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EcommerceProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function seedStorefrontProduct(): array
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
            'name' => 'Honey',
            'slug' => 'honey',
        ]);
        $product = Product::create([
            'team_id' => $team->id,
            'category_id' => $category->id,
            'name' => 'Wild Honey',
            'slug' => 'wild-honey',
            'sku' => 'HNY-001',
            'unit_price' => 500,
            'cost_price' => 300,
            'is_active' => true,
            'is_published' => true,
        ]);
        StockLevel::create([
            'team_id' => $team->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 20,
        ]);

        return [$user, $team, $product];
    }

    public function test_checkout_draft_endpoint_saves_incomplete_checkout(): void
    {
        [$user, $team, $product] = $this->seedStorefrontProduct();

        $this->postJson('/api/v1/store/checkout-draft', [
            'customer_name' => 'Rahim',
            'customer_phone' => '01711112222',
        ])->assertStatus(422)->assertJsonValidationErrors(['session_key']);

        $response = $this->postJson('/api/v1/store/checkout-draft', [
            'session_key' => 'sess-abc-123',
            'customer_name' => 'Rahim',
            'customer_phone' => '01711112222',
            'cart_total' => 500,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $response->assertOk()->assertJson(['status' => 'saved']);
        $this->assertDatabaseHas('incomplete_checkouts', [
            'team_id' => $team->id,
            'session_key' => 'sess-abc-123',
            'customer_phone' => '01711112222',
            'status' => 'pending',
        ]);

        // Unpublished / cross-tenant product_id must be rejected
        $otherOwner = User::factory()->withPersonalTeam()->create();
        $foreignProduct = Product::create([
            'team_id' => $otherOwner->currentTeam->id,
            'name' => 'Foreign Store Item',
            'sku' => 'FOR-DRAFT-1',
            'unit' => 'pcs',
            'cost_price' => 50,
            'unit_price' => 100,
            'is_active' => true,
            'is_published' => true,
        ]);

        $this->postJson('/api/v1/store/checkout-draft', [
            'session_key' => 'sess-abc-123',
            'customer_phone' => '01711112222',
            'items' => [['product_id' => $foreignProduct->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.product_id']);
    }

    public function test_blocked_customer_cannot_place_order(): void
    {
        [$user, $team, $product] = $this->seedStorefrontProduct();

        BlockedCustomer::create([
            'team_id' => $team->id,
            'phone' => '01799998888',
            'reason' => 'Fake COD',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/store/orders', [
            'customer_name' => 'Blocked User',
            'customer_phone' => '01799998888',
            'shipping_address' => ['street' => 'Road 1', 'city' => 'Dhaka'],
            'payment_gateway' => 'cod',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $response->assertStatus(422);
    }

    public function test_checkout_guard_blocks_duplicate_order_from_same_phone(): void
    {
        [$user, $team, $product] = $this->seedStorefrontProduct();

        $payload = [
            'customer_name' => 'Karim',
            'customer_phone' => '01755556666',
            'shipping_address' => ['street' => 'Road 2', 'city' => 'Dhaka'],
            'payment_gateway' => 'cod',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ];

        $this->postJson('/api/v1/store/orders', $payload)->assertCreated();
        $this->postJson('/api/v1/store/orders', $payload)->assertStatus(422);
    }

    public function test_admin_can_manage_blocked_customers_and_incomplete_checkouts(): void
    {
        [$user, $team] = $this->seedStorefrontProduct();

        $this->actingAs($user)
            ->post('/ecommerce/blocked-customers', [
                'phone' => '01812345678',
                'reason' => 'Repeated returns',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('blocked_customers', [
            'team_id' => $team->id,
            'phone' => '01812345678',
            'is_active' => true,
        ]);

        $draft = IncompleteCheckout::create([
            'team_id' => $team->id,
            'customer_phone' => '01911112222',
            'cart_total' => 1200,
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->post("/ecommerce/incomplete-checkouts/{$draft->id}/status", [
                'status' => 'contacted',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('incomplete_checkouts', [
            'id' => $draft->id,
            'status' => 'contacted',
        ]);
    }
}
