<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesEcommerce;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ProductCategoryController extends Controller
{
    use AuthorizesEcommerce;
    use ResolvesPerPage;
    public function index(Request $request)
    {
        $teamId = Auth::user()->current_team_id;
        $search = trim($request->query('search', ''));
        $parentIdFilter = $request->query('parent_id');

        $query = ProductCategory::query()
            ->where('team_id', $teamId)
            ->with('parent')
            ->withCount('products')
            ->withCount('children');

        if ($request->filled('search')) {
            $search = trim($request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('parent_id')) {
            $parentIdFilter = $request->query('parent_id');
            if ($parentIdFilter === 'root') {
                $query->whereNull('parent_id');
            } elseif ($parentIdFilter === 'sub') {
                $query->whereNotNull('parent_id');
            } else {
                $query->where('parent_id', $parentIdFilter);
            }
        }

        $categories = $this->paginateWithPerPage($query->orderBy('name', 'asc'), $request, 15);

        $metrics = [
            'total_categories' => ProductCategory::where('team_id', $teamId)->count(),
            'root_categories' => ProductCategory::where('team_id', $teamId)->whereNull('parent_id')->count(),
            'sub_categories' => ProductCategory::where('team_id', $teamId)->whereNotNull('parent_id')->count(),
            'total_products_categorized' => Product::where('team_id', $teamId)->whereNotNull('category_id')->count(),
        ];

        // All categories for parent selection
        $parentOptions = ProductCategory::where('team_id', $teamId)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'parent_id']);

        return Inertia::render('Categories/Index', [
            'categories' => $categories,
            'metrics' => $metrics,
            'parentOptions' => $parentOptions,
            'filters' => [
                'search' => $search,
                'parent_id' => $parentIdFilter ?? '',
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
            'parent_id' => ['nullable', Rule::exists('product_categories', 'id')->where('team_id', $teamId)],
            'description' => 'nullable|string|max:500',
            'image' => 'nullable|image|max:5120',
        ]);

        $baseSlug = Str::slug($validated['name']) ?: 'cat-' . Str::random(5);
        $slug = $baseSlug;
        $counter = 1;
        while (ProductCategory::where('team_id', $teamId)->where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $imagePath = $request->hasFile('image')
            ? app(\App\Services\ImageService::class)->storeAsWebp($request->file('image'), "categories/{$teamId}")
            : null;

        $category = ProductCategory::create([
            'team_id' => $teamId,
            'name' => $validated['name'],
            'slug' => $slug,
            'image' => $imagePath,
            'parent_id' => $validated['parent_id'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => "Category '{$category->name}' created.",
                'category' => $category,
            ], 201);
        }

        return redirect()->back()->with('success', "Category '{$category->name}' created successfully.");
    }

    public function update(Request $request, ProductCategory $category)
    {
        $this->authorizeEcommerce('manage-products');
        $teamId = Auth::user()->current_team_id;
        abort_if($category->team_id !== $teamId, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('product_categories', 'slug')->ignore($category->id)->where('team_id', $teamId)],
            'parent_id' => [
                'nullable',
                Rule::exists('product_categories', 'id')->where('team_id', $teamId)->whereNot('id', $category->id),
            ],
            'description' => 'nullable|string|max:500',
            'image' => 'nullable|image|max:5120',
            'remove_image' => 'nullable|boolean',
        ]);

        if (!empty($validated['parent_id'])) {
            $descendantIds = $this->getDescendantIds($category);
            if (in_array((int) $validated['parent_id'], $descendantIds, true)) {
                return redirect()->back()->withErrors([
                    'parent_id' => 'Cannot set a sub-category as the parent category.',
                ]);
            }
        }

        $updates = [
            'name' => $validated['name'],
            'parent_id' => $validated['parent_id'] ?? null,
            'description' => $validated['description'] ?? null,
        ];
        if (!empty($validated['slug'])) {
            $updates['slug'] = Str::slug($validated['slug']);
        }

        if ($request->hasFile('image')) {
            if ($category->image && !str_starts_with($category->image, 'http')) {
                Storage::disk('public')->delete($category->image);
            }
            $updates['image'] = app(\App\Services\ImageService::class)->storeAsWebp($request->file('image'), "categories/{$teamId}");
        } elseif ($request->boolean('remove_image')) {
            if ($category->image && !str_starts_with($category->image, 'http')) {
                Storage::disk('public')->delete($category->image);
            }
            $updates['image'] = null;
        }

        $category->update($updates);

        return redirect()->back()->with('success', "Category '{$category->name}' updated successfully.");
    }

    public function destroy(ProductCategory $category)
    {
        $this->authorizeEcommerce('manage-products');
        $teamId = Auth::user()->current_team_id;
        abort_if($category->team_id !== $teamId, 403);

        if ($category->products()->exists()) {
            return redirect()->back()->with('error', "Cannot delete category '{$category->name}' because products are assigned to it.");
        }

        if ($category->children()->exists()) {
            return redirect()->back()->with('error', "Cannot delete category '{$category->name}' because it contains sub-categories. Please reassign or delete sub-categories first.");
        }

        $category->delete();

        return redirect()->back()->with('success', "Category '{$category->name}' deleted successfully.");
    }

    private function getDescendantIds(ProductCategory $category): array
    {
        $ids = [];
        $children = ProductCategory::where('team_id', $category->team_id)
            ->where('parent_id', $category->id)
            ->get();

        foreach ($children as $child) {
            $ids[] = $child->id;
            $ids = array_merge($ids, $this->getDescendantIds($child));
        }

        return $ids;
    }
}
