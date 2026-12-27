<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductReview;
use App\Models\SiteSetting;
use App\Models\StockLevel;
use App\Models\Team;
use App\Services\FlashSaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontController extends Controller
{
    private function teamId(): int
    {
        return (int) (Team::first()?->id ?? 1);
    }

    private function warehouseId(): ?int
    {
        $val = SiteSetting::where('key', 'ecommerce_warehouse_id')->value('value');

        return $val ? (int) $val : null;
    }

    private function stockForProduct(int $productId, ?int $warehouseId): int
    {
        $query = StockLevel::where('product_id', $productId);
        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        return max(0, (int) $query->selectRaw('COALESCE(SUM(quantity - COALESCE(reserved_quantity, 0)), 0) as qty')->value('qty'));
    }

    private function formatGalleryUrls(?array $paths): array
    {
        return array_values(array_map(function ($p) {
            $p = (string) $p;
            if (str_starts_with($p, 'http://') || str_starts_with($p, 'https://') || str_starts_with($p, '/storage/')) {
                return $p;
            }
            return '/storage/' . ltrim($p, '/');
        }, array_filter($paths ?? [])));
    }

    public function settings(): JsonResponse
    {
        $team = Team::first();
        $logo = SiteSetting::get('store_logo', '') ?: ($team?->logo_path ?? '');
        $favicon = SiteSetting::get('store_favicon', '');
        $toUrl = fn (string $p) => $p === '' ? null : ((str_starts_with($p, 'http://') || str_starts_with($p, 'https://')) ? $p : '/storage/' . ltrim($p, '/'));

        return response()->json([
            'store_name' => $team?->name ?? config('app.name'),
            'tagline' => (string) SiteSetting::get('store_tagline', ''),
            'logo_url' => $toUrl((string) $logo),
            'favicon_url' => $toUrl((string) $favicon),
            'currency_code' => $team?->currency_code ?? 'BDT',
            'currency_symbol' => $team?->currency_symbol ?? '৳',
            'cod_enabled' => SiteSetting::get('ecommerce_cod_enabled', '1') === '1',
            'shipping_inside' => (float) SiteSetting::get('ecommerce_shipping_inside', 60),
            'shipping_sub_dhaka' => (float) SiteSetting::get('ecommerce_shipping_sub_dhaka', 90),
            'shipping_outside' => (float) SiteSetting::get('ecommerce_shipping_outside', 120),
            'free_shipping_threshold' => (float) SiteSetting::get('ecommerce_free_shipping_threshold', 0),
            'announcement' => (string) SiteSetting::get('ecommerce_store_announcement', ''),
            'checkout_guard_enabled' => SiteSetting::get('checkout_guard_enabled', '1') === '1',
            'contact' => [
                'phone' => (string) SiteSetting::get('store_phone', ''),
                'email' => (string) SiteSetting::get('store_email', ''),
                'whatsapp' => (string) SiteSetting::get('store_whatsapp', ''),
                'address' => (string) SiteSetting::get('store_address', ''),
                'hours' => (string) SiteSetting::get('store_hours', ''),
            ],
            'social' => [
                'facebook' => (string) SiteSetting::get('social_facebook', ''),
                'instagram' => (string) SiteSetting::get('social_instagram', ''),
                'youtube' => (string) SiteSetting::get('social_youtube', ''),
            ],
            'seo' => [
                'default_title' => (string) SiteSetting::get('seo_default_title', ''),
                'default_description' => (string) SiteSetting::get('seo_default_description', ''),
            ],
        ]);
    }

    public function pageShow(string $slug): JsonResponse
    {
        $pages = [
            'about' => ['title' => 'About Us', 'key' => 'page_about'],
            'privacy-policy' => ['title' => 'Privacy Policy', 'key' => 'page_privacy_policy'],
            'terms' => ['title' => 'Terms & Conditions', 'key' => 'page_terms'],
            'return-policy' => ['title' => 'Return & Refund Policy', 'key' => 'page_return_policy'],
        ];

        if (!isset($pages[$slug])) {
            return response()->json(['message' => 'Page not found.'], 404);
        }

        return response()->json([
            'slug' => $slug,
            'title' => $pages[$slug]['title'],
            'content' => (string) SiteSetting::get($pages[$slug]['key'], ''),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $teamId = $this->teamId();
        $warehouseId = $this->warehouseId();

        $query = Product::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('is_active', true)
            ->where('is_published', true)
            ->whereNull('deleted_at')
            ->with(['category:id,name,slug', 'brand:id,name,slug']);

        if ($request->filled('category')) {
            $cat = trim($request->string('category')->toString());
            $query->whereHas('category', function ($q) use ($cat) {
                $q->where('slug', $cat);
                if (is_numeric($cat)) {
                    $q->orWhere('id', (int) $cat);
                }
            });
        }

        if ($request->filled('brand')) {
            $rawBrand = $request->input('brand');
            $brands = is_array($rawBrand)
                ? array_filter(array_map('trim', $rawBrand))
                : array_filter(array_map('trim', explode(',', (string) $rawBrand)));

            if (!empty($brands)) {
                $slugs = array_values(array_filter($brands, fn ($b) => !is_numeric($b)));
                $ids = array_values(array_map('intval', array_filter($brands, fn ($b) => is_numeric($b))));

                $query->whereHas('brand', function ($q) use ($slugs, $ids) {
                    $q->where(function ($sub) use ($slugs, $ids) {
                        if (!empty($slugs)) {
                            $sub->whereIn('slug', $slugs)->orWhereIn('name', $slugs);
                        }
                        if (!empty($ids)) {
                            $sub->orWhereIn('id', $ids);
                        }
                    });
                });
            }
        }

        if ($request->boolean('featured')) {
            $query->where('featured', true);
        }

        if ($request->boolean('has_offer')) {
            $query->where('offer_percent', '>', 0);
        }

        if ($request->filled('search')) {
            $s = $request->string('search')->toString();
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('sku', 'like', "%{$s}%")
                    ->orWhere('short_description', 'like', "%{$s}%");
            });
        }

        if ($request->filled('min_price')) {
            $query->where('unit_price', '>=', (float) $request->input('min_price'));
        }

        if ($request->filled('max_price')) {
            $query->where('unit_price', '<=', (float) $request->input('max_price'));
        }

        match ($request->input('sort', 'newest')) {
            'price_asc' => $query->orderBy('unit_price', 'asc'),
            'price_desc' => $query->orderBy('unit_price', 'desc'),
            'discount_desc' => $query->orderByDesc('offer_percent')->orderByDesc('id'),
            'best_selling' => $query->withSum('salesOrderItems as units_sold', 'quantity')->orderByDesc('units_sold')->orderByDesc('id'),
            default => $query->orderByDesc('id'),
        };

        $paginated = $query->paginate((int) $request->input('per_page', 12));

        $productIds = $paginated->getCollection()->pluck('id');
        $stockQuery = StockLevel::whereIn('product_id', $productIds);
        if ($warehouseId) {
            $stockQuery->where('warehouse_id', $warehouseId);
        }
        $stockMap = $stockQuery->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity - COALESCE(reserved_quantity, 0)) as qty')
            ->pluck('qty', 'product_id');

        $flashSaleService = app(FlashSaleService::class);
        $flashMap = $flashSaleService->activeItemsForProducts($teamId, $productIds->all());

        $paginated->getCollection()->transform(function (Product $product) use ($stockMap, $flashMap, $flashSaleService) {
            $flashItem = $flashMap->get($product->id);
            $resolved = $flashSaleService->resolvePrice((float) $product->unit_price, $flashItem, (float) ($product->offer_percent ?? 0));

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku,
                'short_description' => $product->short_description,
                'unit_price' => (float) $product->unit_price,
                'offer_percent' => (float) $resolved['offer_percent'],
                'flash_sale' => $resolved['flash_sale_item'] ? [
                    'title' => $resolved['flash_sale_item']->flashSale?->title,
                    'sale_price' => $resolved['unit_price'],
                    'ends_at' => $resolved['flash_sale_item']->flashSale?->ends_at?->toIso8601String(),
                ] : null,
                'featured' => (bool) $product->featured,
                'image_url' => $product->image_url,
                'gallery_images' => $this->formatGalleryUrls($product->gallery_images),
                'category' => $product->category,
                'brand' => $product->brand,
                'stock' => max(0, (int) ($stockMap[$product->id] ?? 0)),
            ];
        });

        $payload = $paginated->toArray();
        $payload['meta'] = [
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'per_page' => $paginated->perPage(),
            'total' => $paginated->total(),
            'has_more' => $paginated->hasMorePages(),
        ];

        return response()->json($payload);
    }

    public function productShow(string $slug): JsonResponse
    {
        $teamId = $this->teamId();
        $warehouseId = $this->warehouseId();

        $product = Product::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('slug', $slug)
            ->where('is_active', true)
            ->where('is_published', true)
            ->whereNull('deleted_at')
            ->with(['category:id,name,slug', 'brand:id,name,slug', 'variants'])
            ->firstOrFail();

        $flashSaleService = app(FlashSaleService::class);
        $flashItem = $flashSaleService->activeItemsForProducts($teamId, [$product->id])->get($product->id);
        $resolved = $flashSaleService->resolvePrice((float) $product->unit_price, $flashItem, (float) ($product->offer_percent ?? 0));

        return response()->json([
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'short_description' => $product->short_description,
            'description' => $product->description,
            'unit_price' => (float) $product->unit_price,
            'offer_percent' => (float) $resolved['offer_percent'],
            'flash_sale' => $resolved['flash_sale_item'] ? [
                'title' => $resolved['flash_sale_item']->flashSale?->title,
                'sale_price' => $resolved['unit_price'],
                'ends_at' => $resolved['flash_sale_item']->flashSale?->ends_at?->toIso8601String(),
            ] : null,
            'warranty_days' => (int) ($product->warranty_days ?? 0),
            'featured' => (bool) $product->featured,
            'image_url' => $product->image_url,
            'gallery_images' => $this->formatGalleryUrls($product->gallery_images),
            'specifications' => $product->specifications ?? [],
            'features' => $product->features ?? [],
            'category' => $product->category,
            'brand' => $product->brand,
            'variants' => $product->variants,
            'stock' => $this->stockForProduct($product->id, $warehouseId),
        ]);
    }

    public function productRelated(Request $request, string $slug): JsonResponse
    {
        $teamId = $this->teamId();
        $warehouseId = $this->warehouseId();
        $type = $request->input('type') === 'upsell' ? 'upsell' : 'related';
        $limit = max(1, min(16, (int) $request->input('limit', 4)));

        $product = Product::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('slug', $slug)
            ->where('is_active', true)
            ->where('is_published', true)
            ->whereNull('deleted_at')
            ->firstOrFail(['id', 'category_id']);

        $relationQuery = $type === 'upsell' ? $product->upsellProducts() : $product->relatedProducts();
        $manual = $relationQuery->withoutGlobalScopes()
            ->where('products.team_id', $teamId)
            ->where('products.is_active', true)
            ->where('products.is_published', true)
            ->whereNull('products.deleted_at')
            ->with(['category:id,name,slug', 'brand:id,name,slug'])
            ->take($limit)
            ->get();

        $results = $manual;
        $fallbackCount = 0;

        if ($type === 'related' && $results->count() < $limit && $product->category_id) {
            $excludeIds = $results->pluck('id')->push($product->id)->all();
            $needed = $limit - $results->count();

            $fallback = Product::withoutGlobalScopes()
                ->where('team_id', $teamId)
                ->where('category_id', $product->category_id)
                ->whereNotIn('id', $excludeIds)
                ->where('is_active', true)
                ->where('is_published', true)
                ->whereNull('deleted_at')
                ->with(['category:id,name,slug', 'brand:id,name,slug'])
                ->latest('id')
                ->take($needed)
                ->get();

            $fallbackCount = $fallback->count();
            $results = $results->concat($fallback);
        }

        $productIds = $results->pluck('id');
        $stockQuery = StockLevel::whereIn('product_id', $productIds);
        if ($warehouseId) {
            $stockQuery->where('warehouse_id', $warehouseId);
        }
        $stockMap = $stockQuery->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity - COALESCE(reserved_quantity, 0)) as qty')
            ->pluck('qty', 'product_id');

        $data = $results->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'sku' => $p->sku,
            'unit_price' => (float) $p->unit_price,
            'offer_percent' => (float) ($p->offer_percent ?? 0),
            'featured' => (bool) $p->featured,
            'image_url' => $p->image_url,
            'category' => $p->category,
            'brand' => $p->brand,
            'stock' => max(0, (int) ($stockMap[$p->id] ?? 0)),
        ])->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'type' => $type,
                'total' => $data->count(),
                'manual_count' => $manual->count(),
                'fallback_count' => $fallbackCount,
            ],
        ]);
    }

    public function productReviews(string $slug): JsonResponse
    {
        $product = Product::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('slug', $slug)
            ->where('is_active', true)
            ->where('is_published', true)
            ->whereNull('deleted_at')
            ->firstOrFail(['id']);

        $reviews = ProductReview::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('product_id', $product->id)
            ->where('is_approved', true)
            ->latest('id')
            ->get(['id', 'reviewer_name', 'rating', 'comment', 'created_at']);

        $avg = $reviews->count() > 0 ? round((float) $reviews->avg('rating'), 1) : 0.0;

        return response()->json([
            'data' => $reviews,
            'meta' => [
                'total' => $reviews->count(),
                'average_rating' => $avg,
            ],
        ]);
    }

    public function storeReview(Request $request, string $slug): JsonResponse
    {
        $product = Product::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('slug', $slug)
            ->where('is_active', true)
            ->where('is_published', true)
            ->whereNull('deleted_at')
            ->firstOrFail(['id']);

        $validated = $request->validate([
            'reviewer_name' => 'required|string|max:255',
            'reviewer_email' => 'nullable|email|max:255',
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
        ]);

        $review = ProductReview::withoutGlobalScopes()->create([
            'team_id' => $this->teamId(),
            'product_id' => $product->id,
            'user_id' => $request->user('sanctum')?->id,
            'reviewer_name' => trim($validated['reviewer_name']),
            'reviewer_email' => isset($validated['reviewer_email']) ? strtolower(trim($validated['reviewer_email'])) : null,
            'rating' => (int) $validated['rating'],
            'comment' => isset($validated['comment']) ? trim($validated['comment']) : null,
            'is_approved' => false,
        ]);

        return response()->json([
            'message' => 'Thank you! Your review has been submitted for approval.',
            'id' => $review->id,
        ], 201);
    }

    public function categories(): JsonResponse
    {
        $teamId = $this->teamId();

        $categories = ProductCategory::withoutGlobalScopes()
            ->select('id', 'name', 'slug', 'description', 'image', 'parent_id')
            ->where('team_id', $teamId)
            ->withCount(['products' => fn ($q) => $q->where('is_active', true)->where('is_published', true)])
            ->orderBy('name')
            ->get()
            ->map(fn (ProductCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'parent_id' => $c->parent_id,
                'image_url' => $c->image_url,
                'products_count' => (int) ($c->products_count ?? 0),
            ]);

        return response()->json([
            'data' => $categories,
            'meta' => [
                'total' => $categories->count(),
                'root_count' => $categories->whereNull('parent_id')->count(),
                'with_products' => $categories->where('products_count', '>', 0)->count(),
            ],
        ]);
    }

    public function brands(): JsonResponse
    {
        $teamId = $this->teamId();

        $brands = Brand::withoutGlobalScopes()
            ->select('id', 'name', 'slug', 'description', 'image')
            ->where('team_id', $teamId)
            ->withCount(['products' => fn ($q) => $q->where('is_active', true)->where('is_published', true)])
            ->orderBy('name')
            ->get()
            ->map(fn (Brand $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'slug' => $b->slug,
                'description' => $b->description,
                'image_url' => $b->image_url,
                'products_count' => (int) ($b->products_count ?? 0),
            ]);

        return response()->json([
            'data' => $brands,
            'meta' => [
                'total' => $brands->count(),
                'with_products' => $brands->where('products_count', '>', 0)->count(),
            ],
        ]);
    }
}
