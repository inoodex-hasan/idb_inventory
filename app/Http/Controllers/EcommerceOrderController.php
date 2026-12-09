<?php

namespace App\Http\Controllers;

use App\Models\SalesOrder;
use App\Services\CourierService;
use App\Services\SalesOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class EcommerceOrderController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $team = $user->currentTeam;
        abort_unless($user->ownsTeam($team) || $user->hasRole(['owner', 'admin']) || $user->can('manage-orders'), 403);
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

        $orders = $query->paginate(20)->withQueryString();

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
            ],
        ]);
    }

    public function confirm(SalesOrder $order, SalesOrderService $service)
    {
        $user = Auth::user();
        abort_unless($user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-orders'), 403);
        $service->confirmOrder($order);
        return back()->with('success', "Online order {$order->order_number} confirmed and stock reserved.");
    }

    public function dispatch(SalesOrder $order, SalesOrderService $service)
    {
        $user = Auth::user();
        abort_unless($user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-orders'), 403);
        $service->dispatchOrder($order);
        return back()->with('success', "Online order {$order->order_number} dispatched.");
    }

    public function cancel(SalesOrder $order, SalesOrderService $service)
    {
        $user = Auth::user();
        abort_unless($user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-orders'), 403);
        $service->cancelOrder($order);
        return back()->with('success', "Online order {$order->order_number} cancelled and stock released.");
    }

    public function dispatchCourier(Request $request, SalesOrder $order, CourierService $courier)
    {
        $user = Auth::user();
        abort_unless($user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-orders'), 403);
        abort_if($order->team_id !== $user->current_team_id, 403);

        $validated = $request->validate([
            'provider' => 'required|in:steadfast,pathao,redx',
        ]);

        $result = $courier->dispatch($order, $validated['provider']);

        return back()->with('success', "Dispatched via {$validated['provider']} (Tracking: {$result['tracking_code']}).");
    }

    public function trackCourier(SalesOrder $order, CourierService $courier)
    {
        $user = Auth::user();
        abort_unless($user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-orders'), 403);
        abort_if($order->team_id !== $user->current_team_id, 403);

        $result = $courier->track($order);

        return response()->json($result);
    }
}
