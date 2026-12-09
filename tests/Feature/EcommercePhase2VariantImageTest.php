<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EcommercePhase2VariantImageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Team $team;
    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->withPersonalTeam()->create();
        $this->team = $this->user->currentTeam;
        $this->user->current_team_id = $this->team->id;
        $this->user->save();

        $this->warehouse = Warehouse::create([
            'team_id' => $this->team->id,
            'name' => 'Main Warehouse Hub',
            'code' => 'WH-MAIN',
            'address' => 'Dhaka Central Hub',
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Hoodie',
            'sku' => 'HOODIE-' . uniqid(),
            'unit' => 'pcs',
            'cost_price' => 500,
            'selling_price' => 950,
            'reorder_level' => 5,
            'reorder_quantity' => 10,
            'has_variants' => true,
            'variants' => [
                [
                    'name' => 'Red / M',
                    'sku' => 'HOODIE-RED-M',
                    'attributes' => ['Color' => 'Red', 'Size' => 'M'],
                    'cost_price' => 500,
                    'selling_price' => 950,
                    'is_active' => true,
                ],
                [
                    'name' => 'Blue / L',
                    'sku' => 'HOODIE-BLU-L',
                    'attributes' => ['Color' => 'Blue', 'Size' => 'L'],
                    'cost_price' => 520,
                    'selling_price' => 980,
                    'is_active' => true,
                ],
            ],
        ], $overrides);
    }

    public function test_store_converts_per_variant_images_to_webp(): void
    {
        Storage::fake('public');

        $payload = $this->basePayload([
            'variant_images' => [
                0 => UploadedFile::fake()->image('red.png', 600, 600),
                1 => UploadedFile::fake()->image('blue.png', 600, 600),
            ],
        ]);

        $response = $this->actingAs($this->user)->post(route('products.store'), $payload);

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHasNoErrors();

        $product = Product::where('sku', $payload['sku'])->first();
        $this->assertNotNull($product);

        $variants = $product->variants()->orderBy('sku')->get();
        $this->assertCount(2, $variants);

        foreach ($variants as $variant) {
            $this->assertNotNull($variant->image, "Variant {$variant->sku} should have an image.");
            $this->assertStringStartsWith("products/{$this->team->id}/variants/", $variant->image);
            $this->assertStringEndsWith('.webp', $variant->image);
            Storage::disk('public')->assertExists($variant->image);
        }

        $this->assertNotEquals($variants[0]->image, $variants[1]->image);
        $this->assertEquals('/storage/' . $variants[0]->image, $variants[0]->image_url);
    }

    public function test_store_leaves_variant_image_null_when_no_file_uploaded(): void
    {
        Storage::fake('public');

        $payload = $this->basePayload();

        $response = $this->actingAs($this->user)->post(route('products.store'), $payload);

        $response->assertSessionHasNoErrors();

        $product = Product::where('sku', $payload['sku'])->first();
        foreach ($product->variants as $variant) {
            $this->assertNull($variant->image);
        }
    }

    public function test_store_rejects_non_image_variant_upload(): void
    {
        Storage::fake('public');

        $payload = $this->basePayload([
            'variant_images' => [
                0 => UploadedFile::fake()->create('not-an-image.pdf', 200),
            ],
        ]);

        $response = $this->actingAs($this->user)->post(route('products.store'), $payload);

        $response->assertSessionHasErrors('variant_images.0');
        $this->assertNull(Product::where('sku', $payload['sku'])->first());
    }

    public function test_update_replaces_variant_image_and_deletes_old_file(): void
    {
        Storage::fake('public');

        $payload = $this->basePayload([
            'variant_images' => [
                0 => UploadedFile::fake()->image('original.png', 400, 400),
            ],
        ]);

        $this->actingAs($this->user)
            ->post(route('products.store'), $payload)
            ->assertSessionHasNoErrors();

        $product = Product::where('sku', $payload['sku'])->first();
        $variant = $product->variants()->where('sku', 'HOODIE-RED-M')->first();
        $this->assertNotNull($variant->image);

        $oldImage = $variant->image;
        Storage::disk('public')->assertExists($oldImage);

        $updatePayload = [
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'cost_price' => $product->cost_price,
            'selling_price' => $product->unit_price,
            'reorder_level' => $product->reorder_level,
            'reorder_quantity' => $product->reorder_quantity,
            'has_variants' => true,
            'variants' => [
                [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'attributes' => $variant->attributes,
                    'cost_price' => $variant->cost_price,
                    'selling_price' => $variant->unit_price,
                    'is_active' => true,
                ],
            ],
            'variant_images' => [
                0 => UploadedFile::fake()->image('replacement.jpg', 500, 500),
            ],
        ];

        $response = $this->actingAs($this->user)
            ->post(route('products.update.post', $product->id), $updatePayload);

        $response->assertSessionHasNoErrors();

        $variant->refresh();
        $this->assertNotNull($variant->image);
        $this->assertNotEquals($oldImage, $variant->image);
        $this->assertStringStartsWith("products/{$this->team->id}/variants/", $variant->image);
        $this->assertStringEndsWith('.webp', $variant->image);

        Storage::disk('public')->assertExists($variant->image);
        Storage::disk('public')->assertMissing($oldImage);
    }

    public function test_update_keeps_existing_variant_image_when_no_new_file_uploaded(): void
    {
        Storage::fake('public');

        $payload = $this->basePayload([
            'variant_images' => [
                1 => UploadedFile::fake()->image('blue-original.png', 400, 400),
            ],
        ]);

        $this->actingAs($this->user)
            ->post(route('products.store'), $payload)
            ->assertSessionHasNoErrors();

        $product = Product::where('sku', $payload['sku'])->first();
        $variant = $product->variants()->where('sku', 'HOODIE-BLU-L')->first();
        $oldImage = $variant->image;
        $this->assertNotNull($oldImage);

        $updatePayload = [
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'cost_price' => $product->cost_price,
            'selling_price' => $product->unit_price,
            'reorder_level' => $product->reorder_level,
            'reorder_quantity' => $product->reorder_quantity,
            'has_variants' => true,
            'variants' => [
                [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'attributes' => $variant->attributes,
                    'cost_price' => $variant->cost_price,
                    'selling_price' => $variant->unit_price,
                    'is_active' => true,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)
            ->post(route('products.update.post', $product->id), $updatePayload);

        $response->assertSessionHasNoErrors();

        $variant->refresh();
        $this->assertEquals($oldImage, $variant->image);
        Storage::disk('public')->assertExists($oldImage);
    }

    public function test_update_can_add_image_to_previously_imageless_variant(): void
    {
        Storage::fake('public');

        $payload = $this->basePayload();

        $this->actingAs($this->user)
            ->post(route('products.store'), $payload)
            ->assertSessionHasNoErrors();

        $product = Product::where('sku', $payload['sku'])->first();
        $variant = $product->variants()->where('sku', 'HOODIE-RED-M')->first();
        $this->assertNull($variant->image);

        $updatePayload = [
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'cost_price' => $product->cost_price,
            'selling_price' => $product->unit_price,
            'reorder_level' => $product->reorder_level,
            'reorder_quantity' => $product->reorder_quantity,
            'has_variants' => true,
            'variants' => [
                [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'attributes' => $variant->attributes,
                    'cost_price' => $variant->cost_price,
                    'selling_price' => $variant->unit_price,
                    'is_active' => true,
                ],
            ],
            'variant_images' => [
                0 => UploadedFile::fake()->image('late-add.png', 300, 300),
            ],
        ];

        $response = $this->actingAs($this->user)
            ->post(route('products.update.post', $product->id), $updatePayload);

        $response->assertSessionHasNoErrors();

        $variant->refresh();
        $this->assertNotNull($variant->image);
        $this->assertStringEndsWith('.webp', $variant->image);
        Storage::disk('public')->assertExists($variant->image);
    }
}
