<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesEcommerce;
use App\Models\ContactMessage;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\ProductReview;
use App\Models\SiteSetting;
use App\Models\StorefrontBanner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class EcommerceMarketingController extends Controller
{
    use AuthorizesEcommerce;

    private function authorizeAdmin(): void
    {
        $this->authorizeEcommerce('manage-products');
    }

    public function index()
    {
        $this->authorizeAdmin();
        $teamId = Auth::user()->current_team_id;

        return Inertia::render('Ecommerce/Marketing/Index', [
            'banners' => StorefrontBanner::where('team_id', $teamId)->orderBy('sort_order')->latest('id')->get(),
            'coupons' => Coupon::where('team_id', $teamId)->latest('id')->get(),
            'subscribers' => NewsletterSubscriber::where('team_id', $teamId)->latest('id')->limit(100)->get(),
            'messages' => ContactMessage::where('team_id', $teamId)->latest('id')->limit(100)->get(),
            'reviews' => ProductReview::where('team_id', $teamId)->with('product:id,name,slug')->latest('id')->limit(100)->get(),
            'pages' => [
                'store_logo' => SiteSetting::get('store_logo', ''),
                'store_favicon' => SiteSetting::get('store_favicon', ''),
                'store_tagline' => SiteSetting::get('store_tagline', ''),
                'store_phone' => SiteSetting::get('store_phone', ''),
                'store_email' => SiteSetting::get('store_email', ''),
                'store_whatsapp' => SiteSetting::get('store_whatsapp', ''),
                'store_address' => SiteSetting::get('store_address', ''),
                'store_hours' => SiteSetting::get('store_hours', ''),
                'social_facebook' => SiteSetting::get('social_facebook', ''),
                'social_instagram' => SiteSetting::get('social_instagram', ''),
                'social_youtube' => SiteSetting::get('social_youtube', ''),
                'seo_default_title' => SiteSetting::get('seo_default_title', ''),
                'seo_default_description' => SiteSetting::get('seo_default_description', ''),
                'page_about' => SiteSetting::get('page_about', ''),
                'page_privacy_policy' => SiteSetting::get('page_privacy_policy', ''),
                'page_terms' => SiteSetting::get('page_terms', ''),
                'page_return_policy' => SiteSetting::get('page_return_policy', ''),
            ],
        ]);
    }

    public function storeBanner(Request $request)
    {
        $this->authorizeAdmin();
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'image' => 'nullable|string|max:1000|required_without:image_file',
            'image_file' => 'nullable|image|max:5120|required_without:image',
            'link_url' => 'nullable|string|max:1000',
            'position' => 'required|in:hero,promo,category',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $teamId = Auth::user()->current_team_id;
        $imagePath = $request->hasFile('image_file')
            ? app(\App\Services\ImageService::class)->storeAsWebp($request->file('image_file'), "banners/{$teamId}")
            : $validated['image'];

        StorefrontBanner::create([
            'team_id' => $teamId,
            'title' => $validated['title'],
            'subtitle' => $validated['subtitle'] ?? null,
            'image' => $imagePath,
            'link_url' => $validated['link_url'] ?? null,
            'position' => $validated['position'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => true,
        ]);

        return back()->with('success', 'Banner added.');
    }

    public function updateBanner(Request $request, StorefrontBanner $banner)
    {
        $this->authorizeAdmin();
        abort_if($banner->team_id !== Auth::user()->current_team_id, 403);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'image' => 'nullable|string|max:1000',
            'image_file' => 'nullable|image|max:5120',
            'link_url' => 'nullable|string|max:1000',
            'position' => 'required|in:hero,promo,category',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        $teamId = Auth::user()->current_team_id;
        $updates = [
            'title' => $validated['title'],
            'subtitle' => $validated['subtitle'] ?? null,
            'link_url' => $validated['link_url'] ?? null,
            'position' => $validated['position'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $banner->is_active,
        ];

        if ($request->hasFile('image_file')) {
            $updates['image'] = app(\App\Services\ImageService::class)->storeAsWebp($request->file('image_file'), "banners/{$teamId}");
        } elseif (!empty($validated['image'])) {
            $updates['image'] = $validated['image'];
        }

        $banner->update($updates);

        return back()->with('success', 'Banner updated.');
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

    public function updateCoupon(Request $request, Coupon $coupon)
    {
        $this->authorizeAdmin();
        abort_if($coupon->team_id !== Auth::user()->current_team_id, 403);

        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'type' => 'required|in:percent,fixed',
            'value' => 'required|numeric|min:0.01',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_uses' => 'nullable|integer|min:1',
            'expires_at' => 'nullable|date',
            'is_active' => 'nullable|boolean',
        ]);

        $coupon->update([
            'code' => strtoupper(trim($validated['code'])),
            'type' => $validated['type'],
            'value' => $validated['value'],
            'min_order_amount' => $validated['min_order_amount'] ?? 0,
            'max_uses' => $validated['max_uses'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $coupon->is_active,
        ]);

        return back()->with('success', 'Coupon updated.');
    }

    public function destroyCoupon(Coupon $coupon)
    {
        $this->authorizeAdmin();
        abort_if($coupon->team_id !== Auth::user()->current_team_id, 403);
        $coupon->delete();

        return back()->with('success', 'Coupon deleted.');
    }

    public function updatePages(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'store_logo_file' => ['nullable', 'image', 'max:3072'],
            'remove_store_logo' => ['nullable', 'boolean'],
            'store_favicon_file' => ['nullable', 'image', 'max:2048'],
            'remove_store_favicon' => ['nullable', 'boolean'],
            'store_tagline' => ['nullable', 'string', 'max:255'],
            'store_phone' => ['nullable', 'string', 'max:50'],
            'store_email' => ['nullable', 'email', 'max:255'],
            'store_whatsapp' => ['nullable', 'string', 'max:50'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'store_hours' => ['nullable', 'string', 'max:255'],
            'social_facebook' => ['nullable', 'url', 'max:500'],
            'social_instagram' => ['nullable', 'url', 'max:500'],
            'social_youtube' => ['nullable', 'url', 'max:500'],
            'seo_default_title' => ['nullable', 'string', 'max:255'],
            'seo_default_description' => ['nullable', 'string', 'max:500'],
            'page_about' => ['nullable', 'string', 'max:20000'],
            'page_privacy_policy' => ['nullable', 'string', 'max:20000'],
            'page_terms' => ['nullable', 'string', 'max:20000'],
            'page_return_policy' => ['nullable', 'string', 'max:20000'],
        ]);

        $teamId = Auth::user()->current_team_id;
        $imageService = app(\App\Services\ImageService::class);

        if ($request->hasFile('store_logo_file')) {
            SiteSetting::set('store_logo', $imageService->storeAsWebp($request->file('store_logo_file'), "branding/{$teamId}"));
        } elseif ($request->boolean('remove_store_logo')) {
            SiteSetting::set('store_logo', '');
        }

        if ($request->hasFile('store_favicon_file')) {
            SiteSetting::set('store_favicon', $imageService->storeAsWebp($request->file('store_favicon_file'), "branding/{$teamId}"));
        } elseif ($request->boolean('remove_store_favicon')) {
            SiteSetting::set('store_favicon', '');
        }

        foreach ([
            'store_tagline', 'store_phone', 'store_email', 'store_whatsapp',
            'store_address', 'store_hours', 'social_facebook', 'social_instagram',
            'social_youtube', 'seo_default_title', 'seo_default_description',
            'page_about', 'page_privacy_policy', 'page_terms', 'page_return_policy',
        ] as $key) {
            SiteSetting::set($key, (string) ($validated[$key] ?? ''));
        }

        Cache::forget('site_settings_shared_payload');

        return back()->with('success', 'Storefront pages & branding updated.');
    }

    public function updateMessageStatus(Request $request, ContactMessage $contactMessage)
    {
        $this->authorizeAdmin();
        abort_if($contactMessage->team_id !== Auth::user()->current_team_id, 403);

        $validated = $request->validate([
            'status' => 'required|in:new,read,replied',
        ]);

        $contactMessage->update(['status' => $validated['status']]);

        return back()->with('success', 'Message status updated.');
    }

    public function destroyMessage(ContactMessage $contactMessage)
    {
        $this->authorizeAdmin();
        abort_if($contactMessage->team_id !== Auth::user()->current_team_id, 403);
        $contactMessage->delete();

        return back()->with('success', 'Message deleted.');
    }

    public function toggleReviewApproval(ProductReview $review)
    {
        $this->authorizeAdmin();
        abort_if($review->team_id !== Auth::user()->current_team_id, 403);

        $review->update(['is_approved' => !$review->is_approved]);

        return back()->with('success', $review->is_approved ? 'Review approved.' : 'Review hidden.');
    }

    public function destroyReview(ProductReview $review)
    {
        $this->authorizeAdmin();
        abort_if($review->team_id !== Auth::user()->current_team_id, 403);
        $review->delete();

        return back()->with('success', 'Review deleted.');
    }
}
