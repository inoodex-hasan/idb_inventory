<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'team_id',
        'code',
        'type',
        'value',
        'min_order_amount',
        'max_uses',
        'per_customer_limit',
        'first_order_only',
        'free_shipping',
        'applicable_product_ids',
        'applicable_category_ids',
        'applicable_brand_ids',
        'used_count',
        'starts_at',
        'expires_at',
        'is_active',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_order_amount' => 'decimal:2',
        'max_uses' => 'integer',
        'per_customer_limit' => 'integer',
        'first_order_only' => 'boolean',
        'free_shipping' => 'boolean',
        'applicable_product_ids' => 'array',
        'applicable_category_ids' => 'array',
        'applicable_brand_ids' => 'array',
        'used_count' => 'integer',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
    ];
}
