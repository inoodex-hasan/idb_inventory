<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncompleteCheckout extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'team_id',
        'session_key',
        'customer_name',
        'customer_phone',
        'customer_email',
        'shipping_address',
        'items',
        'cart_total',
        'ip_address',
        'status',
        'notes',
        'converted_order_id',
    ];

    protected $casts = [
        'shipping_address' => 'array',
        'items' => 'array',
        'cart_total' => 'decimal:2',
    ];

    public function convertedOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'converted_order_id');
    }
}
