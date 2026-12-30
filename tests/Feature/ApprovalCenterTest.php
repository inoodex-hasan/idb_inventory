<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ApprovalCenterTest extends TestCase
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

        $category = ExpenseCategory::create([
            'team_id' => $team->id,
            'name' => 'Utilities',
        ]);

        $account = FinancialAccount::create([
            'team_id' => $team->id,
            'name' => 'Cash Register',
            'type' => 'cash',
            'opening_balance' => 10000,
            'current_balance' => 10000,
            'is_default' => true,
            'is_active' => true,
        ]);

        Permission::firstOrCreate(['name' => 'approve-purchases', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'approve-expenses', 'guard_name' => 'web']);

        return compact('owner', 'staff', 'team', 'warehouse', 'supplier', 'category', 'account');
    }

    private function makePurchase(array $ctx, array $overrides = []): PurchaseOrder
    {
        return PurchaseOrder::create(array_merge([
            'team_id' => $ctx['team']->id,
            'supplier_id' => $ctx['supplier']->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'order_number' => 'PO-' . rand(1000, 9999),
            'status' => 'draft',
            'order_date' => now()->toDateString(),
            'subtotal' => 500,
            'total_amount' => 500,
            'paid_amount' => 0,
            'due_amount' => 500,
            'payment_status' => 'unpaid',
            'created_by' => $ctx['staff']->id,
            'approval_status' => 'pending',
        ], $overrides));
    }

    private function makeExpense(array $ctx, array $overrides = []): Expense
    {
        return Expense::create(array_merge([
            'team_id' => $ctx['team']->id,
            'expense_category_id' => $ctx['category']->id,
            'financial_account_id' => $ctx['account']->id,
            'expense_number' => 'EXP-' . rand(1000, 9999),
            'title' => 'Electricity Bill',
            'amount' => 300,
            'expense_date' => now()->toDateString(),
            'created_by' => $ctx['staff']->id,
            'approval_status' => 'pending',
        ], $overrides));
    }

    public function test_unauthorized_user_cannot_access_approvals_center(): void
    {
        $ctx = $this->createWorkspace();

        $this->actingAs($ctx['staff'])
            ->get(route('approvals.index'))
            ->assertForbidden();
    }

    public function test_owner_sees_both_categories_and_shared_pending_count(): void
    {
        $ctx = $this->createWorkspace();
        $this->makePurchase($ctx);
        $this->makeExpense($ctx);

        $this->actingAs($ctx['owner'])
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Approvals/Index')
                ->where('canApprovePurchases', true)
                ->where('canApproveExpenses', true)
                ->where('metrics.total_pending_count', 2)
                ->where('metrics.pending_purchases_count', 1)
                ->where('metrics.pending_expenses_count', 1)
                ->where('approvals.can_access', true)
                ->where('approvals.pending_count', 2)
                ->has('purchases', 1)
                ->has('expenses', 1)
            );
    }

    public function test_expense_only_approver_only_sees_expenses(): void
    {
        $ctx = $this->createWorkspace();
        setPermissionsTeamId($ctx['team']->id);
        $ctx['staff']->givePermissionTo('approve-expenses');
        $this->makePurchase($ctx);
        $this->makeExpense($ctx);

        $this->actingAs($ctx['staff'])
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Approvals/Index')
                ->where('canApprovePurchases', false)
                ->where('canApproveExpenses', true)
                ->where('filters.category', 'expenses')
                ->where('metrics.pending_purchases_count', 0)
                ->where('metrics.pending_expenses_count', 1)
                ->where('approvals.pending_count', 1)
            );
    }

    public function test_date_preset_and_custom_date_filters_work(): void
    {
        $ctx = $this->createWorkspace();
        $this->makeExpense($ctx, ['title' => 'Today Expense', 'expense_date' => now()->toDateString()]);
        $this->makeExpense($ctx, ['title' => 'Old Expense', 'expense_date' => now()->subDays(45)->toDateString()]);

        $this->actingAs($ctx['owner'])
            ->get(route('approvals.index', ['category' => 'expenses', 'date_preset' => 'today']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.filtered_expenses_count', 1)
                ->where('expenses.data.0.title', 'Today Expense')
            );

        $from = now()->subDays(60)->toDateString();
        $to = now()->subDays(30)->toDateString();

        $this->actingAs($ctx['owner'])
            ->get(route('approvals.index', [
                'category' => 'expenses',
                'date_preset' => 'custom',
                'date_from' => $from,
                'date_to' => $to,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.filtered_expenses_count', 1)
                ->where('expenses.data.0.title', 'Old Expense')
            );
    }

    public function test_bulk_approve_approves_mixed_purchases_and_expenses(): void
    {
        $ctx = $this->createWorkspace();
        $po = $this->makePurchase($ctx, ['status' => 'draft', 'total_amount' => 1200]);
        $exp = $this->makeExpense($ctx, ['amount' => 450]);

        $this->actingAs($ctx['owner'])
            ->post(route('approvals.bulk-approve'), [
                'items' => [
                    ['type' => 'purchase', 'id' => $po->id],
                    ['type' => 'expense', 'id' => $exp->id],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $po->refresh();
        $exp->refresh();
        $ctx['account']->refresh();

        $this->assertEquals('approved', $po->approval_status);
        $this->assertEquals('ordered', $po->status);
        $this->assertEquals($ctx['owner']->id, $po->approved_by);

        $this->assertEquals('approved', $exp->approval_status);
        $this->assertEquals($ctx['owner']->id, $exp->approved_by);
        $this->assertEquals(9550.0, (float) $ctx['account']->current_balance);
    }

    public function test_bulk_reject_saves_reason_and_skips_already_approved(): void
    {
        $ctx = $this->createWorkspace();
        $pendingPo = $this->makePurchase($ctx);
        $approvedExp = $this->makeExpense($ctx, ['approval_status' => 'approved']);
        $pendingExp = $this->makeExpense($ctx);

        $this->actingAs($ctx['owner'])
            ->post(route('approvals.bulk-reject'), [
                'rejection_reason' => 'Missing supporting invoice',
                'items' => [
                    ['type' => 'purchase', 'id' => $pendingPo->id],
                    ['type' => 'expense', 'id' => $approvedExp->id],
                    ['type' => 'expense', 'id' => $pendingExp->id],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $pendingPo->refresh();
        $approvedExp->refresh();
        $pendingExp->refresh();

        $this->assertEquals('rejected', $pendingPo->approval_status);
        $this->assertEquals('Missing supporting invoice', $pendingPo->rejection_reason);
        $this->assertEquals('approved', $approvedExp->approval_status);
        $this->assertEquals('rejected', $pendingExp->approval_status);
        $this->assertEquals('Missing supporting invoice', $pendingExp->rejection_reason);
    }

    public function test_bulk_actions_ignore_other_teams_records(): void
    {
        $ctx = $this->createWorkspace();
        $otherCtx = $this->createWorkspace();
        $otherPo = $this->makePurchase($otherCtx);
        $otherExp = $this->makeExpense($otherCtx);

        $this->actingAs($ctx['owner'])
            ->post(route('approvals.bulk-approve'), [
                'items' => [
                    ['type' => 'purchase', 'id' => $otherPo->id],
                    ['type' => 'expense', 'id' => $otherExp->id],
                ],
            ])
            ->assertRedirect();

        $this->assertEquals('pending', $otherPo->fresh()->approval_status);
        $this->assertEquals('pending', $otherExp->fresh()->approval_status);
    }
}
