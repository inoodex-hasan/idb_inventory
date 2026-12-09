<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockLevel;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedStorefront(): array
    {
        $owner = User::factory()->create();
        $team = $owner->ownedTeams()->create([
            'name' => 'Test Store',
            'personal_team' => false,
        ]);
        $owner->update(['current_team_id' => $team->id]);

        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main Warehouse',
            'code' => 'WH-MAIN',
            'is_active' => true,
        ]);

        $category = ProductCategory::create([
            'team_id' => $team->id,
            'name' => 'Webcams',
            'slug' => 'webcams',
            'is_active' => true,
        ]);

        $brand = Brand::create([
            'team_id' => $team->id,
            'name' => 'EMEET',
            'slug' => 'emeet',
            'is_active' => true,
        ]);

        $product = Product::create([
            'team_id' => $team->id,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'EMEET Pixy PTZ',
            'slug' => 'emeet-pixy-ptz',
            'sku' => 'EM-PIXY-01',
            'unit_price' => 15000,
            'offer_percent' => 10,
            'cost_price' => 10000,
            'is_active' => true,
            'is_published' => true,
            'featured' => true,
            'specifications' => [['label' => 'Resolution', 'value' => '4K']],
            'features' => ['Dual-camera PTZ'],
            'gallery_images' => ['/storage/products/pixy-1.webp'],
        ]);

        StockLevel::create([
            'team_id' => $team->id,
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 5,
        ]);

        return compact('team', 'warehouse', 'category', 'brand', 'product');
    }

    public function test_public_catalog_endpoints_return_published_products_with_stock(): void
    {
        $data = $this->seedStorefront();

        $this->getJson('/api/store/products')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'emeet-pixy-ptz')
            ->assertJsonPath('data.0.stock', 5);

        $this->getJson('/api/store/products/emeet-pixy-ptz')
            ->assertOk()
            ->assertJsonPath('name', 'EMEET Pixy PTZ')
            ->assertJsonPath('offer_percent', 10)
            ->assertJsonPath('specifications.0.label', 'Resolution');

        $this->getJson('/api/store/categories')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Webcams');

        $this->getJson('/api/store/brands')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'EMEET');
    }

    public function test_checkout_and_order_tracking_work_for_cod(): void
    {
        $data = $this->seedStorefront();

        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'Test Buyer',
            'customer_phone' => '01700000000',
            'customer_email' => 'buyer@example.com',
            'shipping_address' => [
                'street' => 'House 10, Road 5',
                'city' => 'Dhaka',
                'postal_code' => '1207',
            ],
            'payment_gateway' => 'cod',
            'items' => [
                [
                    'product_id' => $data['product']->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('payment_gateway', 'cod')
            ->assertJsonPath('total_amount', 27000); // 15000 * 0.9 * 2

        $trackingCode = $response->json('order_tracking_code');

        $this->getJson("/api/store/orders/track/{$trackingCode}")
            ->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('order_tracking_code', $trackingCode);
    }

    public function test_customer_can_register_login_and_fetch_orders(): void
    {
        $this->seedStorefront();

        $reg = $this->postJson('/api/store/auth/register', [
            'name' => 'Store Customer',
            'email' => 'customer@utshop.test',
            'phone' => '01800000000',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $reg->assertCreated()->assertJsonStructure(['user', 'token']);
        $token = $reg->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/store/account/orders')
            ->assertOk();
    }
}
