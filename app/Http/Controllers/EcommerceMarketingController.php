<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\StorefrontBanner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class EcommerceMarketingController extends Controller
{
    private function authorizeAdmin(): void
    {
        $user = Auth::user();
        abort_unless(
            $user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-products'),
            403
        );
    }

    public function index()
    {
        $this->authorizeAdmin();
        $teamId = Auth::user()->current_team_id;

        return Inertia::render('Ecommerce/Marketing/Index', [
            'banners' => StorefrontBanner::where('team_id', $teamId)->orderBy('sort_order')->latest('id')->get(),
            'coupons' => Coupon::where('team_id', $teamId)->latest('id')->get(),
            'subscribers' => NewsletterSubscriber::where('team_id', $teamId)->latest('id')->limit(100)->get(),
        ]);
    }

    public function storeBanner(Request $request)
    {
        $this->authorizeAdmin();
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'image' => 'required|string|max:1000',
            'link_url' => 'nullable|string|max:1000',
            'position' => 'required|in:hero,promo,category',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        StorefrontBanner::create(array_merge($validated, [
            'team_id' => Auth::user()->current_team_id,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => true,
        ]));

        return back()->with('success', 'Banner added.');
    }

    public function destroyBanner(StorefrontBanner $banner)
    {
        $this->authorizeAdmin();
        abort_if($banner->team_id !== Auth::user()->current_team_id, 403);
        $banner->delete();

        return back()->with('success', 'Banner removed.');
    }

    public function storeCoupon(Request $request)
    {
        $this->authorizeAdmin();
        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'type' => 'required|in:percent,fixed',
            'value' => 'required|numeric|min:0.01',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_uses' => 'nullable|integer|min:1',
            'expires_at' => 'nullable|date',
        ]);

        Coupon::create([
            'team_id' => Auth::user()->current_team_id,
            'code' => strtoupper(trim($validated['code'])),
            'type' => $validated['type'],
            'value' => $validated['value'],
            'min_order_amount' => $validated['min_order_amount'] ?? 0,
            'max_uses' => $validated['max_uses'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', 'Coupon created.');
    }

    public function destroyCoupon(Coupon $coupon)
    {
        $this->authorizeAdmin();
        abort_if($coupon->team_id !== Auth::user()->current_team_id, 403);
        $coupon->delete();

        return back()->with('success', 'Coupon deleted.');
    }
}
