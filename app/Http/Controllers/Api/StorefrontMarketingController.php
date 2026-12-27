<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\StorefrontBanner;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontMarketingController extends Controller
{
    private function teamId(): int
    {
        return (int) (Team::first()?->id ?? 1);
    }

    public function banners(Request $request): JsonResponse
    {
        $query = StorefrontBanner::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderByDesc('id');

        $position = $request->filled('position') ? $request->string('position')->toString() : null;
        if ($position !== null) {
            $query->where('position', $position);
        }

        $banners = $query->get(['id', 'title', 'subtitle', 'image', 'link_url', 'position', 'sort_order'])
            ->map(fn (StorefrontBanner $b) => [
                'id' => $b->id,
                'title' => $b->title,
                'subtitle' => $b->subtitle,
                'image_url' => $b->image
                    ? (str_starts_with($b->image, 'http://') || str_starts_with($b->image, 'https://') ? $b->image : '/storage/' . ltrim($b->image, '/'))
                    : null,
                'link_url' => $b->link_url,
                'position' => $b->position,
                'sort_order' => (int) $b->sort_order,
            ]);

        return response()->json([
            'data' => $banners,
            'meta' => [
                'total' => $banners->count(),
                'position' => $position,
            ],
        ]);
    }

    public function validateCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'subtotal' => 'required|numeric|min:0',
        ]);

        $coupon = Coupon::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('code', strtoupper(trim($validated['code'])))
            ->where('is_active', true)
            ->first();

        if (!$coupon) {
            return response()->json(['valid' => false, 'message' => 'Invalid coupon code.'], 422);
        }

        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            return response()->json(['valid' => false, 'message' => 'This coupon has expired.'], 422);
        }

        if ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses) {
            return response()->json(['valid' => false, 'message' => 'Coupon usage limit reached.'], 422);
        }

        $subtotal = (float) $validated['subtotal'];
        if ($subtotal < (float) $coupon->min_order_amount) {
            return response()->json([
                'valid' => false,
                'message' => 'Minimum order amount is ' . number_format((float) $coupon->min_order_amount, 2),
            ], 422);
        }

        $discount = $coupon->type === 'percent'
            ? round($subtotal * ((float) $coupon->value / 100), 2)
            : min($subtotal, (float) $coupon->value);

        return response()->json([
            'valid' => true,
            'code' => $coupon->code,
            'type' => $coupon->type,
            'value' => (float) $coupon->value,
            'discount_amount' => $discount,
        ]);
    }

    public function subscribeNewsletter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        NewsletterSubscriber::withoutGlobalScopes()->firstOrCreate([
            'team_id' => $this->teamId(),
            'email' => strtolower(trim($validated['email'])),
        ]);

        return response()->json(['message' => 'Subscribed successfully.'], 201);
    }

    public function submitContact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'subject' => 'required|string|max:255',
            'message' => 'nullable|string|max:5000',
        ]);

        $contact = ContactMessage::withoutGlobalScopes()->create([
            'team_id' => $this->teamId(),
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'subject' => trim($validated['subject']),
            'message' => isset($validated['message']) ? trim($validated['message']) : null,
            'status' => 'new',
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'message' => 'Thank you for contacting us. We will get back to you soon.',
            'id' => $contact->id,
        ], 201);
    }
}
