<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkOrderActionsTest extends TestCase
{
    use RefreshDatabase;

    private function seedOrders(): array
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main Hub',
            'code' => 'WH-MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);
        $customer = Customer::create([
            'team_id' => $team->id,
            'name' => 'Rahim',
            'phone' => '01711000001',
            'address' => 'Dhanmondi',
            'is_active' => true,
        ]);
        $product = Product::create([
            'team_id' => $team->id,
            'name' => 'Mouse',
            'slug' => 'mouse',
            'sku' => 'MS-1',
            'unit' => 'pcs',
            'cost_price' => 200,
            'unit_price' => 500,
            'is_active' => true,
            'is_published' => true,
        ]);
        StockLevel::create(['team_id' => $team->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 10]);

        $order1 = SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-BULK-1',
            'order_date' => now()->toDateString(),
            'status' => 'draft',
            'channel' => 'ecommerce',
            'payment_status' => 'unpaid',
            'payment_gateway' => 'cod',
            'order_tracking_code' => 'TRK-BULK1',
            'subtotal' => 500,
            'total_amount' => 560,
        ]);
        SalesOrderItem::create(['team_id' => $team->id, 'sales_order_id' => $order1->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => 500, 'subtotal' => 500]);

        $order2 = SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-BULK-2',
            'order_date' => now()->toDateString(),
            'status' => 'draft',
            'channel' => 'ecommerce',
            'payment_status' => 'unpaid',
            'payment_gateway' => 'cod',
            'order_tracking_code' => 'TRK-BULK2',
            'subtotal' => 500,
            'total_amount' => 560,
        ]);
        SalesOrderItem::create(['team_id' => $team->id, 'sales_order_id' => $order2->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => 500, 'subtotal' => 500]);

        return compact('owner', 'order1', 'order2');
    }

    public function test_bulk_confirm_confirms_selected_draft_orders(): void
    {
        $s = $this->seedOrders();

        $this->actingAs($s['owner'])
            ->post(route('ecommerce.orders.bulk-confirm'), ['ids' => [$s['order1']->id, $s['order2']->id]])
            ->assertRedirect();

        $this->assertSame('confirmed', $s['order1']->fresh()->status);
        $this->assertSame('confirmed', $s['order2']->fresh()->status);
    }

    public function test_bulk_labels_renders_printable_html(): void
    {
        $s = $this->seedOrders();

        $this->actingAs($s['owner'])
            ->get(route('ecommerce.orders.bulk-labels', ['ids' => $s['order1']->id . ',' . $s['order2']->id]))
            ->assertOk()
            ->assertSee('WEB-BULK-1')
            ->assertSee('WEB-BULK-2')
            ->assertSee('COD AMOUNT');
    }
}
