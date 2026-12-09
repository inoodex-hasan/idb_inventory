<?php

namespace App\Http\Controllers;

use App\Models\BlockedCustomer;
use App\Models\IncompleteCheckout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class EcommerceProtectionController extends Controller
{
    private function authorizeAdmin(): void
    {
        $user = Auth::user();
        abort_unless(
            $user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-orders'),
            403
        );
    }

    public function incompleteCheckouts(Request $request)
    {
        $this->authorizeAdmin();
        $teamId = Auth::user()->current_team_id;
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));

        $query = IncompleteCheckout::where('team_id', $teamId)->latest('id');

        if ($status) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('customer_phone', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%");
            });
        }

        return Inertia::render('Ecommerce/IncompleteCheckouts', [
            'checkouts' => $query->paginate(20)->withQueryString(),
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }

    public function updateIncompleteStatus(Request $request, IncompleteCheckout $incompleteCheckout)
    {
        $this->authorizeAdmin();
        abort_if($incompleteCheckout->team_id !== Auth::user()->current_team_id, 403);

        $validated = $request->validate([
            'status' => 'required|in:pending,contacted,converted,discarded',
            'notes' => 'nullable|string|max:1000',
        ]);

        $incompleteCheckout->update($validated);

        return back()->with('success', 'Incomplete checkout updated.');
    }

    public function destroyIncomplete(IncompleteCheckout $incompleteCheckout)
    {
        $this->authorizeAdmin();
        abort_if($incompleteCheckout->team_id !== Auth::user()->current_team_id, 403);
        $incompleteCheckout->delete();

        return back()->with('success', 'Incomplete checkout deleted.');
    }

    public function blockedCustomers(Request $request)
    {
        $this->authorizeAdmin();
        $teamId = Auth::user()->current_team_id;
        $search = trim((string) $request->input('search', ''));

        $query = BlockedCustomer::with('blocker:id,name')
            ->where('team_id', $teamId)
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('phone', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%");
            });
        }

        return Inertia::render('Ecommerce/BlockedCustomers', [
            'blocked' => $query->paginate(20)->withQueryString(),
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function storeBlockedCustomer(Request $request)
    {
        $this->authorizeAdmin();
        $validated = $request->validate([
            'phone' => 'nullable|string|max:30|required_without:ip_address',
            'ip_address' => 'nullable|ip|required_without:phone',
            'reason' => 'nullable|string|max:500',
        ]);

        BlockedCustomer::create([
            'team_id' => Auth::user()->current_team_id,
            'phone' => $validated['phone'] ?? null,
            'ip_address' => $validated['ip_address'] ?? null,
            'reason' => $validated['reason'] ?? null,
            'blocked_by' => Auth::id(),
            'is_active' => true,
        ]);

        return back()->with('success', 'Customer added to blocklist.');
    }

    public function toggleBlockedCustomer(BlockedCustomer $blockedCustomer)
    {
        $this->authorizeAdmin();
        abort_if($blockedCustomer->team_id !== Auth::user()->current_team_id, 403);
        $blockedCustomer->update(['is_active' => !$blockedCustomer->is_active]);

        return back()->with('success', 'Block status updated.');
    }

    public function destroyBlockedCustomer(BlockedCustomer $blockedCustomer)
    {
        $this->authorizeAdmin();
        abort_if($blockedCustomer->team_id !== Auth::user()->current_team_id, 403);
        $blockedCustomer->delete();

        return back()->with('success', 'Removed from blocklist.');
    }
}
