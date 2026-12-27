<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\NewsletterSubscriber;
use App\Models\StockLevel;
use App\Models\StorefrontBanner;
use App\Models\Team;
use App\Services\CouponService;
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

    public function flashSales(): JsonResponse
    {
        $teamId = $this->teamId();
        $now = now();

        $sales = FlashSale::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->with(['items.product' => fn ($q) => $q->withoutGlobalScopes()->where('is_active', true)->where('is_published', true)->whereNull('deleted_at')])
            ->get();

        $allProductIds = $sales->flatMap(fn ($s) => $s->items->pluck('product_id'))->unique()->values()->all();
        $stockMap = !empty($allProductIds)
            ? StockLevel::whereIn('product_id', $allProductIds)
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(quantity - COALESCE(reserved_quantity, 0)) as qty')
                ->pluck('qty', 'product_id')
            : collect();

        $data = $sales->map(function (FlashSale $sale) use ($stockMap) {
            $products = $sale->items
                ->filter(fn ($item) => $item->product && ($item->max_qty === null || $item->sold_qty < $item->max_qty))
                ->map(function ($item) use ($stockMap) {
                    $p = $item->product;
                    $base = (float) $p->unit_price;
                    $val = (float) $item->discount_value;
                    $salePrice = $item->discount_type === 'fixed'
                        ? max(0.0, round($base - $val, 2))
                        : round($base * (1 - (max(0.0, min(100.0, $val)) / 100)), 2);

                    return [
                        'id' => $p->id,
                        'name' => $p->name,
                        'slug' => $p->slug,
                        'sku' => $p->sku,
                        'image_url' => $p->image_url,
                        'unit_price' => $base,
                        'sale_price' => $salePrice,
                        'discount_type' => $item->discount_type,
                        'discount_value' => $val,
                        'max_qty' => $item->max_qty,
                        'sold_qty' => (int) $item->sold_qty,
                        'stock' => max(0, (int) ($stockMap[$p->id] ?? 0)),
                    ];
                })->values();

            return [
                'id' => $sale->id,
                'title' => $sale->title,
                'slug' => $sale->slug,
                'banner_image_url' => $sale->banner_image_url,
                'starts_at' => $sale->starts_at?->toIso8601String(),
                'ends_at' => $sale->ends_at?->toIso8601String(),
                'products' => $products,
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'total' => $data->count(),
            ],
        ]);
    }

    public function validateCoupon(Request $request, CouponService $couponService): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50',
            'subtotal' => 'required|numeric|min:0',
            'customer_phone' => 'nullable|string|max:30',
            'customer_email' => 'nullable|email|max:255',
            'items' => 'nullable|array|max:100',
            'items.*.product_id' => 'required_with:items|integer',
            'items.*.quantity' => 'nullable|integer|min:1',
            'items.*.subtotal' => 'nullable|numeric|min:0',
        ]);

        $result = $couponService->evaluate(
            teamId: $this->teamId(),
            code: $validated['code'],
            subtotal: (float) $validated['subtotal'],
            items: $validated['items'] ?? [],
            customerPhone: $validated['customer_phone'] ?? null,
            customerEmail: $validated['customer_email'] ?? null,
        );

        if (!$result['valid']) {
            return response()->json(['valid' => false, 'message' => $result['message']], 422);
        }

        return response()->json([
            'valid' => true,
            'code' => $result['code'],
            'type' => $result['type'],
            'value' => $result['value'],
            'discount_amount' => $result['discount_amount'],
            'free_shipping' => $result['free_shipping'],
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
