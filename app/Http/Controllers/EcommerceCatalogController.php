<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;

class EcommerceCatalogController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $team = $user->currentTeam;
        abort_unless($user->ownsTeam($team) || $user->hasRole(['owner', 'admin']) || $user->can('manage-products'), 403);
        $teamId = $user->current_team_id;
        $search = trim((string) $request->input('search', ''));
        $filter = $request->input('filter'); // published, unpublished, featured

        $query = Product::with(['category:id,name', 'brand:id,name', 'variants:id,product_id,name,sku,unit_price,image'])
            ->where('team_id', $teamId)
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($filter === 'published') {
            $query->where('is_published', true);
        } elseif ($filter === 'unpublished') {
            $query->where('is_published', false);
        } elseif ($filter === 'featured') {
            $query->where('featured', true);
        }

        $products = $query->paginate(20)->withQueryString();

        return Inertia::render('Ecommerce/Catalog/Index', [
            'products' => $products,
            'filters' => [
                'search' => $search,
                'filter' => $filter,
            ],
        ]);
    }

    public function togglePublish(Product $product)
    {
        $user = Auth::user();
        abort_unless($user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-products'), 403);
        abort_if($product->team_id !== $user->current_team_id, 403);
        $updates = ['is_published' => !$product->is_published];
        if (!$product->slug) {
            $updates['slug'] = Str::slug($product->name) . '-' . $product->id;
        }
        $product->update($updates);

        return back()->with('success', "{$product->name} " . ($product->is_published ? 'published to storefront.' : 'unpublished.'));
    }

    public function toggleFeatured(Product $product)
    {
        $user = Auth::user();
        abort_unless($user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-products'), 403);
        abort_if($product->team_id !== $user->current_team_id, 403);
        $product->update(['featured' => !$product->featured]);
        return back()->with('success', "{$product->name} featured status updated.");
    }

    public function updateDetails(Request $request, Product $product)
    {
        $user = Auth::user();
        abort_unless($user->ownsTeam($user->currentTeam) || $user->hasRole(['owner', 'admin']) || $user->can('manage-products'), 403);
        abort_if($product->team_id !== $user->current_team_id, 403);

        $validated = $request->validate([
            'short_description' => 'nullable|string|max:1000',
            'description' => 'nullable|string|max:20000',
            'offer_percent' => 'nullable|numeric|min:0|max:100',
            'features' => 'nullable|array',
            'features.*' => 'string|max:500',
            'specifications' => 'nullable|array',
            'specifications.*.label' => 'required_with:specifications.*.value|string|max:255',
            'specifications.*.value' => 'required_with:specifications.*.label|string|max:500',
            'gallery_images' => 'nullable|array',
            'gallery_images.*' => 'string|max:1000',
        ]);

        $updates = [
            'short_description' => $validated['short_description'] ?? null,
            'offer_percent' => $validated['offer_percent'] ?? 0,
            'features' => array_values(array_filter($validated['features'] ?? [])),
            'specifications' => array_values(array_filter($validated['specifications'] ?? [], fn ($s) => !empty($s['label']) && !empty($s['value']))),
            'gallery_images' => array_values(array_filter($validated['gallery_images'] ?? [])),
        ];
        if (array_key_exists('description', $validated)) {
            $updates['description'] = $validated['description'];
        }

        $product->update($updates);

        return back()->with('success', "{$product->name} storefront details updated.");
    }
}
