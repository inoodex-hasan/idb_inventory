<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesApprovals;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\HrService;
use App\Services\PurchaseOrderService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class ApprovalController extends Controller
{
    use AuthorizesApprovals;

    public function index(Request $request)
    {
        $teamId = Auth::user()->current_team_id;
        $canPurchases = $this->canApprovePurchases();
        $canExpenses = $this->canApproveExpenses();

        abort_unless($canPurchases || $canExpenses, 403, 'You do not have permission to access the approval center.');

        $requestedCategory = (string) $request->input('category', 'all');
        $allowedCategories = ['all'];
        if ($canPurchases) {
            $allowedCategories[] = 'purchases';
        }
        if ($canExpenses) {
            $allowedCategories[] = 'expenses';
        }
        $category = in_array($requestedCategory, $allowedCategories, true) ? $requestedCategory : 'all';

        if ($category === 'all' && $canPurchases && !$canExpenses) {
            $category = 'purchases';
        } elseif ($category === 'all' && $canExpenses && !$canPurchases) {
            $category = 'expenses';
        }

        $status = (string) $request->input('status', 'pending');
        if (!in_array($status, ['pending', 'approved', 'rejected', 'all'], true)) {
            $status = 'pending';
        }

        $datePreset = (string) $request->input('date_preset', 'all_time');
        if (!in_array($datePreset, ['all_time', 'today', 'this_week', 'this_month', 'last_month', 'this_year', 'custom'], true)) {
            $datePreset = 'all_time';
        }

        [$dateFrom, $dateTo] = $this->resolveDateRange(
            $datePreset,
            $request->input('date_from'),
            $request->input('date_to')
        );

        $search = trim((string) $request->input('search', ''));
        $supplierId = $request->filled('supplier_id') ? (int) $request->input('supplier_id') : null;
        $expenseCategoryId = $request->filled('expense_category_id') ? (int) $request->input('expense_category_id') : null;

        // Global pending KPI metrics (always independent of status filter)
        $pendingPurchasesCount = 0;
        $pendingPurchasesAmount = 0.0;
        if ($canPurchases) {
            $purchaseStats = PurchaseOrder::where('team_id', $teamId)
                ->where('approval_status', 'pending')
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total_amount), 0) as total')
                ->first();
            $pendingPurchasesCount = (int) ($purchaseStats->cnt ?? 0);
            $pendingPurchasesAmount = (float) ($purchaseStats->total ?? 0);
        }

        $pendingExpensesCount = 0;
        $pendingExpensesAmount = 0.0;
        if ($canExpenses) {
            $expenseStats = Expense::where('team_id', $teamId)
                ->where('approval_status', 'pending')
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total')
                ->first();
            $pendingExpensesCount = (int) ($expenseStats->cnt ?? 0);
            $pendingExpensesAmount = (float) ($expenseStats->total ?? 0);
        }

        $purchases = null;
        $purchasesFilteredTotal = 0.0;
        $purchasesFilteredCount = 0;
        if ($canPurchases && in_array($category, ['all', 'purchases'], true)) {
            $pQuery = PurchaseOrder::with(['supplier:id,name', 'warehouse:id,name', 'creator:id,name', 'approver:id,name'])
                ->where('team_id', $teamId)
                ->when($status !== 'all', fn ($q) => $q->where('approval_status', $status))
                ->when($dateFrom, fn ($q) => $q->whereDate('order_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('order_date', '<=', $dateTo))
                ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('order_number', 'like', "%{$search}%")
                            ->orWhere('notes', 'like', "%{$search}%")
                            ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
                    });
                });

            $pStats = (clone $pQuery)->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total_amount), 0) as total')->first();
            $purchasesFilteredCount = (int) ($pStats->cnt ?? 0);
            $purchasesFilteredTotal = (float) ($pStats->total ?? 0);

            $pQuery->orderByDesc('order_date')->orderByDesc('id');

            $purchases = $category === 'purchases'
                ? $pQuery->paginate(20)->withQueryString()
                : $pQuery->limit(50)->get();
        }

        $expenses = null;
        $expensesFilteredTotal = 0.0;
        $expensesFilteredCount = 0;
        if ($canExpenses && in_array($category, ['all', 'expenses'], true)) {
            $eQuery = Expense::with(['category:id,name', 'financialAccount:id,name', 'employee:id,name', 'creator:id,name', 'approver:id,name'])
                ->where('team_id', $teamId)
                ->when($status !== 'all', fn ($q) => $q->where('approval_status', $status))
                ->when($dateFrom, fn ($q) => $q->whereDate('expense_date', '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate('expense_date', '<=', $dateTo))
                ->when($expenseCategoryId, fn ($q) => $q->where('expense_category_id', $expenseCategoryId))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('expense_number', 'like', "%{$search}%")
                            ->orWhere('title', 'like', "%{$search}%")
                            ->orWhere('vendor_or_payee', 'like', "%{$search}%")
                            ->orWhere('notes', 'like', "%{$search}%")
                            ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                    });
                });

            $eStats = (clone $eQuery)->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total')->first();
            $expensesFilteredCount = (int) ($eStats->cnt ?? 0);
            $expensesFilteredTotal = (float) ($eStats->total ?? 0);

            $eQuery->orderByDesc('expense_date')->orderByDesc('id');

            $expenses = $category === 'expenses'
                ? $eQuery->paginate(20)->withQueryString()
                : $eQuery->limit(50)->get();
        }

        $suppliers = $canPurchases
            ? Supplier::where('team_id', $teamId)->orderBy('name')->get(['id', 'name'])
            : collect();

        $expenseCategories = $canExpenses
            ? ExpenseCategory::where('team_id', $teamId)->orderBy('name')->get(['id', 'name'])
            : collect();

        return Inertia::render('Approvals/Index', [
            'purchases' => $purchases,
            'expenses' => $expenses,
            'suppliers' => $suppliers,
            'expenseCategories' => $expenseCategories,
            'metrics' => [
                'total_pending_count' => $pendingPurchasesCount + $pendingExpensesCount,
                'total_pending_amount' => $pendingPurchasesAmount + $pendingExpensesAmount,
                'pending_purchases_count' => $pendingPurchasesCount,
                'pending_purchases_amount' => $pendingPurchasesAmount,
                'pending_expenses_count' => $pendingExpensesCount,
                'pending_expenses_amount' => $pendingExpensesAmount,
                'filtered_purchases_count' => $purchasesFilteredCount,
                'filtered_purchases_amount' => $purchasesFilteredTotal,
                'filtered_expenses_count' => $expensesFilteredCount,
                'filtered_expenses_amount' => $expensesFilteredTotal,
            ],
            'filters' => [
                'category' => $category,
                'status' => $status,
                'date_preset' => $datePreset,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'supplier_id' => $supplierId ? (string) $supplierId : '',
                'expense_category_id' => $expenseCategoryId ? (string) $expenseCategoryId : '',
                'search' => $search,
            ],
            'canApprovePurchases' => $canPurchases,
            'canApproveExpenses' => $canExpenses,
        ]);
    }

    public function bulkApprove(Request $request, PurchaseOrderService $purchaseService, HrService $hrService)
    {
        $teamId = Auth::user()->current_team_id;
        $userId = (int) Auth::id();
        $canPurchases = $this->canApprovePurchases();
        $canExpenses = $this->canApproveExpenses();

        abort_unless($canPurchases || $canExpenses, 403, 'You do not have permission to approve records.');

        $validated = $request->validate([
            'items' => 'required|array|min:1|max:200',
            'items.*.type' => 'required|in:purchase,expense',
            'items.*.id' => 'required|integer',
        ]);

        $approvedCount = 0;
        $skippedCount = 0;
        $failedCount = 0;

        foreach ($validated['items'] as $entry) {
            $type = $entry['type'];
            $id = (int) $entry['id'];

            if ($type === 'purchase') {
                if (!$canPurchases) {
                    $skippedCount++;
                    continue;
                }

                try {
                    $approved = DB::transaction(function () use ($teamId, $id, $userId, $purchaseService) {
                        $order = PurchaseOrder::where('team_id', $teamId)
                            ->where('id', $id)
                            ->lockForUpdate()
                            ->first();

                        if (!$order || $order->isApproved()) {
                            return false;
                        }

                        $order->update([
                            'approval_status' => 'approved',
                            'approved_by' => $userId,
                            'approved_at' => now(),
                            'rejection_reason' => null,
                        ]);

                        if ($order->status === 'draft') {
                            $purchaseService->markAsOrdered($order);
                        }

                        return true;
                    });
                    if ($approved) {
                        $approvedCount++;
                    } else {
                        $skippedCount++;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Bulk purchase approval failed', ['id' => $id, 'error' => $e->getMessage()]);
                    $failedCount++;
                }
            } elseif ($type === 'expense') {
                if (!$canExpenses) {
                    $skippedCount++;
                    continue;
                }

                $expense = Expense::where('team_id', $teamId)->find($id);
                if (!$expense || $expense->isApproved()) {
                    $skippedCount++;
                    continue;
                }

                try {
                    $hrService->approveExpense($expense, $userId);
                    $approvedCount++;
                } catch (\Throwable $e) {
                    Log::warning('Bulk expense approval failed', ['id' => $id, 'error' => $e->getMessage()]);
                    $failedCount++;
                }
            }
        }

        if ($approvedCount === 0 && $failedCount > 0) {
            return redirect()->back()->with('error', "Could not approve selected items ({$failedCount} failed).");
        }

        $parts = ["Approved {$approvedCount} item(s)."];
        if ($skippedCount > 0) {
            $parts[] = "{$skippedCount} skipped.";
        }
        if ($failedCount > 0) {
            $parts[] = "{$failedCount} failed.";
        }

        $flashType = ($failedCount > 0) ? 'warning' : 'success';
        return redirect()->back()->with($flashType, implode(' ', $parts));
    }

    public function bulkReject(Request $request)
    {
        $teamId = Auth::user()->current_team_id;
        $userId = (int) Auth::id();
        $canPurchases = $this->canApprovePurchases();
        $canExpenses = $this->canApproveExpenses();

        abort_unless($canPurchases || $canExpenses, 403, 'You do not have permission to reject records.');

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
            'items' => 'required|array|min:1|max:200',
            'items.*.type' => 'required|in:purchase,expense',
            'items.*.id' => 'required|integer',
        ]);

        $reason = trim($validated['rejection_reason']);
        $rejectedCount = 0;
        $skippedCount = 0;

        foreach ($validated['items'] as $entry) {
            $type = $entry['type'];
            $id = (int) $entry['id'];

            if ($type === 'purchase') {
                if (!$canPurchases) {
                    $skippedCount++;
                    continue;
                }

                $rejected = DB::transaction(function () use ($teamId, $id, $userId, $reason) {
                    $order = PurchaseOrder::where('team_id', $teamId)
                        ->where('id', $id)
                        ->lockForUpdate()
                        ->first();

                    if (!$order || $order->approval_status !== 'pending') {
                        return false;
                    }

                    $order->update([
                        'approval_status' => 'rejected',
                        'approved_by' => $userId,
                        'approved_at' => now(),
                        'rejection_reason' => $reason,
                    ]);

                    return true;
                });

                $rejected ? $rejectedCount++ : $skippedCount++;
            } elseif ($type === 'expense') {
                if (!$canExpenses) {
                    $skippedCount++;
                    continue;
                }

                $rejected = DB::transaction(function () use ($teamId, $id, $userId, $reason) {
                    $expense = Expense::where('team_id', $teamId)
                        ->where('id', $id)
                        ->lockForUpdate()
                        ->first();

                    if (!$expense || $expense->approval_status !== 'pending') {
                        return false;
                    }

                    $expense->update([
                        'approval_status' => 'rejected',
                        'approved_by' => $userId,
                        'approved_at' => now(),
                        'rejection_reason' => $reason,
                    ]);

                    return true;
                });

                $rejected ? $rejectedCount++ : $skippedCount++;
            }
        }

        $msg = "Rejected {$rejectedCount} item(s).";
        if ($skippedCount > 0) {
            $msg .= " {$skippedCount} skipped.";
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Resolve start/end date strings (Y-m-d) from a preset or custom input.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveDateRange(string $preset, ?string $customFrom, ?string $customTo): array
    {
        $now = Carbon::now();

        return match ($preset) {
            'today' => [$now->toDateString(), $now->toDateString()],
            'this_week' => [$now->copy()->startOfWeek()->toDateString(), $now->copy()->endOfWeek()->toDateString()],
            'this_month' => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()],
            'last_month' => [$now->copy()->subMonth()->startOfMonth()->toDateString(), $now->copy()->subMonth()->endOfMonth()->toDateString()],
            'this_year' => [$now->copy()->startOfYear()->toDateString(), $now->copy()->endOfYear()->toDateString()],
            'custom' => [
                $customFrom ? Carbon::parse($customFrom)->toDateString() : null,
                $customTo ? Carbon::parse($customTo)->toDateString() : null,
            ],
            default => [null, null],
        };
    }
}
