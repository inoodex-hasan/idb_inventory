<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CourierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function createOrder(): SalesOrder
    {
        $owner = User::factory()->create();
        $team = $owner->ownedTeams()->create(['name' => 'Courier Test', 'personal_team' => false]);
        $warehouse = Warehouse::create(['team_id' => $team->id, 'name' => 'WH', 'code' => 'WH1', 'is_active' => true]);
        $customer = Customer::create(['team_id' => $team->id, 'name' => 'Buyer', 'phone' => '01700000001', 'is_active' => true]);

        return SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-TEST-001',
            'order_date' => now()->toDateString(),
            'status' => 'confirmed',
            'channel' => 'ecommerce',
            'payment_status' => 'unpaid',
            'subtotal' => 1500,
            'total_amount' => 1500,
            'paid_amount' => 0,
            'shipping_address' => ['street' => 'Road 1', 'city' => 'Dhaka'],
        ]);
    }

    public function test_steadfast_dispatch_and_track(): void
    {
        Http::fake([
            '*/create_order' => Http::response([
                'status' => 200,
                'consignment' => [
                    'consignment_id' => 12345,
                    'tracking_code' => 'SF-12345',
                    'status' => 'in_review',
                ],
            ]),
            '*/status_by_cid/12345' => Http::response(['delivery_status' => 'delivered']),
        ]);

        $order = $this->createOrder();
        $service = app(CourierService::class);

        $res = $service->dispatch($order, 'steadfast');
        $this->assertSame('SF-12345', $res['tracking_code']);

        $track = $service->track($order->fresh());
        $this->assertSame('delivered', $track['status']);
    }

    public function test_pathao_dispatch_and_track(): void
    {
        Http::fake([
            '*/issue-token' => Http::response(['access_token' => 'pathao-tok']),
            '*/aladdin/api/v1/orders' => Http::response([
                'data' => ['consignment_id' => 'PT-999', 'order_status' => 'Pickup Requested'],
            ]),
            '*/aladdin/api/v1/orders/PT-999/info' => Http::response([
                'data' => ['order_status' => 'Delivered'],
            ]),
        ]);

        $order = $this->createOrder();
        $service = app(CourierService::class);

        $res = $service->dispatch($order, 'pathao');
        $this->assertSame('PT-999', $res['consignment_id']);

        $track = $service->track($order->fresh());
        $this->assertSame('Delivered', $track['status']);
    }

    public function test_redx_dispatch_and_track(): void
    {
        Http::fake([
            '*/parcel' => Http::response(['tracking_id' => 'RX-777']),
            '*/parcel/info/RX-777' => Http::response(['parcel' => ['status' => 'delivered']]),
        ]);

        $order = $this->createOrder();
        $service = app(CourierService::class);

        $res = $service->dispatch($order, 'redx');
        $this->assertSame('RX-777', $res['tracking_code']);

        $track = $service->track($order->fresh());
        $this->assertSame('delivered', $track['status']);
    }
}
