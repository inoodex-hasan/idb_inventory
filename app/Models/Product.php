<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Product extends Model
{
    use HasFactory, BelongsToTenant, SoftDeletes, LogsActivity;

    protected $fillable = [
        'team_id',
        'category_id',
        'brand_id',
        'name',
        'slug',
        'sku',
        'barcode',
        'image',
        'gallery_images',
        'description',
        'short_description',
        'specifications',
        'features',
        'is_published',
        'featured',
        'unit',
        'cost_price',
        'unit_price',
        'offer_percent',
        'selling_price',
        'sale_price',
        'reorder_level',
        'reorder_quantity',
        'warranty_days',
        'has_variants',
        'is_serialized',
        'is_active',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'offer_percent' => 'decimal:2',
        'gallery_images' => 'array',
        'specifications' => 'array',
        'features' => 'array',
        'reorder_level' => 'integer',
        'reorder_quantity' => 'integer',
        'warranty_days' => 'integer',
        'has_variants' => 'boolean',
        'is_serialized' => 'boolean',
        'is_active' => 'boolean',
        'is_published' => 'boolean',
        'featured' => 'boolean',
    ];

    protected $appends = [
        'selling_price',
        'sale_price',
        'image_url',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            if (empty($product->slug)) {
                $product->slug = static::generateUniqueSlug((string) $product->name, $product->team_id);
            }
        });
    }

    /**
     * Build a URL-safe slug that is unique within the owning team.
     * Soft-deleted rows are included in the check because the
     * (team_id, slug) unique index includes them too.
     */
    public static function generateUniqueSlug(string $name, $teamId): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'product';
        }

        $slug = $base;
        $suffix = 2;

        $exists = function (string $candidate) use ($teamId) {
            $query = static::withoutGlobalScope(TenantScope::class)
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->where('slug', $candidate);

            if ($teamId !== null) {
                $query->where('team_id', $teamId);
            } else {
                $query->whereNull('team_id');
            }

            return $query->exists();
        };

        while ($exists($slug)) {
            $slug = $base . '-' . $suffix++;
        }

        return $slug;
    }

    public function getImageUrlAttribute(): ?string
    {
        if (empty($this->image)) {
            return null;
        }
        if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
            return $this->image;
        }
        return '/storage/' . ltrim($this->image, '/');
    }

    public function getSellingPriceAttribute(): float
    {
        return (float) ($this->attributes['unit_price'] ?? 0.00);
    }

    public function setSellingPriceAttribute($value): void
    {
        $this->attributes['unit_price'] = $value;
    }

    public function getSalePriceAttribute(): float
    {
        return (float) ($this->attributes['unit_price'] ?? 0.00);
    }

    public function setSalePriceAttribute($value): void
    {
        $this->attributes['unit_price'] = $value;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function salesOrderItems(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function relatedProducts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_relations', 'product_id', 'related_product_id')
            ->wherePivot('type', 'related')
            ->withPivot(['type', 'sort_order'])
            ->orderBy('product_relations.sort_order');
    }

    public function upsellProducts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_relations', 'product_id', 'related_product_id')
            ->wherePivot('type', 'upsell')
            ->withPivot(['type', 'sort_order'])
            ->orderBy('product_relations.sort_order');
    }

    /**
     * Total stock across all warehouses for this product.
     */
    public function getTotalStockAttribute(): float
    {
        if (array_key_exists('total_stock', $this->attributes)) {
            return (float) $this->attributes['total_stock'];
        }

        if ($this->relationLoaded('stockLevels')) {
            return (float) $this->stockLevels->sum('quantity');
        }

        return (float) $this->stockLevels()->sum('quantity');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
