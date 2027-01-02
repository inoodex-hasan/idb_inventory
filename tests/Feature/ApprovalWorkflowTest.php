<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SiteSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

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

        Permission::firstOrCreate(['name' => 'approve-purchases', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'approve-expenses', 'guard_name' => 'web']);

        return compact('owner', 'staff', 'team', 'warehouse', 'supplier', 'product', 'account');
    }

    public function test_staff_po_is_pending_and_blocked_until_owner_approves(): void
    {
        $ctx = $this->createWorkspace();

        $res = $this->actingAs($ctx['staff'])->post(route('purchases.store'), [
            'vendor_mode' => 'existing',
            'supplier_id' => $ctx['supplier']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'order_date' => now()->toDateString(),
            'status' => 'ordered',
            'paid_amount' => 0,
            'items' => [
                [
                    'product_id' => $ctx['product']->id,
                    'quantity_ordered' => 5,
                    'unit_cost' => 100,
                ],
            ],
        ]);

        $res->assertRedirect();

        $po = PurchaseOrder::where('team_id', $ctx['team']->id)->latest('id')->firstOrFail();
        $this->assertSame('pending', $po->approval_status);
        $this->assertSame('draft', $po->status);

        // Staff cannot receive, mark ordered, or pay before approval
        $this->actingAs($ctx['staff'])
            ->post(route('purchases.mark-ordered', $po->id))
            ->assertSessionHas('error');

        $this->actingAs($ctx['staff'])
            ->post(route('purchases.receive', $po->id), [
                'items' => [['item_id' => $po->items()->first()->id, 'quantity' => 5]],
            ])
            ->assertSessionHas('error');

        $this->actingAs($ctx['staff'])
            ->post(route('purchases.pay', $po->id), [
                'amount' => 100,
                'financial_account_id' => $ctx['account']->id,
            ])
            ->assertSessionHas('error');

        $this->assertSame('draft', $po->fresh()->status);
        $this->assertEquals(10000, (float) $ctx['account']->fresh()->current_balance);

        // Owner approves -> status becomes ordered and unblocked
        $this->actingAs($ctx['owner'])
            ->post(route('purchases.approve', $po->id))
            ->assertSessionHas('success');

        $po->refresh();
        $this->assertSame('approved', $po->approval_status);
        $this->assertSame('ordered', $po->status);
        $this->assertSame($ctx['owner']->id, $po->approved_by);
    }

    public function test_staff_expense_is_pending_and_does_not_deduct_balance_until_approved(): void
    {
        $ctx = $this->createWorkspace();

        $this->actingAs($ctx['staff'])->post(route('expenses.store'), [
            'title' => 'Office Electricity',
            'amount' => 500,
            'financial_account_id' => $ctx['account']->id,
            'expense_date' => now()->toDateString(),
        ])->assertSessionHas('success');

        $expense = Expense::where('team_id', $ctx['team']->id)->latest('id')->firstOrFail();
        $this->assertSame('pending', $expense->approval_status);
        $this->assertEquals(10000, (float) $ctx['account']->fresh()->current_balance);

        // Excluded from approved KPI sum
        $this->actingAs($ctx['owner'])
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('metrics.total_expenses', 0)
                ->where('metrics.pending_count', 1)
                ->where('metrics.pending_amount', 500)
            );

        // Owner approves -> balance deducted
        $this->actingAs($ctx['owner'])
            ->post(route('expenses.approve', $expense->id))
            ->assertSessionHas('success');

        $this->assertSame('approved', $expense->fresh()->approval_status);
        $this->assertEquals(9500, (float) $ctx['account']->fresh()->current_balance);
    }

    public function test_unauthorized_admin_without_explicit_permission_gets_403(): void
    {
        $ctx = $this->createWorkspace();

        $admin = User::factory()->create(['current_team_id' => $ctx['team']->id]);
        $ctx['team']->users()->attach($admin->id, ['role' => 'admin']);
        setPermissionsTeamId($ctx['team']->id);
        $adminRole = Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
            'team_id' => $ctx['team']->id,
        ]);
        $admin->assignRole($adminRole);

        $po = PurchaseOrder::create([
            'team_id' => $ctx['team']->id,
            'supplier_id' => $ctx['supplier']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'order_number' => 'PO-TEST-1',
            'po_number' => 'PO-TEST-1',
            'order_date' => now()->toDateString(),
            'status' => 'draft',
            'approval_status' => 'pending',
            'subtotal' => 500,
            'total_amount' => 500,
            'paid_amount' => 0,
            'due_amount' => 500,
        ]);

        $expense = Expense::create([
            'team_id' => $ctx['team']->id,
            'expense_number' => 'EXP-TEST-1',
            'title' => 'Fuel',
            'amount' => 200,
            'financial_account_id' => $ctx['account']->id,
            'expense_date' => now()->toDateString(),
            'approval_status' => 'pending',
        ]);

        $this->actingAs($admin)->post(route('purchases.approve', $po->id))->assertForbidden();
        $this->actingAs($admin)->post(route('purchases.reject', $po->id), ['rejection_reason' => 'No'])->assertForbidden();
        $this->actingAs($admin)->post(route('expenses.approve', $expense->id))->assertForbidden();
        $this->actingAs($admin)->post(route('expenses.reject', $expense->id), ['rejection_reason' => 'No'])->assertForbidden();
    }

    public function test_staff_with_explicit_permissions_can_approve_and_reject(): void
    {
        $ctx = $this->createWorkspace();

        setPermissionsTeamId($ctx['team']->id);
        $ctx['staff']->givePermissionTo(['approve-purchases', 'approve-expenses']);

        $po = PurchaseOrder::create([
            'team_id' => $ctx['team']->id,
            'supplier_id' => $ctx['supplier']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'order_number' => 'PO-TEST-2',
            'po_number' => 'PO-TEST-2',
            'order_date' => now()->toDateString(),
            'status' => 'draft',
            'approval_status' => 'pending',
            'subtotal' => 500,
            'total_amount' => 500,
            'paid_amount' => 0,
            'due_amount' => 500,
        ]);

        $expense = Expense::create([
            'team_id' => $ctx['team']->id,
            'expense_number' => 'EXP-TEST-2',
            'title' => 'Lunch',
            'amount' => 300,
            'financial_account_id' => $ctx['account']->id,
            'expense_date' => now()->toDateString(),
            'approval_status' => 'pending',
        ]);

        $this->actingAs($ctx['staff'])
            ->post(route('purchases.approve', $po->id))
            ->assertSessionHas('success');
        $this->assertSame('approved', $po->fresh()->approval_status);

        $this->actingAs($ctx['staff'])
            ->post(route('expenses.approve', $expense->id))
            ->assertSessionHas('success');
        $this->assertSame('approved', $expense->fresh()->approval_status);
        $this->assertEquals(9700, (float) $ctx['account']->fresh()->current_balance);
    }

    public function test_reject_saves_reason_and_leaves_balance_untouched(): void
    {
        $ctx = $this->createWorkspace();

        $po = PurchaseOrder::create([
            'team_id' => $ctx['team']->id,
            'supplier_id' => $ctx['supplier']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'order_number' => 'PO-TEST-3',
            'po_number' => 'PO-TEST-3',
            'order_date' => now()->toDateString(),
            'status' => 'draft',
            'approval_status' => 'pending',
            'subtotal' => 500,
            'total_amount' => 500,
            'paid_amount' => 0,
            'due_amount' => 500,
        ]);

        $expense = Expense::create([
            'team_id' => $ctx['team']->id,
            'expense_number' => 'EXP-TEST-3',
            'title' => 'Unapproved Travel',
            'amount' => 1000,
            'financial_account_id' => $ctx['account']->id,
            'expense_date' => now()->toDateString(),
            'approval_status' => 'pending',
        ]);

        $this->actingAs($ctx['owner'])
            ->post(route('purchases.reject', $po->id), ['rejection_reason' => 'Too expensive'])
            ->assertSessionHas('success');

        $po->refresh();
        $this->assertSame('rejected', $po->approval_status);
        $this->assertSame('Too expensive', $po->rejection_reason);

        $this->actingAs($ctx['owner'])
            ->post(route('expenses.reject', $expense->id), ['rejection_reason' => 'Missing receipt'])
            ->assertSessionHas('success');

        $expense->refresh();
        $this->assertSame('rejected', $expense->approval_status);
        $this->assertSame('Missing receipt', $expense->rejection_reason);
        $this->assertEquals(10000, (float) $ctx['account']->fresh()->current_balance);
    }

    public function test_toggles_off_auto_approves_staff_submissions(): void
    {
        $ctx = $this->createWorkspace();

        SiteSetting::set('require_purchase_approval', '0');
        SiteSetting::set('require_expense_approval', '0');

        $this->actingAs($ctx['staff'])->post(route('purchases.store'), [
            'vendor_mode' => 'existing',
            'supplier_id' => $ctx['supplier']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'order_date' => now()->toDateString(),
            'status' => 'ordered',
            'paid_amount' => 0,
            'items' => [
                [
                    'product_id' => $ctx['product']->id,
                    'quantity_ordered' => 2,
                    'unit_cost' => 100,
                ],
            ],
        ])->assertRedirect();

        $po = PurchaseOrder::where('team_id', $ctx['team']->id)->latest('id')->firstOrFail();
        $this->assertSame('approved', $po->approval_status);
        $this->assertSame('ordered', $po->status);

        $this->actingAs($ctx['staff'])->post(route('expenses.store'), [
            'title' => 'Tea & Snacks',
            'amount' => 150,
            'financial_account_id' => $ctx['account']->id,
            'expense_date' => now()->toDateString(),
        ])->assertSessionHas('success');

        $expense = Expense::where('team_id', $ctx['team']->id)->latest('id')->firstOrFail();
        $this->assertSame('approved', $expense->approval_status);
        $this->assertEquals(9850, (float) $ctx['account']->fresh()->current_balance);
    }

    public function test_deleting_approved_expense_requires_permission_and_reverses_balance(): void
    {
        $ctx = $this->createWorkspace();

        $this->actingAs($ctx['owner'])->post(route('expenses.store'), [
            'title' => 'Approved Repair',
            'amount' => 500,
            'financial_account_id' => $ctx['account']->id,
            'expense_date' => now()->toDateString(),
        ])->assertSessionHas('success');

        $expense = Expense::where('team_id', $ctx['team']->id)->latest('id')->firstOrFail();
        $this->assertEquals(9500, (float) $ctx['account']->fresh()->current_balance);

        // Unauthorized staff cannot delete an approved expense
        $this->actingAs($ctx['staff'])
            ->delete(route('expenses.destroy', $expense->id))
            ->assertForbidden();
        $this->assertDatabaseHas('expenses', ['id' => $expense->id]);

        // Owner deletes approved expense and balance is restored
        $this->actingAs($ctx['owner'])
            ->delete(route('expenses.destroy', $expense->id))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
        $this->assertEquals(10000, (float) $ctx['account']->fresh()->current_balance);
    }
}
