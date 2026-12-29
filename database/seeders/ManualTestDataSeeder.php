<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ManualTestDataSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $team = Team::first();
        if (!$team) {
            $this->command->error('No team found in database. Please create an owner account first.');
            return;
        }

        $owner = $team->owner ?? User::find($team->user_id) ?? User::first();
        $warehouse = Warehouse::where('team_id', $team->id)->where('is_default', true)->first()
            ?? Warehouse::where('team_id', $team->id)->first();

        if (!$warehouse) {
            $warehouse = Warehouse::create([
                'team_id' => $team->id,
                'name' => 'Demo Main Warehouse',
                'code' => 'WH-DEMO',
                'is_default' => true,
                'is_active' => true,
            ]);
        }

        // Ensure permissions exist
        Permission::firstOrCreate(['name' => 'approve-purchases', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'approve-expenses', 'guard_name' => 'web']);

        // 1. Test Staff User (no approval permissions)
        $staff = User::firstOrCreate(
            ['email' => 'staff@demo.local'],
            [
                'name' => 'Demo Staff (No Approval)',
                'password' => Hash::make('password123'),
                'current_team_id' => $team->id,
                'warehouse_id' => $warehouse->id,
            ]
        );
        if (!$team->users()->where('users.id', $staff->id)->exists()) {
            $team->users()->attach($staff->id, [
                'role' => 'editor',
                'warehouse_id' => $warehouse->id,
            ]);
        }
        setPermissionsTeamId($team->id);
        $editorRole = Role::firstOrCreate([
            'name' => 'editor',
            'guard_name' => 'web',
            'team_id' => $team->id,
        ]);
        $staff->syncRoles([$editorRole]);

        // 2. Test Approver Staff User (granted approve-purchases & approve-expenses)
        $approver = User::firstOrCreate(
            ['email' => 'approver@demo.local'],
            [
                'name' => 'Demo Approver Staff',
                'password' => Hash::make('password123'),
                'current_team_id' => $team->id,
                'warehouse_id' => $warehouse->id,
            ]
        );
        if (!$team->users()->where('users.id', $approver->id)->exists()) {
            $team->users()->attach($approver->id, [
                'role' => 'editor',
                'warehouse_id' => $warehouse->id,
            ]);
        }
        $approver->syncRoles([$editorRole]);
        $approver->givePermissionTo(['approve-purchases', 'approve-expenses']);

        // 3. Supplier, Customer, Financial Account, Expense Category
        $supplier = Supplier::firstOrCreate(
            ['team_id' => $team->id, 'name' => 'DEMO Tech Supplier'],
            ['phone' => '01700001111', 'address' => 'Dhaka', 'is_active' => true]
        );

        $customer = Customer::firstOrCreate(
            ['team_id' => $team->id, 'name' => 'DEMO Rahim Customer'],
            ['phone' => '01700002222', 'email' => 'rahim@demo.local', 'is_active' => true]
        );

        $account = FinancialAccount::where('team_id', $team->id)->where('is_default', true)->first()
            ?? FinancialAccount::where('team_id', $team->id)->first();
        if (!$account) {
            $account = FinancialAccount::create([
                'team_id' => $team->id,
                'name' => 'Demo Cash Register',
                'type' => 'cash',
                'current_balance' => 50000,
                'is_default' => true,
                'is_active' => true,
            ]);
        }

        $expCategory = ExpenseCategory::firstOrCreate(
            ['team_id' => $team->id, 'name' => 'Demo Operations'],
            ['code' => 'EXP-DEMO', 'description' => 'Manual testing category', 'is_active' => true]
        );

        // 4. Serialized Product with 2 Variants for Warranty Testing
        $product = Product::firstOrCreate(
            ['team_id' => $team->id, 'sku' => 'DEMO-PHN-01'],
            [
                'name' => 'DEMO Smartphone Pro',
                'unit' => 'pcs',
                'cost_price' => 15000,
                'unit_price' => 20000,
                'is_serialized' => true,
                'warranty_days' => 365,
                'is_active' => true,
            ]
        );

        $varBlack = ProductVariant::firstOrCreate(
            ['team_id' => $team->id, 'product_id' => $product->id, 'sku' => 'DEMO-PHN-01-BLK'],
            ['name' => 'Black / 128GB']
        );

        $varWhite = ProductVariant::firstOrCreate(
            ['team_id' => $team->id, 'product_id' => $product->id, 'sku' => 'DEMO-PHN-01-WHT'],
            ['name' => 'White / 128GB']
        );

        StockLevel::updateOrCreate(
            ['team_id' => $team->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'product_variant_id' => $varBlack->id],
            ['quantity' => 3, 'reserved_quantity' => 0]
        );
        StockLevel::updateOrCreate(
            ['team_id' => $team->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'product_variant_id' => $varWhite->id],
            ['quantity' => 2, 'reserved_quantity' => 0]
        );

        // 5. Sales Orders (today, 2 days ago, 5 days ago) — great for Edit Window testing
        $saleSpecs = [
            ['num' => 'SO-DEMO-TODAY', 'daysAgo' => 0, 'status' => 'draft', 'price' => 20000],
            ['num' => 'SO-DEMO-2DAYS', 'daysAgo' => 2, 'status' => 'completed', 'price' => 20000],
            ['num' => 'SO-DEMO-5DAYS', 'daysAgo' => 5, 'status' => 'draft', 'price' => 20000],
        ];
        $createdSales = [];
        foreach ($saleSpecs as $spec) {
            $so = SalesOrder::firstOrCreate(
                ['team_id' => $team->id, 'order_number' => $spec['num']],
                [
                    'customer_id' => $customer->id,
                    'warehouse_id' => $warehouse->id,
                    'order_date' => now()->subDays($spec['daysAgo'])->toDateString(),
                    'status' => $spec['status'],
                    'payment_status' => 'unpaid',
                    'subtotal' => $spec['price'],
                    'total_amount' => $spec['price'],
                    'paid_amount' => 0,
                    'due_amount' => $spec['price'],
                    'notes' => "Demo sale created {$spec['daysAgo']} day(s) ago",
                ]
            );
            if ($so->items()->count() === 0) {
                $so->items()->create([
                    'team_id' => $team->id,
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'unit_price' => $spec['price'],
                    'subtotal' => $spec['price'],
                    'warranty_days' => 365,
                ]);
            }
            DB::table('sales_orders')->where('id', $so->id)->update([
                'created_at' => Carbon::now()->subDays($spec['daysAgo']),
            ]);
            $createdSales[$spec['num']] = $so;
        }

        // 6. Purchase Orders (pending, approved today, approved 3 days ago, rejected)
        $poSpecs = [
            ['num' => 'PO-DEMO-PENDING', 'daysAgo' => 0, 'status' => 'draft', 'approval' => 'pending', 'reason' => null],
            ['num' => 'PO-DEMO-APPROVED-0D', 'daysAgo' => 0, 'status' => 'ordered', 'approval' => 'approved', 'reason' => null],
            ['num' => 'PO-DEMO-APPROVED-3D', 'daysAgo' => 3, 'status' => 'ordered', 'approval' => 'approved', 'reason' => null],
            ['num' => 'PO-DEMO-REJECTED', 'daysAgo' => 1, 'status' => 'draft', 'approval' => 'rejected', 'reason' => 'Unit price above approved budget'],
        ];
        foreach ($poSpecs as $spec) {
            $po = PurchaseOrder::firstOrCreate(
                ['team_id' => $team->id, 'order_number' => $spec['num']],
                [
                    'supplier_id' => $supplier->id,
                    'warehouse_id' => $warehouse->id,
                    'order_date' => now()->subDays($spec['daysAgo'])->toDateString(),
                    'status' => $spec['status'],
                    'approval_status' => $spec['approval'],
                    'approved_by' => $spec['approval'] !== 'pending' ? $owner?->id : null,
                    'approved_at' => $spec['approval'] !== 'pending' ? now() : null,
                    'rejection_reason' => $spec['reason'],
                    'subtotal' => 30000,
                    'total_amount' => 30000,
                    'paid_amount' => 0,
                    'due_amount' => 30000,
                    'notes' => "Demo PO ({$spec['approval']}, {$spec['daysAgo']}d ago)",
                ]
            );
            if ($po->items()->count() === 0) {
                $po->items()->create([
                    'team_id' => $team->id,
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_cost' => 15000,
                    'subtotal' => 30000,
                ]);
            }
            DB::table('purchase_orders')->where('id', $po->id)->update([
                'created_at' => Carbon::now()->subDays($spec['daysAgo']),
            ]);
        }

        // 7. Expenses (pending today, approved today, approved 3 days ago, rejected)
        $expSpecs = [
            ['num' => 'EXP-DEMO-PENDING', 'title' => 'DEMO Office Electricity (Pending)', 'amount' => 1200, 'daysAgo' => 0, 'approval' => 'pending', 'reason' => null],
            ['num' => 'EXP-DEMO-TODAY', 'title' => 'DEMO Courier Bill (Approved Today)', 'amount' => 450, 'daysAgo' => 0, 'approval' => 'approved', 'reason' => null],
            ['num' => 'EXP-DEMO-3DAYS', 'title' => 'DEMO Internet Bill (3 Days Old)', 'amount' => 1500, 'daysAgo' => 3, 'approval' => 'approved', 'reason' => null],
            ['num' => 'EXP-DEMO-REJECTED', 'title' => 'DEMO Unapproved Lunch (Rejected)', 'amount' => 800, 'daysAgo' => 1, 'approval' => 'rejected', 'reason' => 'Missing receipt attachment'],
        ];
        foreach ($expSpecs as $spec) {
            $exp = Expense::firstOrCreate(
                ['team_id' => $team->id, 'expense_number' => $spec['num']],
                [
                    'expense_category_id' => $expCategory->id,
                    'financial_account_id' => $account->id,
                    'title' => $spec['title'],
                    'amount' => $spec['amount'],
                    'expense_date' => now()->subDays($spec['daysAgo'])->toDateString(),
                    'payment_method' => $account->name,
                    'vendor_or_payee' => 'Demo Payee',
                    'created_by' => $staff->id,
                    'approval_status' => $spec['approval'],
                    'approved_by' => $spec['approval'] !== 'pending' ? $owner?->id : null,
                    'approved_at' => $spec['approval'] !== 'pending' ? now() : null,
                    'rejection_reason' => $spec['reason'],
                ]
            );
            DB::table('expenses')->where('id', $exp->id)->update([
                'created_at' => Carbon::now()->subDays($spec['daysAgo']),
            ]);
        }

        // 8. Warranty Serials (all statuses & both variants)
        $mainSale = $createdSales['SO-DEMO-2DAYS'];
        $serialSpecs = [
            // In-stock replacements (Black & White)
            ['sn' => 'DEMO-BLK-STOCK-1', 'var' => $varBlack->id, 'status' => 'in_stock', 'exp' => null, 'notes' => 'Available replacement (Black)'],
            ['sn' => 'DEMO-BLK-STOCK-2', 'var' => $varBlack->id, 'status' => 'in_stock', 'exp' => null, 'notes' => 'Available replacement (Black)'],
            ['sn' => 'DEMO-BLK-STOCK-3', 'var' => $varBlack->id, 'status' => 'in_stock', 'exp' => null, 'notes' => 'Try marking this in-stock unit defective'],
            ['sn' => 'DEMO-WHT-STOCK-1', 'var' => $varWhite->id, 'status' => 'in_stock', 'exp' => null, 'notes' => 'Available replacement (White)'],
            ['sn' => 'DEMO-WHT-STOCK-2', 'var' => $varWhite->id, 'status' => 'in_stock', 'exp' => null, 'notes' => 'Available replacement (White)'],
            // Sold warranty states
            ['sn' => 'DEMO-BLK-ACTIVE', 'var' => $varBlack->id, 'status' => 'sold', 'exp' => Carbon::today()->addDays(180), 'notes' => 'Active warranty (6 months left)'],
            ['sn' => 'DEMO-BLK-EXPIRING', 'var' => $varBlack->id, 'status' => 'sold', 'exp' => Carbon::today()->addDays(15), 'notes' => 'Expiring soon (15 days left)'],
            ['sn' => 'DEMO-WHT-TODAY', 'var' => $varWhite->id, 'status' => 'sold', 'exp' => Carbon::today(), 'notes' => 'Expires today (still Active)'],
            ['sn' => 'DEMO-BLK-EXPIRED', 'var' => $varBlack->id, 'status' => 'sold', 'exp' => Carbon::today()->subDays(10), 'notes' => 'Expired 10 days ago (test override)'],
            // Already defective
            ['sn' => 'DEMO-DEFECTIVE-1', 'var' => $varBlack->id, 'status' => 'defective', 'exp' => Carbon::today()->addDays(90), 'notes' => 'Defective: Dead motherboard'],
        ];

        foreach ($serialSpecs as $spec) {
            ProductSerial::firstOrCreate(
                ['team_id' => $team->id, 'serial_number' => $spec['sn']],
                [
                    'product_id' => $product->id,
                    'product_variant_id' => $spec['var'],
                    'warehouse_id' => $warehouse->id,
                    'status' => $spec['status'],
                    'customer_id' => $spec['status'] === 'in_stock' ? null : $customer->id,
                    'sales_order_id' => $spec['status'] === 'in_stock' ? null : $mainSale->id,
                    'sold_at' => $spec['status'] === 'in_stock' ? null : Carbon::now()->subDays(2),
                    'warranty_days' => 365,
                    'warranty_expires_at' => $spec['exp'],
                    'notes' => $spec['notes'],
                ]
            );
        }

        $this->command->info('Manual test data seeded successfully!');
        $this->command->line('  Staff login (no approval):    staff@demo.local / password123');
        $this->command->line('  Approver login (has perms):   approver@demo.local / password123');
    }
}
