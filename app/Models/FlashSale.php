<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class FlashSale extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'team_id',
        'title',
        'slug',
        'banner_image',
        'starts_at',
        'ends_at',
        'priority',
        'is_active',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $appends = ['banner_image_url'];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (FlashSale $sale) {
            if (empty($sale->slug)) {
                $sale->slug = Str::slug($sale->title) ?: 'flash-sale-' . Str::random(5);
            }
        });
    }

    public function getBannerImageUrlAttribute(): ?string
    {
        if (empty($this->banner_image)) {
            return null;
        }
        if (str_starts_with($this->banner_image, 'http://') || str_starts_with($this->banner_image, 'https://')) {
            return $this->banner_image;
        }
        return '/storage/' . ltrim($this->banner_image, '/');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FlashSaleItem::class);
    }
}
