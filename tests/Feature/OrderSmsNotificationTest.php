<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OrderSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderSmsNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(): SalesOrder
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main',
            'code' => 'WH-1',
            'is_default' => true,
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'team_id' => $team->id,
            'name' => 'Rahim',
            'phone' => '01711223344',
            'is_active' => true,
        ]);

        return SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-1001',
            'order_tracking_code' => 'TRK-ABC123',
            'order_date' => now()->toDateString(),
            'status' => 'draft',
            'channel' => 'ecommerce',
            'payment_status' => 'unpaid',
            'subtotal' => 1500,
            'total_amount' => 1560,
            'paid_amount' => 0,
            'due_amount' => 1560,
        ]);
    }

    public function test_does_not_send_sms_when_toggle_is_off(): void
    {
        Http::fake();
        SiteSetting::set('ecommerce_order_sms_enabled', '0');

        $order = $this->makeOrder();
        $result = app(OrderSmsService::class)->sendOrderConfirmation($order);

        $this->assertFalse($result);
        Http::assertNothingSent();
    }

    public function test_sends_bulksmsbd_sms_with_tracking_details_and_deduplicates(): void
    {
        Http::fake([
            'https://bulksmsbd.net/api/smsapi' => Http::response(['response_code' => 202], 200),
        ]);

        SiteSetting::set('sms_driver', 'bulksmsbd');
        SiteSetting::set('bulksmsbd_api_key', 'test-key');
        SiteSetting::set('bulksmsbd_sender_id', '8809617600000');
        SiteSetting::set('ecommerce_order_sms_enabled', '1');
        SiteSetting::set('ecommerce_tracking_base_url', 'https://gozenith.com.bd/track-order');

        $order = $this->makeOrder();
        $service = app(OrderSmsService::class);

        $this->assertTrue($service->sendOrderConfirmation($order));
        // Second call is deduplicated
        $this->assertFalse($service->sendOrderConfirmation($order));

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request['number'] === '8801711223344'
                && str_contains($request['message'], 'WEB-1001')
                && str_contains($request['message'], 'TRK-ABC123')
                && str_contains($request['message'], 'https://gozenith.com.bd/track-order?code=TRK-ABC123');
        });
    }

    public function test_gateway_failure_returns_false_without_throwing(): void
    {
        Http::fake([
            'https://bulksmsbd.net/api/smsapi' => Http::response(['error' => 'down'], 500),
        ]);

        SiteSetting::set('sms_driver', 'bulksmsbd');
        SiteSetting::set('bulksmsbd_api_key', 'test-key');
        SiteSetting::set('bulksmsbd_sender_id', '8809617600000');
        SiteSetting::set('ecommerce_order_sms_enabled', '1');

        $order = $this->makeOrder();
        $this->assertFalse(app(OrderSmsService::class)->sendOrderConfirmation($order));
    }

    public function test_dispatch_sms_uses_courier_tracking_code(): void
    {
        Http::fake([
            'https://bulksmsbd.net/api/smsapi' => Http::response(['response_code' => 202], 200),
        ]);

        SiteSetting::set('sms_driver', 'bulksmsbd');
        SiteSetting::set('bulksmsbd_api_key', 'test-key');
        SiteSetting::set('bulksmsbd_sender_id', '8809617600000');
        SiteSetting::set('ecommerce_dispatch_sms_enabled', '1');

        $order = $this->makeOrder();
        $order->update([
            'courier_provider' => 'steadfast',
            'courier_tracking_code' => 'SF-998877',
        ]);

        $this->assertTrue(app(OrderSmsService::class)->sendDispatchNotification($order));
        Http::assertSent(fn ($req) => str_contains($req['message'], 'STEADFAST') && str_contains($req['message'], 'SF-998877'));
    }
}
