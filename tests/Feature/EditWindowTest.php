<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SiteSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EditWindowTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspace(): array
    {
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;

        $staff = User::factory()->create(['current_team_id' => $team->id]);
        $team->users()->attach($staff->id, ['role' => 'editor']);

        $warehouse = Warehouse::create([
            'team_id' => $team->id,
            'name' => 'Main Warehouse',
            'code' => 'WH-MAIN',
            'is_default' => true,
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'team_id' => $team->id,
            'name' => 'Acme Supplier',
            'phone' => '01700000001',
            'is_active' => true,
        ]);

        $customer = Customer::create([
            'team_id' => $team->id,
            'name' => 'Walk-in',
            'phone' => '01711111111',
            'is_active' => true,
        ]);

        $product = Product::create([
            'team_id' => $team->id,
            'name' => 'Widget',
            'sku' => 'WDG-001',
            'unit' => 'pcs',
            'cost_price' => 100,
            'selling_price' => 150,
            'is_active' => true,
        ]);

        $account = FinancialAccount::create([
            'team_id' => $team->id,
            'name' => 'Cash Register',
            'type' => 'cash',
            'current_balance' => 10000,
            'is_default' => true,
            'is_active' => true,
        ]);

        return compact('owner', 'staff', 'team', 'warehouse', 'supplier', 'customer', 'product', 'account');
    }

    private function makeSale(array $ctx, int $daysAgo = 0, string $status = 'draft'): SalesOrder
    {
        $order = SalesOrder::create([
            'team_id' => $ctx['team']->id,
            'customer_id' => $ctx['customer']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'order_number' => 'SO-' . uniqid(),
            'order_date' => now()->subDays($daysAgo)->toDateString(),
            'status' => $status,
            'payment_status' => 'unpaid',
            'subtotal' => 300,
            'total_amount' => 300,
            'paid_amount' => 0,
            'due_amount' => 300,
        ]);
        $order->items()->create([
            'team_id' => $ctx['team']->id,
            'product_id' => $ctx['product']->id,
            'quantity' => 2,
            'unit_price' => 150,
            'subtotal' => 300,
        ]);
        DB::table('sales_orders')->where('id', $order->id)->update([
            'created_at' => Carbon::now()->subDays($daysAgo),
        ]);
        return $order->fresh('items');
    }

    private function makeExpense(array $ctx, int $daysAgo = 0, string $approvalStatus = 'approved', float $amount = 500): Expense
    {
        $exp = Expense::create([
            'team_id' => $ctx['team']->id,
            'expense_number' => 'EXP-' . uniqid(),
            'title' => 'Utility Bill',
            'amount' => $amount,
            'financial_account_id' => $ctx['account']->id,
            'expense_date' => now()->subDays($daysAgo)->toDateString(),
            'approval_status' => $approvalStatus,
        ]);
        DB::table('expenses')->where('id', $exp->id)->update([
            'created_at' => Carbon::now()->subDays($daysAgo),
        ]);
        return $exp->fresh();
    }

    private function makePo(array $ctx, int $daysAgo = 0): PurchaseOrder
    {
        $po = PurchaseOrder::create([
            'team_id' => $ctx['team']->id,
            'supplier_id' => $ctx['supplier']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'order_number' => 'PO-' . uniqid(),
            'po_number' => 'PO-' . uniqid(),
            'order_date' => now()->subDays($daysAgo)->toDateString(),
            'status' => 'draft',
            'approval_status' => 'approved',
            'subtotal' => 500,
            'total_amount' => 500,
            'paid_amount' => 0,
            'due_amount' => 500,
        ]);
        DB::table('purchase_orders')->where('id', $po->id)->update([
            'created_at' => Carbon::now()->subDays($daysAgo),
        ]);
        return $po->fresh();
    }

    public function test_default_same_day_blocks_staff_on_old_records_but_allows_today(): void
    {
        $ctx = $this->createWorkspace();

        $todaySale = $this->makeSale($ctx, 0);
        $oldSale = $this->makeSale($ctx, 1);

        // Today allowed
        $this->actingAs($ctx['staff'])
            ->get(route('sales.edit', $todaySale->id))
            ->assertOk();

        // Yesterday blocked
        $this->actingAs($ctx['staff'])
            ->get(route('sales.edit', $oldSale->id))
            ->assertRedirect(route('sales.index'))
            ->assertSessionHas('error');

        $oldExp = $this->makeExpense($ctx, 1, 'pending');
        $this->actingAs($ctx['staff'])
            ->put(route('expenses.update', $oldExp->id), [
                'title' => 'Hacked',
                'amount' => 1,
                'expense_date' => now()->toDateString(),
            ])
            ->assertSessionHas('error');
        $this->assertSame('Utility Bill', $oldExp->fresh()->title);

        $oldPo = $this->makePo($ctx, 1);
        $this->actingAs($ctx['staff'])
            ->get(route('purchases.edit', $oldPo->id))
            ->assertRedirect(route('purchases.index'))
            ->assertSessionHas('error');
    }

    public function test_owner_can_always_edit_old_records(): void
    {
        $ctx = $this->createWorkspace();
        $oldSale = $this->makeSale($ctx, 30);
        $oldPo = $this->makePo($ctx, 30);
        $oldExp = $this->makeExpense($ctx, 30, 'pending');

        $this->actingAs($ctx['owner'])->get(route('sales.edit', $oldSale->id))->assertOk();
        $this->actingAs($ctx['owner'])->get(route('purchases.edit', $oldPo->id))->assertOk();
        $this->actingAs($ctx['owner'])->put(route('expenses.update', $oldExp->id), [
            'title' => 'Owner Updated',
            'amount' => 250,
            'expense_date' => now()->toDateString(),
            'financial_account_id' => $ctx['account']->id,
        ])->assertSessionHas('success');
        $this->assertSame('Owner Updated', $oldExp->fresh()->title);
    }

    public function test_separate_module_windows_days_and_until_date(): void
    {
        $ctx = $this->createWorkspace();

        // Sales: 3 days, Purchases: same_day, Expenses: until yesterday
        SiteSetting::set('edit_window_sales_mode', 'days');
        SiteSetting::set('edit_window_sales_days', '3');
        SiteSetting::set('edit_window_purchases_mode', 'same_day');
        SiteSetting::set('edit_window_expenses_mode', 'until_date');
        SiteSetting::set('edit_window_expenses_until', now()->subDay()->toDateString());

        $sale2d = $this->makeSale($ctx, 2);
        $sale4d = $this->makeSale($ctx, 4);
        $po1d = $this->makePo($ctx, 1);
        $expToday = $this->makeExpense($ctx, 0, 'pending');

        $this->actingAs($ctx['staff'])->get(route('sales.edit', $sale2d->id))->assertOk();
        $this->actingAs($ctx['staff'])->get(route('sales.edit', $sale4d->id))->assertSessionHas('error');
        $this->actingAs($ctx['staff'])->get(route('purchases.edit', $po1d->id))->assertSessionHas('error');
        $this->actingAs($ctx['staff'])->put(route('expenses.update', $expToday->id), [
            'title' => 'Blocked',
            'amount' => 10,
            'expense_date' => now()->toDateString(),
        ])->assertSessionHas('error');
    }

    public function test_per_user_override_takes_precedence_over_company_default(): void
    {
        $ctx = $this->createWorkspace();

        // Default is same_day, override staff to 5 days for sales only
        $this->actingAs($ctx['owner'])
            ->put(route('settings.team.members.edit-windows', $ctx['staff']->id), [
                'edit_windows' => [
                    'sales' => ['mode' => 'days', 'days' => 5, 'until' => null],
                ],
            ])
            ->assertSessionHas('success');

        $sale3d = $this->makeSale($ctx, 3);
        $po3d = $this->makePo($ctx, 3);

        $this->actingAs($ctx['staff'])->get(route('sales.edit', $sale3d->id))->assertOk();
        $this->actingAs($ctx['staff'])->get(route('purchases.edit', $po3d->id))->assertSessionHas('error');
    }

    public function test_editing_approved_expense_reverses_old_amount_and_applies_new(): void
    {
        $ctx = $this->createWorkspace();
        // Start with 9500 after initial 500 withdrawal
        $ctx['account']->update(['current_balance' => 9500]);
        $exp = $this->makeExpense($ctx, 0, 'approved', 500);

        $this->actingAs($ctx['owner'])->put(route('expenses.update', $exp->id), [
            'title' => 'Updated Utility Bill',
            'amount' => 800,
            'financial_account_id' => $ctx['account']->id,
            'expense_date' => now()->toDateString(),
        ])->assertSessionHas('success');

        $this->assertEquals(9200, (float) $ctx['account']->fresh()->current_balance);
        $this->assertEquals(800, (float) $exp->fresh()->amount);
    }

    public function test_editing_sale_recalculates_totals_cleanly(): void
    {
        $ctx = $this->createWorkspace();
        $sale = $this->makeSale($ctx, 0, 'draft');

        $this->actingAs($ctx['staff'])->put(route('sales.update', $sale->id), [
            'customer_id' => $ctx['customer']->id,
            'order_date' => now()->toDateString(),
            'notes' => 'Updated note',
            'discount_amount' => 50,
            'tax_amount' => 0,
            'shipping_cost' => 100,
            'items' => [
                [
                    'product_id' => $ctx['product']->id,
                    'quantity' => 3,
                    'unit_price' => 200,
                    'warranty_days' => 30,
                ],
            ],
        ])->assertRedirect(route('sales.index'));

        $sale->refresh();
        $this->assertEquals(600, (float) $sale->subtotal);
        $this->assertEquals(650, (float) $sale->total_amount);
        $this->assertSame('Updated note', $sale->notes);
    }
}
