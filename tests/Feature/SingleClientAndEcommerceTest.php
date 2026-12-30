<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SingleClientAndEcommerceTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;
    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->team = Team::forceCreate([
            'user_id' => $this->owner->id,
            'name' => 'Test Company',
            'personal_team' => false,
            'currency_code' => 'BDT',
            'currency_symbol' => '৳',
            'status' => 'active',
        ]);
        $this->owner->forceFill(['current_team_id' => $this->team->id])->save();
        $this->team->users()->attach($this->owner->id, ['role' => 'owner']);

        Warehouse::create([
            'team_id' => $this->team->id,
            'name' => 'Main Store',
            'code' => 'MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);

        Permission::firstOrCreate(['name' => 'manage-orders', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage-products', 'guard_name' => 'web']);
    }

    public function test_ecommerce_admin_routes_require_authorization(): void
    {
        $viewer = User::factory()->create(['current_team_id' => $this->team->id]);
        $this->team->users()->attach($viewer->id, ['role' => 'viewer']);

        $this->actingAs($viewer)->get(route('ecommerce.orders.index'))->assertStatus(403);
        $this->actingAs($viewer)->get(route('ecommerce.catalog.index'))->assertStatus(403);
        $this->actingAs($viewer)->get(route('ecommerce.settings.index'))->assertStatus(403);

        $this->actingAs($this->owner)->get(route('ecommerce.orders.index'))->assertStatus(200);
        $this->actingAs($this->owner)->get(route('ecommerce.catalog.index'))->assertStatus(200);
        $this->actingAs($this->owner)->get(route('ecommerce.settings.index'))->assertStatus(200);
    }

    public function test_owner_can_create_update_and_delete_custom_role(): void
    {
        $this->actingAs($this->owner)->post(route('settings.team.roles.store'), [
            'name' => 'Cashier',
            'permissions' => ['manage-orders'],
        ])->assertRedirect();

        $role = Role::where('team_id', $this->team->id)->where('name', 'cashier')->first();
        $this->assertNotNull($role);
        $this->assertTrue($role->hasPermissionTo('manage-orders'));

        $this->actingAs($this->owner)->put(route('settings.team.roles.update', $role->id), [
            'name' => 'Senior Cashier',
            'permissions' => ['manage-orders', 'manage-products'],
        ])->assertRedirect();

        $role->refresh();
        $this->assertEquals('senior-cashier', $role->name);
        $this->assertTrue($role->hasPermissionTo('manage-products'));

        $this->actingAs($this->owner)->delete(route('settings.team.roles.destroy', $role->id))->assertRedirect();
        $this->assertNull(Role::find($role->id));
    }

    public function test_image_service_converts_upload_to_webp(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('test.png', 100, 100);

        $path = app(ImageService::class)->storeAsWebp($file, 'products/1');

        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_image_service_scales_down_large_images_before_encoding(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('huge.png', 2400, 1200);

        $path = app(ImageService::class)->storeAsWebp($file, 'brands/1');

        Storage::disk('public')->assertExists($path);
        $size = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertNotFalse($size);
        $this->assertLessThanOrEqual(1600, $size[0]);
        $this->assertLessThanOrEqual(1600, $size[1]);
    }
}
