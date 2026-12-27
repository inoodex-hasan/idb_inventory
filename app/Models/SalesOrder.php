<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class SalesOrder extends Model
{
    use HasFactory, BelongsToTenant, SoftDeletes, LogsActivity;

    protected $fillable = [
        'team_id',
        'customer_id',
        'warehouse_id',
        'order_number',
        'status',
        'channel',
        'payment_status',
        'payment_gateway',
        'gateway_transaction_id',
        'order_tracking_code',
        'courier_provider',
        'courier_consignment_id',
        'courier_tracking_code',
        'courier_status',
        'courier_dispatched_at',
        'order_date',
        'subtotal',
        'tax_amount',
        'shipping_cost',
        'shipping_address',
        'additional_charges_total',
        'additional_charges',
        'discount_amount',
        'coupon_code',
        'total_amount',
        'paid_amount',
        'tendered_amount',
        'change_amount',
        'due_amount',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'order_date' => 'date:Y-m-d',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'shipping_address' => 'array',
        'additional_charges_total' => 'decimal:2',
        'additional_charges' => 'array',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'tendered_amount' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }


    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ProductReturn::class);
    }

    /**
     * Unpaid balance remaining on this sales order.
     */
    public function getDueAmountAttribute(): float
    {
        return max(0, (float) $this->total_amount - (float) $this->paid_amount);
    }

    /**
     * Check if order is fully paid.
     */
    public function isFullyPaid(): bool
    {
        return $this->paid_amount >= $this->total_amount;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
