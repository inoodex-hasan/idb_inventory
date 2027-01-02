<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BlockedCustomer;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\IncompleteCheckout;
use App\Models\Product;
use App\Models\ProductReturn;
use App\Models\ProductReturnItem;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SiteSetting;
use App\Models\StockLevel;
use App\Models\Team;
use App\Models\Warehouse;
use App\Services\CouponService;
use App\Services\FlashSaleService;
use App\Services\OrderSmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StorefrontOrderController extends Controller
{
    private function teamId(): int
    {
        return (int) (Team::first()?->id ?? 1);
    }

    private function warehouseId(int $teamId): int
    {
        $configured = SiteSetting::where('key', 'ecommerce_warehouse_id')->value('value');
        if ($configured) {
            return (int) $configured;
        }

        return (int) (Warehouse::withoutGlobalScopes()->where('team_id', $teamId)->value('id') ?? 1);
    }

    public function saveDraft(Request $request): JsonResponse
    {
        $teamId = $this->teamId();

        $validated = $request->validate([
            'session_key' => 'required|string|max:100',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'required|string|max:30',
            'customer_email' => 'nullable|email|max:255',
            'shipping_address' => 'nullable|array',
            'shipping_address.street' => 'nullable|string|max:500',
            'shipping_address.city' => 'nullable|string|max:100',
            'shipping_address.postal_code' => 'nullable|string|max:30',
            'items' => 'nullable|array|max:50',
            'items.*.product_id' => [
                'required_with:items',
                'integer',
                \Illuminate\Validation\Rule::exists('products', 'id')
                    ->where('team_id', $teamId)
                    ->where('is_published', true)
                    ->whereNull('deleted_at'),
            ],
            'items.*.quantity' => 'required_with:items|integer|min:1|max:999',
            'cart_total' => 'nullable|numeric|min:0',
        ]);

        $lookup = [
            'team_id' => $teamId,
            'session_key' => $validated['session_key'],
            'customer_phone' => $validated['customer_phone'],
            'status' => 'pending',
        ];

        $attributes = array_filter([
            'customer_name' => $validated['customer_name'] ?? null,
            'customer_email' => $validated['customer_email'] ?? null,
            'shipping_address' => $validated['shipping_address'] ?? null,
            'items' => $validated['items'] ?? null,
            'cart_total' => $validated['cart_total'] ?? null,
            'ip_address' => $request->ip(),
        ], fn ($v) => $v !== null);

        $draft = IncompleteCheckout::withoutGlobalScopes()->updateOrCreate($lookup, $attributes);

        return response()->json([
            'status' => 'saved',
            'draft_id' => $draft->id,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:30',
            'customer_email' => 'nullable|email|max:255',
            'shipping_address' => 'required|array',
            'shipping_address.street' => 'required|string|max:500',
            'shipping_address.city' => 'required|string|max:100',
            'shipping_address.postal_code' => 'nullable|string|max:30',
            'payment_gateway' => 'required|in:cod,sslcommerz',
            'shipping_zone' => 'nullable|in:inside,sub_dhaka,outside',
            'coupon_code' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.variant_id' => 'nullable|integer|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        $teamId = $this->teamId();
        $warehouseId = $this->warehouseId($teamId);

        // 1. Blocked Customers check (phone or IP)
        $isBlocked = BlockedCustomer::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('is_active', true)
            ->where(function ($q) use ($validated, $request) {
                $q->where('phone', $validated['customer_phone']);
                if ($request->ip()) {
                    $q->orWhere('ip_address', $request->ip());
                }
            })
            ->exists();

        if ($isBlocked) {
            abort(422, 'Your order cannot be placed at this time. Please contact support.');
        }

        // 2. Checkout Guard: duplicate COD/order rate-limit per phone
        $guardEnabled = SiteSetting::where('key', 'checkout_guard_enabled')->value('value') ?? '1';
        if ($guardEnabled === '1') {
            $dupMinutes = max(1, (int) (SiteSetting::where('key', 'checkout_guard_duplicate_minutes')->value('value') ?? 10));
            $recentDuplicate = SalesOrder::withoutGlobalScopes()
                ->where('team_id', $teamId)
                ->where('channel', 'ecommerce')
                ->where('created_at', '>=', now()->subMinutes($dupMinutes))
                ->whereHas('customer', fn ($q) => $q->where('phone', $validated['customer_phone']))
                ->exists();

            if ($recentDuplicate) {
                abort(422, "A recent order was already placed with this phone number. Please wait {$dupMinutes} minutes before placing another order.");
            }
        }

        $order = DB::transaction(function () use ($validated, $teamId, $warehouseId) {
            $customer = Customer::withoutGlobalScopes()->firstOrCreate(
                [
                    'team_id' => $teamId,
                    'phone' => $validated['customer_phone'],
                ],
                [
                    'name' => $validated['customer_name'],
                    'email' => $validated['customer_email'] ?? null,
                    'address' => $validated['shipping_address']['street'] ?? null,
                    'is_active' => true,
                ]
            );

            $subtotal = 0;
            $lineItems = [];
            $flashSaleService = app(FlashSaleService::class);
            $cartProductIds = array_values(array_unique(array_map(fn ($i) => (int) $i['product_id'], $validated['items'])));
            $activeFlashItems = $flashSaleService->activeItemsForProducts($teamId, $cartProductIds, lockForUpdate: true);
            $flashIncrements = [];

            foreach ($validated['items'] as $item) {
                $product = Product::withoutGlobalScopes()
                    ->where('team_id', $teamId)
                    ->where('is_active', true)
                    ->where('is_published', true)
                    ->findOrFail($item['product_id']);

                $unitPrice = (float) $product->unit_price;

                if (!empty($item['variant_id'])) {
                    $variant = ProductVariant::where('id', $item['variant_id'])
                        ->where('product_id', $product->id)
                        ->firstOrFail();
                    if ((float) $variant->unit_price > 0) {
                        $unitPrice = (float) $variant->unit_price;
                    }
                }

                $stockRow = StockLevel::where('product_id', $product->id)
                    ->where('warehouse_id', $warehouseId)
                    ->lockForUpdate()
                    ->first();

                $availableStock = $stockRow
                    ? max(0, (int) $stockRow->quantity - (int) ($stockRow->reserved_quantity ?? 0))
                    : 0;

                if ($availableStock < $item['quantity']) {
                    abort(422, "Insufficient stock for {$product->name}. Available: {$availableStock}.");
                }

                $stockRow->increment('reserved_quantity', (int) $item['quantity']);

                $flashItem = $activeFlashItems->get($product->id);
                $resolved = $flashSaleService->resolvePrice(
                    basePrice: $unitPrice,
                    flashItem: $flashItem,
                    fallbackOfferPercent: (float) ($product->offer_percent ?? 0),
                    quantity: (int) $item['quantity'],
                );
                $unitPrice = $resolved['unit_price'];
                if ($resolved['flash_sale_item']) {
                    $fid = $resolved['flash_sale_item']->id;
                    $flashIncrements[$fid] = ($flashIncrements[$fid] ?? 0) + (int) $item['quantity'];
                }

                $lineSubtotal = round($unitPrice * $item['quantity'], 2);
                $subtotal += $lineSubtotal;

                $lineItems[] = [
                    'product_id' => $product->id,
                    'product_variant_id' => $item['variant_id'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit_price' => $unitPrice,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $discountAmount = 0.0;
            $appliedCoupon = null;
            $couponFreeShipping = false;
            if (!empty($validated['coupon_code'])) {
                $eval = app(CouponService::class)->evaluate(
                    teamId: $teamId,
                    code: $validated['coupon_code'],
                    subtotal: $subtotal,
                    items: $lineItems,
                    customerPhone: $validated['customer_phone'],
                    customerEmail: $validated['customer_email'] ?? null,
                    lockForUpdate: true,
                );

                if (!$eval['valid']) {
                    abort(422, $eval['message']);
                }

                $discountAmount = (float) $eval['discount_amount'];
                $couponFreeShipping = (bool) $eval['free_shipping'];
                $appliedCoupon = $eval['coupon'];
            }

            $shippingZone = $validated['shipping_zone'] ?? 'inside';
            $freeThreshold = (float) SiteSetting::get('ecommerce_free_shipping_threshold', 0);
            $afterDiscount = max(0, $subtotal - $discountAmount);
            if ($couponFreeShipping || ($freeThreshold > 0 && $afterDiscount >= $freeThreshold)) {
                $shippingCost = 0.0;
            } else {
                $shippingCost = match ($shippingZone) {
                    'outside' => (float) SiteSetting::get('ecommerce_shipping_outside', 120),
                    'sub_dhaka' => (float) SiteSetting::get('ecommerce_shipping_sub_dhaka', 90),
                    default => (float) SiteSetting::get('ecommerce_shipping_inside', 60),
                };
            }

            $totalAmount = max(0, round($subtotal - $discountAmount + $shippingCost, 2));

            $trackingCode = 'TRK-' . strtoupper(Str::random(8));
            $orderNumber = 'WEB-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5));

            $order = SalesOrder::withoutGlobalScopes()->create([
                'team_id' => $teamId,
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouseId,
                'order_number' => $orderNumber,
                'order_date' => now()->toDateString(),
                'status' => 'draft',
                'channel' => 'ecommerce',
                'payment_status' => 'unpaid',
                'payment_gateway' => $validated['payment_gateway'],
                'order_tracking_code' => $trackingCode,
                'shipping_address' => $validated['shipping_address'],
                'subtotal' => $subtotal,
                'tax_amount' => 0,
                'discount_amount' => $discountAmount,
                'coupon_code' => $appliedCoupon?->code,
                'shipping_cost' => $shippingCost,
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($appliedCoupon) {
                $appliedCoupon->increment('used_count');
            }

            foreach ($flashIncrements as $flashItemId => $qty) {
                \App\Models\FlashSaleItem::where('id', $flashItemId)->increment('sold_qty', $qty);
            }

            foreach ($lineItems as $line) {
                SalesOrderItem::create(array_merge($line, [
                    'team_id' => $teamId,
                    'sales_order_id' => $order->id,
                ]));
            }

            IncompleteCheckout::withoutGlobalScopes()
                ->where('team_id', $teamId)
                ->where('customer_phone', $validated['customer_phone'])
                ->where('status', 'pending')
                ->update([
                    'status' => 'converted',
                    'converted_order_id' => $order->id,
                ]);

            return $order->load('items.product:id,name,slug,image');
        });

        $paymentUrl = null;
        if ($validated['payment_gateway'] === 'sslcommerz') {
            $paymentUrl = $this->initiateSslcommerz($order, $validated);
        } else {
            app(OrderSmsService::class)->sendOrderConfirmation($order);
        }

        return response()->json([
            'message' => 'Order placed successfully.',
            'order_number' => $order->order_number,
            'order_tracking_code' => $order->order_tracking_code,
            'subtotal' => (float) $order->subtotal,
            'discount_amount' => (float) $order->discount_amount,
            'shipping_cost' => (float) $order->shipping_cost,
            'total_amount' => (float) $order->total_amount,
            'payment_gateway' => $order->payment_gateway,
            'payment_url' => $paymentUrl,
        ], 201);
    }

    private function formatTrackedOrder(SalesOrder $order, bool $maskPii = false): array
    {
        $customer = $order->customer;
        $address = $order->shipping_address;

        if ($maskPii && $customer) {
            $phone = (string) ($customer->phone ?? '');
            $customerData = [
                'name' => $customer->name ? mb_substr($customer->name, 0, 1) . '***' : null,
                'phone' => strlen($phone) >= 4 ? str_repeat('*', max(0, strlen($phone) - 4)) . substr($phone, -4) : null,
            ];
            $address = is_array($address) ? ['city' => $address['city'] ?? null] : null;
        } else {
            $customerData = $customer;
        }

        return [
            'order_number' => $order->order_number,
            'order_tracking_code' => $order->order_tracking_code,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_gateway' => $order->payment_gateway,
            'courier_provider' => $order->courier_provider,
            'courier_tracking_code' => $order->courier_tracking_code,
            'courier_status' => $order->courier_status,
            'subtotal' => (float) $order->subtotal,
            'discount_amount' => (float) $order->discount_amount,
            'shipping_cost' => (float) $order->shipping_cost,
            'total_amount' => (float) $order->total_amount,
            'shipping_address' => $address,
            'order_date' => $order->order_date,
            'customer' => $customerData,
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => (float) $item->subtotal,
                'product' => $item->product ? [
                    'id' => $item->product->id,
                    'name' => $item->product->name,
                    'slug' => $item->product->slug,
                    'image_url' => $item->product->image_url,
                ] : null,
            ])->values(),
        ];
    }

    public function track(string $trackingCode): JsonResponse
    {
        $order = SalesOrder::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('order_tracking_code', $trackingCode)
            ->with(['items.product:id,name,slug,image', 'customer:id,name,phone,email'])
            ->firstOrFail();

        return response()->json($this->formatTrackedOrder($order, maskPii: true));
    }

    public function trackLookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => 'required|string|max:100',
            'contact' => 'required|string|max:255',
        ]);

        $code = trim($validated['order_number']);
        $contact = strtolower(trim($validated['contact']));

        $order = SalesOrder::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('channel', 'ecommerce')
            ->where(function ($q) use ($code) {
                $q->where('order_number', $code)
                    ->orWhere('order_tracking_code', $code);
            })
            ->whereHas('customer', function ($q) use ($contact) {
                $q->where('phone', $contact)
                    ->orWhereRaw('LOWER(email) = ?', [$contact]);
            })
            ->with(['items.product:id,name,slug,image', 'customer:id,name,phone,email'])
            ->first();

        if (!$order) {
            return response()->json(['message' => 'No matching order found.'], 404);
        }

        return response()->json($this->formatTrackedOrder($order));
    }

    public function requestReturn(Request $request, string $orderNumber): JsonResponse
    {
        $validated = $request->validate([
            'contact' => 'required|string|max:255',
            'refund_type' => 'nullable|in:credit_note,cash_refund,exchange,replacement',
            'reason' => 'required|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'items' => 'nullable|array|min:1',
            'items.*.product_id' => 'required_with:items|integer',
            'items.*.quantity' => 'required_with:items|numeric|min:1',
            'items.*.condition' => 'nullable|in:sellable,defective,damaged',
        ]);

        $teamId = $this->teamId();
        $contact = strtolower(trim($validated['contact']));

        $order = SalesOrder::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('channel', 'ecommerce')
            ->where(function ($q) use ($orderNumber) {
                $q->where('order_number', $orderNumber)
                    ->orWhere('order_tracking_code', $orderNumber);
            })
            ->whereHas('customer', function ($q) use ($contact) {
                $q->where('phone', $contact)
                    ->orWhereRaw('LOWER(email) = ?', [$contact]);
            })
            ->with('items')
            ->first();

        if (!$order) {
            return response()->json(['message' => 'No matching order found.'], 404);
        }

        if (!in_array($order->status, ['dispatched', 'completed'], true)) {
            return response()->json(['message' => 'Only dispatched or completed orders can be returned.'], 422);
        }

        $return = DB::transaction(function () use ($order, $validated, $teamId) {
            $returnNumber = 'RET-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5));

            $requestedItems = !empty($validated['items'])
                ? $validated['items']
                : $order->items->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => $i->quantity, 'condition' => 'sellable'])->all();

            $orderItemsByProduct = $order->items->keyBy('product_id');
            $returnItems = [];
            $refundTotal = 0.0;

            foreach ($requestedItems as $reqItem) {
                $orderItem = $orderItemsByProduct->get((int) $reqItem['product_id']);
                if (!$orderItem) {
                    abort(422, 'Requested return item does not belong to this order.');
                }
                $qty = min((float) $reqItem['quantity'], (float) $orderItem->quantity);
                if ($qty <= 0) {
                    continue;
                }
                $unitPrice = (float) $orderItem->unit_price;
                $subtotal = round($unitPrice * $qty, 2);
                $refundTotal += $subtotal;

                $returnItems[] = [
                    'team_id' => $teamId,
                    'sales_order_item_id' => $orderItem->id,
                    'product_id' => $orderItem->product_id,
                    'product_variant_id' => $orderItem->product_variant_id,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'condition' => $reqItem['condition'] ?? 'sellable',
                    'action_taken' => ($reqItem['condition'] ?? 'sellable') === 'sellable' ? 'restock' : 'repair',
                ];
            }

            if (empty($returnItems)) {
                abort(422, 'No valid items selected for return.');
            }

            $productReturn = ProductReturn::withoutGlobalScopes()->create([
                'team_id' => $teamId,
                'sales_order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'warehouse_id' => $order->warehouse_id,
                'return_number' => $returnNumber,
                'status' => 'pending',
                'refund_type' => $validated['refund_type'] ?? 'exchange',
                'refund_amount' => $refundTotal,
                'reason' => trim($validated['reason']),
                'notes' => isset($validated['notes']) ? trim($validated['notes']) : null,
            ]);

            foreach ($returnItems as $ri) {
                ProductReturnItem::withoutGlobalScopes()->create(array_merge($ri, [
                    'product_return_id' => $productReturn->id,
                ]));
            }

            return $productReturn;
        });

        return response()->json([
            'message' => 'Return request submitted. Our team will review it shortly.',
            'return_number' => $return->return_number,
            'status' => $return->status,
            'refund_type' => $return->refund_type,
            'refund_amount' => (float) $return->refund_amount,
        ], 201);
    }

    private function initiateSslcommerz(SalesOrder $order, array $validated): ?string
    {
        $storeId = config('sslcommerz.store_id');
        $storePass = config('sslcommerz.store_password');
        if (!$storeId || !$storePass) {
            return null;
        }

        $payload = [
            'store_id' => $storeId,
            'store_passwd' => $storePass,
            'total_amount' => $order->total_amount,
            'currency' => 'BDT',
            'tran_id' => $order->order_tracking_code,
            'success_url' => url('/api/v1/store/sslcommerz/success'),
            'fail_url' => url('/api/v1/store/sslcommerz/fail'),
            'cancel_url' => url('/api/v1/store/sslcommerz/cancel'),
            'ipn_url' => url('/api/v1/store/sslcommerz/ipn'),
            'shipping_method' => 'Courier',
            'product_name' => 'Order ' . $order->order_number,
            'product_category' => 'General',
            'product_profile' => 'general',
            'cus_name' => $validated['customer_name'],
            'cus_email' => $validated['customer_email'] ?? 'customer@example.com',
            'cus_add1' => $validated['shipping_address']['street'] ?? 'Dhaka',
            'cus_city' => $validated['shipping_address']['city'] ?? 'Dhaka',
            'cus_country' => 'Bangladesh',
            'cus_phone' => $validated['customer_phone'],
            'ship_name' => $validated['customer_name'],
            'ship_add1' => $validated['shipping_address']['street'] ?? 'Dhaka',
            'ship_city' => $validated['shipping_address']['city'] ?? 'Dhaka',
            'ship_country' => 'Bangladesh',
        ];

        try {
            $response = Http::timeout(10)->asForm()->post(config('sslcommerz.api_url'), $payload);

            return $response->ok() ? $response->json('GatewayPageURL') : null;
        } catch (\Throwable $e) {
            Log::warning('SSLCommerz initiate failed', ['order' => $order->order_number, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private function validateSslcommerzTransaction(string $valId, float $expectedAmount, string $expectedTranId): bool
    {
        $storeId = config('sslcommerz.store_id');
        $storePass = config('sslcommerz.store_password');
        if (!$storeId || !$storePass || !$valId) {
            return false;
        }

        try {
            $response = Http::timeout(10)->get(config('sslcommerz.validation_url'), [
                'val_id' => $valId,
                'store_id' => $storeId,
                'store_passwd' => $storePass,
                'format' => 'json',
            ]);
        } catch (\Throwable $e) {
            Log::warning('SSLCommerz validation failed', ['tran_id' => $expectedTranId, 'error' => $e->getMessage()]);

            return false;
        }

        if (!$response->ok()) {
            return false;
        }

        $status = $response->json('status');
        $amount = (float) $response->json('amount');
        $tranId = (string) $response->json('tran_id', '');

        return in_array($status, ['VALID', 'VALIDATED'], true)
            && $amount >= $expectedAmount
            && $tranId === $expectedTranId;
    }

    private function finalizeSslcommerzPayment(string $tranId, string $valId): void
    {
        $order = SalesOrder::withoutGlobalScopes()
            ->where('order_tracking_code', $tranId)
            ->first();

        if (!$order || $order->payment_status === 'paid') {
            return;
        }

        if (!$this->validateSslcommerzTransaction($valId, (float) $order->total_amount, (string) $order->order_tracking_code)) {
            return;
        }

        DB::transaction(function () use ($order, $valId) {
            $locked = SalesOrder::withoutGlobalScopes()
                ->where('id', $order->id)
                ->lockForUpdate()
                ->first();

            if (!$locked || $locked->payment_status === 'paid') {
                return;
            }

            $locked->update([
                'payment_status' => 'paid',
                'paid_amount' => $locked->total_amount,
                'gateway_transaction_id' => $valId,
            ]);

            DB::afterCommit(fn () => app(OrderSmsService::class)->sendOrderConfirmation($locked));
        });
    }

    public function sslcommerzSuccess(Request $request): RedirectResponse
    {
        $tranId = (string) $request->input('tran_id', '');
        $valId = (string) $request->input('val_id', '');

        if ($tranId !== '' && $valId !== '') {
            $this->finalizeSslcommerzPayment($tranId, $valId);
        }

        $frontend = rtrim((string) config('sslcommerz.frontend_url'), '/');

        return redirect()->away("{$frontend}/track-order?" . http_build_query(['code' => $tranId, 'payment' => 'success']));
    }

    public function sslcommerzFail(Request $request): RedirectResponse
    {
        $tranId = (string) $request->input('tran_id', '');
        $frontend = rtrim((string) config('sslcommerz.frontend_url'), '/');

        return redirect()->away("{$frontend}/track-order?" . http_build_query(['code' => $tranId, 'payment' => 'failed']));
    }

    public function sslcommerzCancel(Request $request): RedirectResponse
    {
        $tranId = (string) $request->input('tran_id', '');
        $frontend = rtrim((string) config('sslcommerz.frontend_url'), '/');

        return redirect()->away("{$frontend}/track-order?" . http_build_query(['code' => $tranId, 'payment' => 'cancelled']));
    }

    public function sslcommerzIpn(Request $request): JsonResponse
    {
        $tranId = (string) $request->input('tran_id', '');
        $valId = (string) $request->input('val_id', '');
        $status = $request->input('status');

        if ($tranId !== '' && $valId !== '' && in_array($status, ['VALID', 'VALIDATED'], true)) {
            $this->finalizeSslcommerzPayment($tranId, $valId);
        }

        return response()->json(['status' => 'ok']);
    }
}
