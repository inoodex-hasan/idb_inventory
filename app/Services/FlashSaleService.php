<?php

namespace App\Services;

use App\Models\FlashSaleItem;
use Illuminate\Support\Collection;

class FlashSaleService
{
    /**
     * Map product_id => highest-priority currently active FlashSaleItem.
     *
     * @param  array<int, int>  $productIds
     * @return Collection<int, FlashSaleItem>
     */
    public function activeItemsForProducts(int $teamId, array $productIds, bool $lockForUpdate = false): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (empty($ids)) {
            return collect();
        }

        $now = now();
        $query = FlashSaleItem::query()
            ->join('flash_sales', 'flash_sales.id', '=', 'flash_sale_items.flash_sale_id')
            ->where('flash_sales.team_id', $teamId)
            ->where('flash_sales.is_active', true)
            ->where('flash_sales.starts_at', '<=', $now)
            ->where('flash_sales.ends_at', '>=', $now)
            ->whereIn('flash_sale_items.product_id', $ids)
            ->where(function ($q) {
                $q->whereNull('flash_sale_items.max_qty')
                    ->orWhereColumn('flash_sale_items.sold_qty', '<', 'flash_sale_items.max_qty');
            })
            ->orderByDesc('flash_sales.priority')
            ->orderByDesc('flash_sales.id')
            ->select('flash_sale_items.*');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $items = $query->with('flashSale:id,title,slug,ends_at,priority')->get();

        // Keep only the first (highest-priority) item per product_id
        return $items->unique('product_id')->keyBy('product_id');
    }

    /**
     * Calculate effective checkout price for a product considering an active flash sale item.
     *
     * @return array{unit_price:float, discount_amount:float, flash_sale_item:?FlashSaleItem, offer_percent:float}
     */
    public function resolvePrice(float $basePrice, ?FlashSaleItem $flashItem, float $fallbackOfferPercent = 0.0, int $quantity = 1): array
    {
        if ($flashItem && ($flashItem->max_qty === null || ($flashItem->sold_qty + $quantity) <= $flashItem->max_qty)) {
            $val = (float) $flashItem->discount_value;
            if ($flashItem->discount_type === 'fixed') {
                $final = max(0.0, round($basePrice - $val, 2));
                $pct = $basePrice > 0 ? round((($basePrice - $final) / $basePrice) * 100, 2) : 0.0;
            } else {
                $pct = max(0.0, min(100.0, $val));
                $final = round($basePrice * (1 - ($pct / 100)), 2);
            }

            return [
                'unit_price' => $final,
                'discount_amount' => round($basePrice - $final, 2),
                'flash_sale_item' => $flashItem,
                'offer_percent' => $pct,
            ];
        }

        $pct = max(0.0, min(100.0, $fallbackOfferPercent));
        $final = $pct > 0 ? round($basePrice * (1 - ($pct / 100)), 2) : $basePrice;

        return [
            'unit_price' => $final,
            'discount_amount' => round($basePrice - $final, 2),
            'flash_sale_item' => null,
            'offer_percent' => $pct,
        ];
    }
}
