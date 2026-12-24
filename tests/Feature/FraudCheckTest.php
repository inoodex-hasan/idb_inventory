<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FraudCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FraudCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_unconfigured_when_api_key_is_missing(): void
    {
        config(['courier.fraud_check.api_key' => '']);

        $result = app(FraudCheckService::class)->check('8801711223344');

        $this->assertFalse($result['configured']);
        $this->assertSame('01711223344', $result['phone']);
        $this->assertSame('unknown', $result['risk_level']);
    }

    public function test_admin_fraud_check_parses_bdcourier_response_and_caches(): void
    {
        Cache::flush();
        config([
            'courier.fraud_check.api_key' => 'test-key',
            'courier.fraud_check.api_url' => 'https://bdcourier.test/api/courier-check',
            'courier.fraud_check.cache_minutes' => 60,
        ]);

        Http::fake([
            'https://bdcourier.test/*' => Http::response([
                'courierData' => [
                    'steadfast' => ['total_parcel' => 8, 'success_parcel' => 7, 'cancelled_parcel' => 1],
                    'pathao' => ['total_parcel' => 2, 'success_parcel' => 2, 'cancelled_parcel' => 0],
                    'summary' => ['total_parcel' => 10, 'success_parcel' => 9, 'cancelled_parcel' => 1],
                ],
            ], 200),
        ]);

        $user = User::factory()->withPersonalTeam()->create();
        $team = $user->currentTeam;
        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main Warehouse',
            'code' => 'WH-MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);
        $customer = Customer::create([
            'team_id' => $team->id,
            'name' => 'Test Buyer',
            'phone' => '01755667788',
            'is_active' => true,
        ]);
        $order = SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-FC-001',
            'order_date' => now()->toDateString(),
            'status' => 'pending',
            'channel' => 'ecommerce',
            'subtotal' => 1000,
            'total_amount' => 1000,
            'paid_amount' => 0,
        ]);

        $this->actingAs($user)
            ->getJson("/ecommerce/orders/{$order->id}/fraud-check")
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('success_ratio', 90)
            ->assertJsonPath('risk_level', 'low')
            ->assertJsonPath('cached', false);

        // Second call hits cache
        $this->actingAs($user)
            ->getJson("/ecommerce/orders/{$order->id}/fraud-check")
            ->assertOk()
            ->assertJsonPath('cached', true);

        Http::assertSentCount(1);
    }
}
