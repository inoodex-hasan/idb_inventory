<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SerialService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarrantyManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createContext(): array
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main Warehouse',
            'code' => 'WH-MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'team_id' => $team->id,
            'name' => 'Rahim',
            'phone' => '01700000000',
            'is_active' => true,
        ]);

        $product = Product::create([
            'team_id' => $team->id,
            'name' => 'Phone X',
            'sku' => 'PHN-X',
            'unit' => 'pcs',
            'cost_price' => 1000,
            'selling_price' => 1500,
            'is_serialized' => true,
            'warranty_days' => 365,
            'is_active' => true,
        ]);

        $varA = ProductVariant::create([
            'team_id' => $team->id,
            'product_id' => $product->id,
            'name' => 'Black',
            'sku' => 'PHN-X-BLK',
        ]);

        $varB = ProductVariant::create([
            'team_id' => $team->id,
            'product_id' => $product->id,
            'name' => 'White',
            'sku' => 'PHN-X-WHT',
        ]);

        StockLevel::create([
            'team_id' => $team->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'product_variant_id' => $varA->id,
            'quantity' => 2,
            'reserved_quantity' => 0,
        ]);

        StockLevel::create([
            'team_id' => $team->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'product_variant_id' => $varB->id,
            'quantity' => 2,
            'reserved_quantity' => 0,
        ]);

        $order = SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'SO-WRN-1',
            'order_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'paid',
            'subtotal' => 1500,
            'total_amount' => 1500,
            'paid_amount' => 1500,
            'due_amount' => 0,
        ]);

        return compact('owner', 'team', 'warehouse', 'customer', 'product', 'varA', 'varB', 'order');
    }

    public function test_replacement_filters_variant_and_logs_stock_movement(): void
    {
        $ctx = $this->createContext();

        $sold = ProductSerial::create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'product_variant_id' => $ctx['varA']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'serial_number' => 'SN-SOLD-A',
            'status' => 'sold',
            'customer_id' => $ctx['customer']->id,
            'sales_order_id' => $ctx['order']->id,
            'sold_at' => now(),
            'warranty_days' => 30,
            'warranty_expires_at' => Carbon::today()->addDays(20),
        ]);

        $repA = ProductSerial::create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'product_variant_id' => $ctx['varA']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'serial_number' => 'SN-REP-A',
            'status' => 'in_stock',
        ]);

        ProductSerial::create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'product_variant_id' => $ctx['varB']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'serial_number' => 'SN-REP-B',
            'status' => 'in_stock',
        ]);

        // availableReplacements filters to variant A only
        $res = $this->actingAs($ctx['owner'])
            ->getJson(route('warranties.available-replacements', $ctx['product']->id) . '?variant_id=' . $ctx['varA']->id);
        $res->assertOk()->assertJsonCount(1, 'serials')->assertJsonPath('serials.0.serial_number', 'SN-REP-A');

        // Claim instant replacement with SN-REP-A
        $this->actingAs($ctx['owner'])->post(route('warranties.claim', $sold->id), [
            'claim_type' => 'replace',
            'replacement_serial_id' => $repA->id,
            'reason' => 'Screen dead',
        ])->assertSessionHas('success');

        $this->assertSame('defective', $sold->fresh()->status);
        $this->assertSame('sold', $repA->fresh()->status);

        // Variant A decremented to 1, Variant B untouched at 2
        $this->assertEquals(1, (float) StockLevel::where('product_variant_id', $ctx['varA']->id)->value('quantity'));
        $this->assertEquals(2, (float) StockLevel::where('product_variant_id', $ctx['varB']->id)->value('quantity'));

        // StockMovement ledger entry created
        $this->assertTrue(StockMovement::where('team_id', $ctx['team']->id)
            ->where('product_variant_id', $ctx['varA']->id)
            ->where('type', 'out')
            ->where('reference_type', ProductSerial::class)
            ->where('reference_id', $repA->id)
            ->exists());
    }

    public function test_marking_in_stock_serial_defective_decrements_stock_and_logs_movement(): void
    {
        $ctx = $this->createContext();

        $sn = ProductSerial::create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'product_variant_id' => $ctx['varA']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'serial_number' => 'SN-BAD-A',
            'status' => 'in_stock',
        ]);

        $this->actingAs($ctx['owner'])->post(route('warranties.defective', $sn->id), [
            'reason' => 'Water damage in depot',
        ])->assertSessionHas('success');

        $this->assertSame('defective', $sn->fresh()->status);
        $this->assertEquals(1, (float) StockLevel::where('product_variant_id', $ctx['varA']->id)->value('quantity'));
        $this->assertTrue(StockMovement::where('reference_type', ProductSerial::class)->where('reference_id', $sn->id)->exists());
    }

    public function test_expired_warranty_blocked_unless_overridden_and_same_day_is_active(): void
    {
        $ctx = $this->createContext();

        $expired = ProductSerial::create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'product_variant_id' => $ctx['varA']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'serial_number' => 'SN-EXP',
            'status' => 'sold',
            'customer_id' => $ctx['customer']->id,
            'sales_order_id' => $ctx['order']->id,
            'warranty_expires_at' => Carbon::yesterday(),
        ]);

        $todayExpiry = ProductSerial::create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'product_variant_id' => $ctx['varA']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'serial_number' => 'SN-TODAY',
            'status' => 'sold',
            'customer_id' => $ctx['customer']->id,
            'sales_order_id' => $ctx['order']->id,
            'warranty_expires_at' => Carbon::today(),
        ]);

        // Same-day expiry counted as active
        $this->actingAs($ctx['owner'])
            ->get(route('warranties.index', ['status' => 'active']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('metrics.active_warranties', 1)
                ->has('serials.data', 1)
            );

        // Expired blocked without override
        $this->actingAs($ctx['owner'])->post(route('warranties.claim', $expired->id), [
            'claim_type' => 'repair',
            'reason' => 'Won’t turn on',
        ])->assertSessionHas('error');
        $this->assertSame('sold', $expired->fresh()->status);

        // Allowed with override
        $this->actingAs($ctx['owner'])->post(route('warranties.claim', $expired->id), [
            'claim_type' => 'repair',
            'reason' => 'Goodwill repair',
            'allow_expired' => true,
        ])->assertSessionHas('success');
        $this->assertSame('defective', $expired->fresh()->status);
    }

    public function test_cancelled_sale_does_not_revive_defective_serial(): void
    {
        $ctx = $this->createContext();

        $defective = ProductSerial::create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'serial_number' => 'SN-DEF',
            'status' => 'defective',
            'sales_order_id' => $ctx['order']->id,
        ]);

        $sold = ProductSerial::create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'serial_number' => 'SN-SOLD',
            'status' => 'sold',
            'sales_order_id' => $ctx['order']->id,
        ]);

        app(SerialService::class)->releaseSerialsForCancelledSale($ctx['order']);

        $this->assertSame('defective', $defective->fresh()->status);
        $this->assertSame('in_stock', $sold->fresh()->status);
    }
}
