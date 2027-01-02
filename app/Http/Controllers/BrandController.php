<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesEcommerce;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Models\Brand;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class BrandController extends Controller
{
    use AuthorizesEcommerce;
    use ResolvesPerPage;
    public function index(Request $request)
    {
        $teamId = Auth::user()->current_team_id;
        $search = trim($request->query('search', ''));

        $query = Brand::query()
            ->where('team_id', $teamId)
            ->withCount('products');

        if ($request->filled('search')) {
            $search = trim($request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $brands = $this->paginateWithPerPage($query->orderBy('name', 'asc'), $request, 15);

        $topBrandStats = DB::table('products')
            ->select('brand_id', DB::raw('COUNT(*) as products_count'))
            ->where('team_id', $teamId)
            ->whereNotNull('brand_id')
            ->groupBy('brand_id')
            ->orderByDesc('products_count')
            ->first();

        $topBrand = $topBrandStats ? Brand::where('team_id', $teamId)->find($topBrandStats->brand_id) : null;

        $productCounts = DB::table('products')
            ->where('team_id', $teamId)
            ->selectRaw("
                COUNT(CASE WHEN brand_id IS NOT NULL THEN 1 END) as branded_count,
                COUNT(CASE WHEN brand_id IS NULL THEN 1 END) as unbranded_count
            ")
            ->first();

        $metrics = [
            'total_brands' => Brand::where('team_id', $teamId)->count(),
            'total_products_branded' => (int) ($productCounts->branded_count ?? 0),
            'top_brand_name' => $topBrand ? $topBrand->name : 'N/A',
            'top_brand_count' => (int) ($topBrandStats->products_count ?? 0),
            'unbranded_products' => (int) ($productCounts->unbranded_count ?? 0),
        ];

        return Inertia::render('Brands/Index', [
            'brands' => $brands,
            'metrics' => $metrics,
            'filters' => [
                'search' => $search,
                'per_page' => (string) $this->resolvePerPage($request, 15),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeEcommerce('manage-products');
        $teamId = Auth::user()->current_team_id;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'image' => 'nullable|image|max:5120',
        ]);

        $baseSlug = Str::slug($validated['name']) ?: 'brand-' . Str::random(5);
        $slug = $baseSlug;
        $counter = 1;
        while (Brand::where('team_id', $teamId)->where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $imagePath = $request->hasFile('image')
            ? app(\App\Services\ImageService::class)->storeAsWebp($request->file('image'), "brands/{$teamId}")
            : null;

        $brand = Brand::create([
            'team_id' => $teamId,
            'name' => $validated['name'],
            'slug' => $slug,
            'image' => $imagePath,
            'description' => $validated['description'] ?? null,
        ]);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Brand '{$brand->name}' created.",
                'brand' => $brand,
            ], 201);
        }

        return redirect()->back()->with('success', "Brand '{$brand->name}' created successfully.");
    }

    public function update(Request $request, Brand $brand)
    {
        $this->authorizeEcommerce('manage-products');
        $teamId = Auth::user()->current_team_id;
        abort_if($brand->team_id !== $teamId, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('brands', 'slug')->ignore($brand->id)->where('team_id', $teamId)],
            'description' => 'nullable|string|max:500',
            'image' => 'nullable|image|max:5120',
            'remove_image' => 'nullable|boolean',
        ]);

        $updates = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ];
        if (!empty($validated['slug'])) {
            $updates['slug'] = Str::slug($validated['slug']);
        }

        if ($request->hasFile('image')) {
            if ($brand->image && !str_starts_with($brand->image, 'http')) {
                Storage::disk('public')->delete($brand->image);
            }
            $updates['image'] = app(\App\Services\ImageService::class)->storeAsWebp($request->file('image'), "brands/{$teamId}");
        } elseif ($request->boolean('remove_image')) {
            if ($brand->image && !str_starts_with($brand->image, 'http')) {
                Storage::disk('public')->delete($brand->image);
            }
            $updates['image'] = null;
        }

        $brand->update($updates);

        return redirect()->back()->with('success', "Brand '{$brand->name}' updated successfully.");
    }

    public function destroy(Brand $brand)
    {
        $this->authorizeEcommerce('manage-products');
        $teamId = Auth::user()->current_team_id;
        abort_if($brand->team_id !== $teamId, 403);

        if ($brand->products()->exists()) {
            return redirect()->back()->with('error', "Cannot delete brand '{$brand->name}' because products are assigned to it.");
        }

        $brand->delete();

        return redirect()->back()->with('success', "Brand '{$brand->name}' deleted successfully.");
    }
}
