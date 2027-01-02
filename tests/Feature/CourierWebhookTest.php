<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function seedOrder(): SalesOrder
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
            'name' => 'Karim',
            'phone' => '01711000099',
            'is_active' => true,
        ]);

        return SalesOrder::create([
            'team_id' => $teamId,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-WH-1',
            'order_date' => now()->toDateString(),
            'status' => 'dispatched',
            'channel' => 'ecommerce',
            'payment_status' => 'unpaid',
            'payment_gateway' => 'cod',
            'order_tracking_code' => 'TRK-WH1',
            'courier_provider' => 'steadfast',
            'courier_consignment_id' => 'CID-123',
            'courier_tracking_code' => 'SF-123',
            'subtotal' => 1000,
            'total_amount' => 1060,
        ]);
    }

    public function test_webhook_rejects_missing_or_invalid_secret(): void
    {
        config(['courier.webhook_secret' => 'top-secret']);
        $this->seedOrder();

        $this->postJson('/api/v1/webhooks/courier/steadfast', ['invoice' => 'WEB-WH-1', 'status' => 'delivered'])
            ->assertStatus(401);

        $this->postJson('/api/v1/webhooks/courier/steadfast', ['invoice' => 'WEB-WH-1', 'status' => 'delivered'], [
            'X-Webhook-Secret' => 'wrong',
        ])->assertStatus(401);
    }

    public function test_steadfast_delivered_marks_order_completed_and_cod_paid(): void
    {
        config(['courier.webhook_secret' => 'top-secret']);
        $order = $this->seedOrder();

        $this->postJson('/api/v1/webhooks/courier/steadfast', [
            'invoice' => 'WEB-WH-1',
            'status' => 'delivered',
        ], ['X-Webhook-Secret' => 'top-secret'])
            ->assertOk()
            ->assertJson(['status' => 'ok', 'order_status' => 'completed', 'courier_status' => 'delivered']);

        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(1060.0, (float) $order->paid_amount);
    }

    public function test_return_status_flags_note_without_auto_cancelling(): void
    {
        config(['courier.webhook_secret' => 'top-secret']);
        $order = $this->seedOrder();

        $this->withHeader('X-Webhook-Secret', 'top-secret')
            ->postJson('/api/v1/webhooks/courier/steadfast', [
                'consignment_id' => 'CID-123',
                'status' => 'returned',
            ])->assertOk();

        $order->refresh();
        $this->assertSame('dispatched', $order->status);
        $this->assertSame('returned', $order->courier_status);
        $this->assertStringContainsString('returned', (string) $order->notes);
    }

    public function test_webhook_rejects_query_string_secret(): void
    {
        config(['courier.webhook_secret' => 'top-secret']);
        $this->seedOrder();

        $this->postJson('/api/v1/webhooks/courier/steadfast?secret=top-secret', [
            'consignment_id' => 'CID-123',
            'status' => 'delivered',
        ])->assertStatus(401);
    }

    public function test_delivered_webhook_does_not_reopen_cancelled_order(): void
    {
        config(['courier.webhook_secret' => 'top-secret']);
        $order = $this->seedOrder();
        $order->update(['status' => 'cancelled']);

        $this->withHeader('X-Webhook-Secret', 'top-secret')
            ->postJson('/api/v1/webhooks/courier/steadfast', [
                'consignment_id' => 'CID-123',
                'status' => 'delivered',
            ])->assertOk();

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertNotSame('paid', $order->payment_status);
    }
}
