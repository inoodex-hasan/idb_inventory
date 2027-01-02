<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesApprovals;
use App\Http\Controllers\Concerns\AuthorizesEditWindow;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\Team;
use App\Services\FinancialAccountService;
use App\Services\HrService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ExpenseController extends Controller
{
    use AuthorizesApprovals;
    use AuthorizesEditWindow;
    use ResolvesPerPage;

    protected function resolveTeamId(): int
    {
        $user = Auth::user();
        $teamId = $user?->current_team_id ?? $user?->currentTeam?->id;
        if (!$teamId) {
            $firstTeam = Team::first();
            if ($firstTeam) {
                $teamId = (int) $firstTeam->id;
                if ($user) {
                    $user->forceFill(['current_team_id' => $teamId])->save();
                }
            }
        }
        return (int) ($teamId ?? 1);
    }

    public function index(Request $request, FinancialAccountService $accountService)
    {
        $teamId = $this->resolveTeamId();

        $search = $request->input('search');
        $categoryId = $request->input('category_id');
        $approvalStatus = $request->input('approval_status');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = Expense::where('team_id', $teamId)
            ->with(['category', 'employee', 'creator', 'approver:id,name', 'financialAccount'])
            ->when($request->filled('search'), function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('expense_number', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('vendor_or_payee', 'like', "%{$search}%")
                        ->orWhere('receipt_reference', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('category_id'), fn ($q) => $q->where('expense_category_id', $categoryId))
            ->when($request->filled('approval_status'), fn ($q) => $q->where('approval_status', $approvalStatus))
            ->when($request->filled('start_date'), fn ($q) => $q->whereDate('expense_date', '>=', $startDate))
            ->when($request->filled('end_date'), fn ($q) => $q->whereDate('expense_date', '<=', $endDate));

        $expenses = $this->paginateWithPerPage($query->latest('expense_date')->latest('id'), $request, 15);
        $expenses->getCollection()->transform(function (Expense $exp) {
            $exp->setAttribute('can_edit', $this->canEditRecord($exp, 'expenses'));
            return $exp;
        });

        $metrics = [
            'total_expenses' => (float) Expense::where('team_id', $teamId)->where('approval_status', 'approved')->sum('amount'),
            'this_month' => (float) Expense::where('team_id', $teamId)->where('approval_status', 'approved')->whereMonth('expense_date', now()->month)->whereYear('expense_date', now()->year)->sum('amount'),
            'count' => Expense::where('team_id', $teamId)->where('approval_status', 'approved')->count(),
            'pending_count' => Expense::where('team_id', $teamId)->where('approval_status', 'pending')->count(),
            'pending_amount' => (float) Expense::where('team_id', $teamId)->where('approval_status', 'pending')->sum('amount'),
        ];

        $categories = ExpenseCategory::where('team_id', $teamId)->where('is_active', true)->orderBy('name')->get();
        if ($categories->isEmpty()) {
            $defaults = [
                ['name' => 'Facility Rent & Leases', 'code' => 'EXP-RENT', 'description' => 'Warehouse, office, or showroom rentals'],
                ['name' => 'Utilities & Internet', 'code' => 'EXP-UTIL', 'description' => 'Electricity, water, gas, broadband connectivity'],
                ['name' => 'Equipment & Maintenance', 'code' => 'EXP-MAINT', 'description' => 'Machinery repair, tools, and servicing'],
                ['name' => 'Vehicle Fuel & Transport', 'code' => 'EXP-FUEL', 'description' => 'Delivery fleet fuel, tolls, and cargo transport'],
                ['name' => 'Office Supplies & Stationery', 'code' => 'EXP-OFFICE', 'description' => 'Paper, toner, packaging materials, and refreshments'],
                ['name' => 'Marketing & Advertising', 'code' => 'EXP-MKT', 'description' => 'Promotions, digital ads, and printing'],
            ];
            foreach ($defaults as $d) {
                ExpenseCategory::create([
                    'team_id' => $teamId,
                    'name' => $d['name'],
                    'code' => $d['code'],
                    'description' => $d['description'],
                    'is_active' => true,
                ]);
            }
            $categories = ExpenseCategory::where('team_id', $teamId)->where('is_active', true)->orderBy('name')->get();
        }
        $employees = Employee::where('team_id', $teamId)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'employee_code']);

        $accountService->ensureDefaultAccounts($teamId);
        $financialAccounts = $accountService->getActiveAccountsForTeam($teamId);

        return Inertia::render('Accounting/Expenses/Index', [
            'page_title' => 'Daily Business Expenses & Outflows',
            'expenses' => $expenses,
            'metrics' => $metrics,
            'categories' => $categories,
            'employees' => $employees,
            'financialAccounts' => $financialAccounts,
            'canApproveExpenses' => $this->canApproveExpenses(),
            'approvalRequired' => $this->expenseApprovalRequired(),
            'editWindow' => $this->resolveEditWindowRule('expenses'),
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId,
                'approval_status' => $approvalStatus,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'per_page' => (string) $this->resolvePerPage($request, 15),
            ],
        ]);
    }

    public function store(Request $request, HrService $service)
    {
        $teamId = $this->resolveTeamId();

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'expense_category_id' => ['nullable', Rule::exists('expense_categories', 'id')->where('team_id', $teamId)],
            'employee_id' => ['nullable', Rule::exists('employees', 'id')->where('team_id', $teamId)],
            'financial_account_id' => ['nullable', Rule::exists('financial_accounts', 'id')->where('team_id', $teamId)],
            'expense_date' => 'required|date',
            'payment_method' => 'nullable|string|max:100',
            'vendor_or_payee' => 'nullable|string|max:255',
            'receipt_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        $autoApprove = !$this->expenseApprovalRequired() || $this->canApproveExpenses();
        $expense = $service->recordExpense($validated, $autoApprove);

        $msg = $autoApprove
            ? "Expense {$expense->expense_number} recorded successfully."
            : "Expense {$expense->expense_number} submitted for approval.";

        return back()->with('success', $msg);
    }

    public function update(Request $request, Expense $expense)
    {
        $teamId = $this->resolveTeamId();
        abort_if($expense->team_id !== $teamId, 403);

        if (!$this->canEditRecord($expense, 'expenses')) {
            return back()->with('error', $this->editWindowErrorMessage('expenses'));
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01',
            'expense_category_id' => ['nullable', Rule::exists('expense_categories', 'id')->where('team_id', $teamId)],
            'employee_id' => ['nullable', Rule::exists('employees', 'id')->where('team_id', $teamId)],
            'financial_account_id' => ['nullable', Rule::exists('financial_accounts', 'id')->where('team_id', $teamId)],
            'expense_date' => 'required|date',
            'payment_method' => 'nullable|string|max:100',
            'vendor_or_payee' => 'nullable|string|max:255',
            'receipt_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($expense, $validated, $teamId) {
            $oldAmount = (float) $expense->amount;
            $oldAccountId = $expense->financial_account_id;
            $newAmount = max(0.01, (float) $validated['amount']);
            $newAccountId = $validated['financial_account_id'] ?? null;

            $newAccount = $newAccountId
                ? FinancialAccount::where('team_id', $teamId)->find($newAccountId)
                : null;

            // If approved and amount/account changed, reverse old withdrawal and apply new one
            if ($expense->isApproved() && ($oldAmount !== $newAmount || (int) $oldAccountId !== (int) $newAccount?->id)) {
                if ($oldAccountId) {
                    $oldAccount = FinancialAccount::where('team_id', $teamId)->find($oldAccountId);
                    if ($oldAccount) {
                        $oldAccount->deposit($oldAmount, [
                            'date' => now()->toDateString(),
                            'reference_type' => Expense::class,
                            'reference_id' => $expense->id,
                            'reference_number' => $expense->expense_number,
                            'description' => "Reversal for edited Expense #{$expense->expense_number}",
                        ]);
                    }
                }
                if ($newAccount) {
                    $newAccount->withdraw($newAmount, [
                        'date' => $validated['expense_date'],
                        'reference_type' => Expense::class,
                        'reference_id' => $expense->id,
                        'reference_number' => $expense->expense_number,
                        'description' => "Updated Expense #{$expense->expense_number}: {$validated['title']}",
                    ]);
                }
            }

            $updates = [
                'title' => $validated['title'],
                'amount' => $newAmount,
                'expense_category_id' => $validated['expense_category_id'] ?? null,
                'employee_id' => $validated['employee_id'] ?? null,
                'financial_account_id' => $newAccount?->id,
                'payment_method' => $newAccount ? $newAccount->name : ($validated['payment_method'] ?? $expense->payment_method),
                'expense_date' => $validated['expense_date'],
                'vendor_or_payee' => $validated['vendor_or_payee'] ?? null,
                'receipt_reference' => $validated['receipt_reference'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ];

            if ($expense->approval_status === 'rejected') {
                $updates['approval_status'] = 'pending';
                $updates['rejection_reason'] = null;
                $updates['approved_by'] = null;
                $updates['approved_at'] = null;
            }

            $expense->update($updates);
        });

        return back()->with('success', "Expense {$expense->expense_number} updated.");
    }

    public function approve(Expense $expense, HrService $service)
    {
        $teamId = $this->resolveTeamId();
        abort_if($expense->team_id !== $teamId, 403);
        abort_unless($this->canApproveExpenses(), 403, 'You do not have permission to approve expenses.');

        $service->approveExpense($expense, (int) Auth::id());

        return back()->with('success', "Expense {$expense->expense_number} approved.");
    }

    public function reject(Request $request, Expense $expense)
    {
        $teamId = $this->resolveTeamId();
        abort_if($expense->team_id !== $teamId, 403);
        abort_unless($this->canApproveExpenses(), 403, 'You do not have permission to reject expenses.');

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        $expense->update([
            'approval_status' => 'rejected',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'rejection_reason' => trim($validated['rejection_reason']),
        ]);

        return back()->with('success', "Expense {$expense->expense_number} rejected.");
    }

    public function destroy(Expense $expense)
    {
        $teamId = $this->resolveTeamId();
        abort_if($expense->team_id !== $teamId, 403);

        if ($expense->isApproved()) {
            abort_unless($this->canApproveExpenses(), 403, 'You do not have permission to delete approved expenses.');
        }

        $num = $expense->expense_number;

        \Illuminate\Support\Facades\DB::transaction(function () use ($expense, $teamId) {
            $locked = Expense::where('team_id', $teamId)->where('id', $expense->id)->lockForUpdate()->firstOrFail();

            if ($locked->isApproved() && $locked->financial_account_id) {
                $account = FinancialAccount::where('team_id', $teamId)->find($locked->financial_account_id);
                if ($account) {
                    $account->deposit((float) $locked->amount, [
                        'date' => now()->toDateString(),
                        'reference_type' => Expense::class,
                        'reference_id' => $locked->id,
                        'reference_number' => $locked->expense_number,
                        'description' => "Reversal for deleted Expense #{$locked->expense_number}: {$locked->title}",
                    ]);
                }
            }

            $locked->delete();
        });

        return back()->with('success', "Expense {$num} deleted.");
    }

    public function storeCategory(Request $request)
    {
        $teamId = $this->resolveTeamId();

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('expense_categories')->where('team_id', $teamId),
            ],
            'description' => 'nullable|string|max:500',
        ]);

        $category = ExpenseCategory::create([
            'team_id' => $teamId,
            'name' => $validated['name'],
            'code' => 'EXP-' . strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $validated['name']), 0, 6)),
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', "Expense category '{$category->name}' created successfully.");
    }

    public function destroyCategory(ExpenseCategory $expenseCategory)
    {
        $teamId = $this->resolveTeamId();
        abort_if($expenseCategory->team_id !== $teamId, 403);

        $name = $expenseCategory->name;
        $expenseCategory->delete();

        return back()->with('success', "Expense category '{$name}' deleted.");
    }
}
