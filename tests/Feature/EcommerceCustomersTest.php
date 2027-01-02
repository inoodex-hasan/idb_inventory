<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EcommerceCustomersTest extends TestCase
{
    use RefreshDatabase;

    public function test_online_customers_lists_only_ecommerce_customers_with_order_counts_and_exports_excel(): void
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main Warehouse',
            'code' => 'WH-1',
            'is_default' => true,
            'is_active' => true,
        ]);

        $onlineCustomer = Customer::create([
            'team_id' => $team->id,
            'name' => 'Karim Online',
            'phone' => '01711112222',
            'email' => 'karim@example.com',
            'is_active' => true,
        ]);

        $posCustomer = Customer::create([
            'team_id' => $team->id,
            'name' => 'Salma POS',
            'phone' => '01733334444',
            'is_active' => true,
        ]);

        // 2 online orders (1 completed, 1 cancelled) + 1 POS order
        SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $onlineCustomer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-1',
            'order_date' => now()->toDateString(),
            'status' => 'completed',
            'channel' => 'ecommerce',
            'payment_status' => 'paid',
            'subtotal' => 1000,
            'total_amount' => 1000,
            'paid_amount' => 1000,
            'due_amount' => 0,
        ]);

        SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $onlineCustomer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'WEB-2',
            'order_date' => now()->toDateString(),
            'status' => 'cancelled',
            'channel' => 'ecommerce',
            'payment_status' => 'unpaid',
            'subtotal' => 500,
            'total_amount' => 500,
            'paid_amount' => 0,
            'due_amount' => 0,
        ]);

        SalesOrder::create([
            'team_id' => $team->id,
            'customer_id' => $posCustomer->id,
            'warehouse_id' => $warehouse->id,
            'order_number' => 'POS-1',
            'order_date' => now()->toDateString(),
            'status' => 'completed',
            'channel' => 'pos',
            'payment_status' => 'paid',
            'subtotal' => 300,
            'total_amount' => 300,
            'paid_amount' => 300,
            'due_amount' => 0,
        ]);

        $this->actingAs($owner)
            ->get(route('ecommerce.customers.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('metrics.total_customers', 1)
                ->where('metrics.repeat_customers', 1)
                ->where('metrics.total_orders', 2)
                ->where('metrics.total_revenue', 1000)
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'Karim Online')
                ->where('customers.data.0.orders_count', 2)
                ->where('customers.data.0.completed_orders_count', 1)
                ->where('customers.data.0.cancelled_orders_count', 1)
            );

        $export = $this->actingAs($owner)->get(route('ecommerce.customers.export'));
        $export->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $export->headers->get('Content-Type')
        );

        $pdf = $this->actingAs($owner)->get(route('ecommerce.customers.export-pdf'));
        $pdf->assertOk();
        $this->assertStringContainsString(
            'application/pdf',
            (string) $pdf->headers->get('Content-Type')
        );
    }
}
