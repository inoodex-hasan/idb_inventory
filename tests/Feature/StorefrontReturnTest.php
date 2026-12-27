<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontReturnTest extends TestCase
{
    use RefreshDatabase;

    private function seedCompletedOrder(): array
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $teamId = $owner->currentTeam->id;
        $warehouse = Warehouse::create([
            'team_id' => $teamId,
            'name' => 'Main Hub',
            'code' => 'WH-MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);
        $customer = Customer::create([
            'team_id' => $teamId,
            'name' => 'Nadia',
            'phone' => '01755000011',
            'email' => 'nadia@example.com',
            'is_active' => true,
        ]);
        $product = Product::create([
            'team_id' => $teamId,
            'name' => 'Webcam',
            'slug' => 'webcam',
            'sku' => 'WC-1',
            'unit' => 'pcs',
            'cost_price' => 1000,
            'unit_price' => 2000,
            'is_active' => true,
            'is_published' => true,
        ]);
        $order = SalesOrder::create([
            'team_id' => $teamId,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-RET-1',
            'order_date' => now()->toDateString(),
            'status' => 'completed',
            'channel' => 'ecommerce',
            'payment_status' => 'paid',
            'payment_gateway' => 'cod',
            'order_tracking_code' => 'TRK-RET1',
            'subtotal' => 4000,
            'total_amount' => 4060,
        ]);
        SalesOrderItem::create([
            'team_id' => $teamId,
            'sales_order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 2000,
            'subtotal' => 4000,
        ]);

        return compact('order', 'product', 'customer');
    }

    public function test_customer_can_request_partial_return_with_matching_contact(): void
    {
        $s = $this->seedCompletedOrder();

        $this->postJson('/api/v1/store/orders/WEB-RET-1/return', [
            'contact' => '01755000011',
            'refund_type' => 'exchange',
            'reason' => 'One unit defective',
            'items' => [['product_id' => $s['product']->id, 'quantity' => 1, 'condition' => 'defective']],
        ])->assertStatus(201)->assertJson([
            'status' => 'pending',
            'refund_type' => 'exchange',
            'refund_amount' => 2000.0,
        ]);

        $this->assertDatabaseHas('product_returns', [
            'sales_order_id' => $s['order']->id,
            'status' => 'pending',
            'refund_amount' => 2000,
        ]);
    }

    public function test_wrong_contact_cannot_submit_return_request(): void
    {
        $this->seedCompletedOrder();

        $this->postJson('/api/v1/store/orders/WEB-RET-1/return', [
            'contact' => '01799999999',
            'reason' => 'Fake request',
        ])->assertStatus(404);
    }
}
