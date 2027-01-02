<?php

namespace App\Http\Controllers;

use App\Exports\OnlineCustomersExport;
use App\Http\Controllers\Concerns\AuthorizesEcommerce;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Models\Customer;
use App\Models\SalesOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;

class EcommerceCustomerController extends Controller
{
    use AuthorizesEcommerce;
    use ResolvesPerPage;

    private function buildQuery(int $teamId, string $search, string $sort)
    {
        $orderAgg = DB::table('sales_orders')
            ->selectRaw("
                customer_id,
                COUNT(*) as orders_count,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_orders_count,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders_count,
                COALESCE(SUM(CASE WHEN status != 'cancelled' THEN total_amount ELSE 0 END), 0) as total_spent,
                MAX(order_date) as last_order_date
            ")
            ->where('team_id', $teamId)
            ->where('channel', 'ecommerce')
            ->whereNotNull('customer_id')
            ->whereNull('deleted_at')
            ->groupBy('customer_id');

        $query = Customer::query()
            ->where('customers.team_id', $teamId)
            ->joinSub($orderAgg, 'ecom', function ($join) {
                $join->on('customers.id', '=', 'ecom.customer_id');
            })
            ->select([
                'customers.id',
                'customers.name',
                'customers.phone',
                'customers.email',
                'customers.address',
                'ecom.orders_count',
                'ecom.completed_orders_count',
                'ecom.cancelled_orders_count',
                'ecom.total_spent',
                'ecom.last_order_date',
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('customers.name', 'like', "%{$search}%")
                    ->orWhere('customers.phone', 'like', "%{$search}%")
                    ->orWhere('customers.email', 'like', "%{$search}%");
            });
        }

        return match ($sort) {
            'spent' => $query->orderByDesc('ecom.total_spent')->orderByDesc('ecom.orders_count'),
            'recent' => $query->orderByDesc('ecom.last_order_date')->orderByDesc('customers.id'),
            default => $query->orderByDesc('ecom.orders_count')->orderByDesc('ecom.total_spent'),
        };
    }

    public function index(Request $request)
    {
        $this->authorizeEcommerce('manage-orders');
        $teamId = Auth::user()->current_team_id;
        $search = trim((string) $request->input('search', ''));
        $sort = $request->input('sort', 'orders');

        $customers = $this->paginateWithPerPage($this->buildQuery($teamId, $search, $sort), $request, 15);

        $summaryRows = SalesOrder::where('team_id', $teamId)
            ->where('channel', 'ecommerce')
            ->whereNotNull('customer_id')
            ->selectRaw("customer_id, COUNT(*) as cnt, COALESCE(SUM(CASE WHEN status != 'cancelled' THEN total_amount ELSE 0 END), 0) as rev")
            ->groupBy('customer_id')
            ->get();

        $metrics = [
            'total_customers' => $summaryRows->count(),
            'repeat_customers' => $summaryRows->where('cnt', '>', 1)->count(),
            'total_orders' => (int) $summaryRows->sum('cnt'),
            'total_revenue' => (float) $summaryRows->sum('rev'),
        ];

        return Inertia::render('Ecommerce/Customers/Index', [
            'customers' => $customers,
            'metrics' => $metrics,
            'filters' => [
                'search' => $search,
                'sort' => $sort,
                'per_page' => (string) $this->resolvePerPage($request, 15),
            ],
        ]);
    }

    public function export(Request $request)
    {
        $this->authorizeEcommerce('manage-orders');
        $teamId = Auth::user()->current_team_id;
        $search = trim((string) $request->input('search', ''));
        $sort = $request->input('sort', 'orders');

        $rows = $this->buildQuery($teamId, $search, $sort)->get();
        $filename = 'online-customers-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(new OnlineCustomersExport($rows), $filename);
    }

    public function exportPdf(Request $request)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        $team = $user->currentTeam;
        $teamId = $user->current_team_id;
        $search = trim((string) $request->input('search', ''));
        $sort = $request->input('sort', 'orders');

        $rows = $this->buildQuery($teamId, $search, $sort)->limit(1000)->get();
        $filename = 'online-customers-' . now()->format('Y-m-d') . '.pdf';

        $marginTop = $team?->report_bg_path ? ($team->report_margin_top ?? 42) : 12;
        $marginBottom = $team?->report_bg_path ? ($team->report_margin_bottom ?? 25) : 12;

        $pdf = PDF::loadView('pdf.online-customers', [
            'customers' => $rows,
            'team' => $team,
            'storeName' => $team?->name ?? config('app.name'),
            'currencySymbol' => $team?->currency_symbol ?? '৳',
            'search' => $search,
            'sort' => $sort,
        ], [], [
            'title' => 'Online-Customers-Report',
            'format' => 'A4',
            'margin_top' => $marginTop,
            'margin_bottom' => $marginBottom,
            'margin_left' => 12,
            'margin_right' => 12,
        ]);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
