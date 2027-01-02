<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesEcommerce;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Models\SalesOrder;
use App\Services\CourierService;
use App\Services\FraudCheckService;
use App\Services\OrderSmsService;
use App\Services\SalesOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class EcommerceOrderController extends Controller
{
    use AuthorizesEcommerce;
    use ResolvesPerPage;

    public function index(Request $request)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        $teamId = $user->current_team_id;
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));

        $query = SalesOrder::with(['customer:id,name,phone', 'warehouse:id,name'])
            ->where('team_id', $teamId)
            ->where('channel', 'ecommerce')
            ->latest('id');

        if ($status) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('order_tracking_code', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        $orders = $this->paginateWithPerPage($query, $request, 15);

        $customerIds = $orders->getCollection()->pluck('customer_id')->filter()->unique()->values();
        $ratioMap = [];
        if ($customerIds->isNotEmpty()) {
            $stats = SalesOrder::where('team_id', $teamId)
                ->whereIn('customer_id', $customerIds)
                ->selectRaw("customer_id, COUNT(*) as total, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as delivered, SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
                ->groupBy('customer_id')
                ->get()
                ->keyBy('customer_id');

            foreach ($stats as $cid => $row) {
                $total = (int) $row->total;
                $delivered = (int) $row->delivered;
                $ratioMap[$cid] = [
                    'total' => $total,
                    'delivered' => $delivered,
                    'cancelled' => (int) $row->cancelled,
                    'rate' => $total > 0 ? (int) round(($delivered / $total) * 100) : 100,
                ];
            }
        }

        $orders->getCollection()->transform(function (SalesOrder $order) use ($ratioMap) {
            $order->setAttribute('customer_ratio', $ratioMap[$order->customer_id] ?? ['total' => 1, 'delivered' => 0, 'cancelled' => 0, 'rate' => 100]);
            return $order;
        });

        $statusCounts = SalesOrder::where('team_id', $teamId)
            ->where('channel', 'ecommerce')
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [
            'all' => (int) $statusCounts->sum(),
            'draft' => (int) ($statusCounts['draft'] ?? 0),
            'confirmed' => (int) ($statusCounts['confirmed'] ?? 0),
            'dispatched' => (int) ($statusCounts['dispatched'] ?? 0),
            'completed' => (int) ($statusCounts['completed'] ?? 0),
            'cancelled' => (int) ($statusCounts['cancelled'] ?? 0),
        ];

        return Inertia::render('Ecommerce/Orders/Index', [
            'orders' => $orders,
            'counts' => $counts,
            'filters' => [
                'status' => $status,
                'search' => $search,
                'per_page' => (string) $this->resolvePerPage($request, 15),
            ],
        ]);
    }

    public function fraudCheck(SalesOrder $order, FraudCheckService $service)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        abort_if($order->team_id !== $user->current_team_id, 403);

        $order->loadMissing('customer:id,phone');
        $phone = (string) ($order->customer?->phone ?? '');

        return response()->json($service->check($phone));
    }

    public function updateNote(Request $request, SalesOrder $order)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        abort_if($order->team_id !== $user->current_team_id, 403);

        $validated = $request->validate([
            'notes' => 'nullable|string|max:1000',
        ]);

        $order->update(['notes' => $validated['notes'] ?? null]);

        return back()->with('success', "Order {$order->order_number} note updated.");
    }

    public function confirm(SalesOrder $order, SalesOrderService $service)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        $service->confirmOrder($order);
        return back()->with('success', "Online order {$order->order_number} confirmed and stock reserved.");
    }

    public function dispatch(SalesOrder $order, SalesOrderService $service)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        $service->dispatchOrder($order);
        return back()->with('success', "Online order {$order->order_number} dispatched.");
    }

    public function cancel(SalesOrder $order, SalesOrderService $service)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        $service->cancelOrder($order);
        return back()->with('success', "Online order {$order->order_number} cancelled and stock released.");
    }

    public function dispatchCourier(Request $request, SalesOrder $order, CourierService $courier)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        abort_if($order->team_id !== $user->current_team_id, 403);

        $validated = $request->validate([
            'provider' => 'required|in:steadfast,pathao,redx',
        ]);

        $result = $courier->dispatch($order, $validated['provider']);
        app(OrderSmsService::class)->sendDispatchNotification($order->fresh());

        return back()->with('success', "Dispatched via {$validated['provider']} (Tracking: {$result['tracking_code']}).");
    }

    public function trackCourier(SalesOrder $order, CourierService $courier)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();
        abort_if($order->team_id !== $user->current_team_id, 403);

        $result = $courier->track($order);

        return response()->json($result);
    }

    public function bulkConfirm(Request $request, SalesOrderService $service)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer',
        ]);

        $orders = SalesOrder::where('team_id', $user->current_team_id)
            ->where('channel', 'ecommerce')
            ->whereIn('id', $validated['ids'])
            ->where('status', 'draft')
            ->get();

        $confirmed = 0;
        $failed = 0;
        foreach ($orders as $order) {
            try {
                $service->confirmOrder($order);
                $confirmed++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $msg = "{$confirmed} order(s) confirmed.";
        if ($failed > 0) {
            $msg .= " {$failed} skipped/failed.";
        }

        return back()->with($confirmed > 0 ? 'success' : 'error', $msg);
    }

    public function bulkCourier(Request $request, CourierService $courier)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:50',
            'ids.*' => 'integer',
            'provider' => 'required|in:steadfast,pathao,redx',
        ]);

        $orders = SalesOrder::where('team_id', $user->current_team_id)
            ->where('channel', 'ecommerce')
            ->whereIn('id', $validated['ids'])
            ->whereNull('courier_provider')
            ->get();

        $sent = 0;
        $failed = 0;
        foreach ($orders as $order) {
            try {
                $courier->dispatch($order, $validated['provider']);
                app(OrderSmsService::class)->sendDispatchNotification($order->fresh());
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        $msg = "{$sent} order(s) sent to {$validated['provider']}.";
        if ($failed > 0) {
            $msg .= " {$failed} failed.";
        }

        return back()->with($sent > 0 ? 'success' : 'error', $msg);
    }

    public function bulkLabels(Request $request)
    {
        $this->authorizeEcommerce('manage-orders');
        $user = Auth::user();

        $rawIds = (string) $request->query('ids', '');
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawIds)))));
        abort_if(empty($ids), 400, 'No orders selected.');

        $orders = SalesOrder::with(['customer:id,name,phone,address', 'items.product:id,name,sku'])
            ->where('team_id', $user->current_team_id)
            ->where('channel', 'ecommerce')
            ->whereIn('id', array_slice($ids, 0, 100))
            ->orderByDesc('id')
            ->get();

        return view('ecommerce.bulk-labels', [
            'orders' => $orders,
            'storeName' => $user->currentTeam?->name ?? config('app.name'),
            'storePhone' => (string) \App\Models\SiteSetting::get('store_phone', ''),
            'currencySymbol' => $user->currentTeam?->currency_symbol ?? '৳',
        ]);
    }
}
