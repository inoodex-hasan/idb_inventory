<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\SalesOrder;

class CouponService
{
    /**
     * Evaluate a coupon against cart totals, items, and optional customer identity.
     *
     * @param  array<int, array{product_id:int, subtotal?:float, line_subtotal?:float, quantity?:int}>  $items
     * @return array{valid:bool, message?:string, code?:string, type?:string, value?:float, discount_amount?:float, free_shipping?:bool, coupon?:Coupon}
     */
    public function evaluate(
        int $teamId,
        string $code,
        float $subtotal,
        array $items = [],
        ?string $customerPhone = null,
        ?string $customerEmail = null,
        bool $lockForUpdate = false
    ): array {
        $normalizedCode = strtoupper(trim($code));

        $query = Coupon::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('code', $normalizedCode)
            ->where('is_active', true);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $coupon = $query->first();

        if (!$coupon) {
            return ['valid' => false, 'message' => 'Invalid coupon code.'];
        }

        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            return ['valid' => false, 'message' => 'This coupon is not active yet.'];
        }

        if ($coupon->expires_at && $coupon->expires_at->isPast()) {
            return ['valid' => false, 'message' => 'This coupon has expired.'];
        }

        if ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses) {
            return ['valid' => false, 'message' => 'Coupon usage limit reached.'];
        }

        if ($subtotal < (float) $coupon->min_order_amount) {
            return [
                'valid' => false,
                'message' => 'Minimum order amount is ' . number_format((float) $coupon->min_order_amount, 2),
            ];
        }

        $phone = $customerPhone ? trim($customerPhone) : null;
        $email = $customerEmail ? strtolower(trim($customerEmail)) : null;

        if ($coupon->first_order_only && ($phone || $email)) {
            $hasPreviousOrder = SalesOrder::withoutGlobalScopes()
                ->where('team_id', $teamId)
                ->where('channel', 'ecommerce')
                ->where('status', '!=', 'cancelled')
                ->whereHas('customer', function ($q) use ($phone, $email) {
                    $q->where(function ($sub) use ($phone, $email) {
                        if ($phone) {
                            $sub->where('phone', $phone);
                        }
                        if ($email) {
                            $phone ? $sub->orWhereRaw('LOWER(email) = ?', [$email]) : $sub->whereRaw('LOWER(email) = ?', [$email]);
                        }
                    });
                })
                ->exists();

            if ($hasPreviousOrder) {
                return ['valid' => false, 'message' => 'This coupon is valid for first orders only.'];
            }
        }

        if ($coupon->per_customer_limit !== null && ($phone || $email)) {
            $customerUses = SalesOrder::withoutGlobalScopes()
                ->where('team_id', $teamId)
                ->where('channel', 'ecommerce')
                ->where('status', '!=', 'cancelled')
                ->where('coupon_code', $normalizedCode)
                ->whereHas('customer', function ($q) use ($phone, $email) {
                    $q->where(function ($sub) use ($phone, $email) {
                        if ($phone) {
                            $sub->where('phone', $phone);
                        }
                        if ($email) {
                            $phone ? $sub->orWhereRaw('LOWER(email) = ?', [$email]) : $sub->whereRaw('LOWER(email) = ?', [$email]);
                        }
                    });
                })
                ->count();

            if ($customerUses >= (int) $coupon->per_customer_limit) {
                return ['valid' => false, 'message' => 'You have reached the usage limit for this coupon.'];
            }
        }

        $productIds = array_values(array_map('intval', $coupon->applicable_product_ids ?? []));
        $categoryIds = array_values(array_map('intval', $coupon->applicable_category_ids ?? []));
        $brandIds = array_values(array_map('intval', $coupon->applicable_brand_ids ?? []));
        $hasRestrictions = !empty($productIds) || !empty($categoryIds) || !empty($brandIds);

        $eligibleSubtotal = $subtotal;

        if ($hasRestrictions) {
            if (empty($items)) {
                return ['valid' => false, 'message' => 'This coupon only applies to selected products, categories, or brands.'];
            }

            $cartProductIds = array_values(array_unique(array_map(fn ($i) => (int) $i['product_id'], $items)));
            $products = Product::withoutGlobalScopes()
                ->where('team_id', $teamId)
                ->whereIn('id', $cartProductIds)
                ->get(['id', 'category_id', 'brand_id', 'unit_price', 'offer_percent'])
                ->keyBy('id');

            $eligibleSubtotal = 0.0;
            $matchedAny = false;

            foreach ($items as $item) {
                $pid = (int) $item['product_id'];
                $product = $products->get($pid);
                if (!$product) {
                    continue;
                }

                $matches = in_array($pid, $productIds, true)
                    || ($product->category_id && in_array((int) $product->category_id, $categoryIds, true))
                    || ($product->brand_id && in_array((int) $product->brand_id, $brandIds, true));

                if ($matches) {
                    $matchedAny = true;
                    if (isset($item['subtotal'])) {
                        $eligibleSubtotal += (float) $item['subtotal'];
                    } elseif (isset($item['line_subtotal'])) {
                        $eligibleSubtotal += (float) $item['line_subtotal'];
                    } else {
                        $qty = (int) ($item['quantity'] ?? 1);
                        $price = (float) $product->unit_price;
                        if ((float) ($product->offer_percent ?? 0) > 0) {
                            $price = round($price * (1 - ((float) $product->offer_percent / 100)), 2);
                        }
                        $eligibleSubtotal += round($price * $qty, 2);
                    }
                }
            }

            if (!$matchedAny) {
                return ['valid' => false, 'message' => 'This coupon does not apply to the items in your cart.'];
            }
        }

        $discountAmount = $coupon->type === 'percent'
            ? round($eligibleSubtotal * ((float) $coupon->value / 100), 2)
            : min($eligibleSubtotal, (float) $coupon->value);

        return [
            'valid' => true,
            'code' => $coupon->code,
            'type' => $coupon->type,
            'value' => (float) $coupon->value,
            'discount_amount' => $discountAmount,
            'free_shipping' => (bool) $coupon->free_shipping,
            'coupon' => $coupon,
        ];
    }
}
