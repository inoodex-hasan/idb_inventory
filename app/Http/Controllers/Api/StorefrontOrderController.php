<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BlockedCustomer;
use App\Models\Customer;
use App\Models\IncompleteCheckout;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SiteSetting;
use App\Models\StockLevel;
use App\Models\Team;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        $validated = $request->validate([
            'session_key' => 'nullable|string|max:100',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'required|string|max:30',
            'customer_email' => 'nullable|email|max:255',
            'shipping_address' => 'nullable|array',
            'items' => 'nullable|array',
            'cart_total' => 'nullable|numeric|min:0',
        ]);

        $teamId = $this->teamId();

        $draft = IncompleteCheckout::withoutGlobalScopes()->updateOrCreate(
            [
                'team_id' => $teamId,
                'customer_phone' => $validated['customer_phone'],
                'status' => 'pending',
            ],
            [
                'session_key' => $validated['session_key'] ?? null,
                'customer_name' => $validated['customer_name'] ?? null,
                'customer_email' => $validated['customer_email'] ?? null,
                'shipping_address' => $validated['shipping_address'] ?? null,
                'items' => $validated['items'] ?? null,
                'cart_total' => $validated['cart_total'] ?? 0,
                'ip_address' => $request->ip(),
            ]
        );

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

                $availableStock = (int) StockLevel::where('product_id', $product->id)
                    ->where('warehouse_id', $warehouseId)
                    ->sum('quantity');

                if ($availableStock < $item['quantity']) {
                    abort(422, "Insufficient stock for {$product->name}. Available: {$availableStock}.");
                }

                if ((float) ($product->offer_percent ?? 0) > 0) {
                    $unitPrice = round($unitPrice * (1 - ((float) $product->offer_percent / 100)), 2);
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

            $trackingCode = 'TRK-' . strtoupper(Str::random(8));
            $orderNumber = 'WEB-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5));

            $order = SalesOrder::withoutGlobalScopes()->create([
                'team_id' => $teamId,
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouseId,
                'order_number' => $orderNumber,
                'order_date' => now()->toDateString(),
                'status' => 'pending',
                'channel' => 'ecommerce',
                'payment_status' => 'unpaid',
                'payment_gateway' => $validated['payment_gateway'],
                'order_tracking_code' => $trackingCode,
                'shipping_address' => $validated['shipping_address'],
                'subtotal' => $subtotal,
                'tax_amount' => 0,
                'discount_amount' => 0,
                'shipping_cost' => 0,
                'total_amount' => $subtotal,
                'paid_amount' => 0,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($lineItems as $line) {
                SalesOrderItem::create(array_merge($line, [
                    'team_id' => $teamId,
                    'sales_order_id' => $order->id,
                ]));
            }

            return $order->load('items.product:id,name,slug,image');
        });

        $paymentUrl = null;
        if ($validated['payment_gateway'] === 'sslcommerz') {
            $paymentUrl = $this->initiateSslcommerz($order, $validated);
        }

        return response()->json([
            'message' => 'Order placed successfully.',
            'order_number' => $order->order_number,
            'order_tracking_code' => $order->order_tracking_code,
            'total_amount' => (float) $order->total_amount,
            'payment_gateway' => $order->payment_gateway,
            'payment_url' => $paymentUrl,
        ], 201);
    }

    public function track(string $trackingCode): JsonResponse
    {
        $order = SalesOrder::withoutGlobalScopes()
            ->where('team_id', $this->teamId())
            ->where('order_tracking_code', $trackingCode)
            ->with(['items.product:id,name,slug,image', 'customer:id,name,phone'])
            ->firstOrFail();

        return response()->json([
            'order_number' => $order->order_number,
            'order_tracking_code' => $order->order_tracking_code,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'payment_gateway' => $order->payment_gateway,
            'total_amount' => (float) $order->total_amount,
            'shipping_address' => $order->shipping_address,
            'order_date' => $order->order_date,
            'customer' => $order->customer,
            'items' => $order->items,
        ]);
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
            'success_url' => url('/api/store/sslcommerz/success'),
            'fail_url' => url('/api/store/sslcommerz/fail'),
            'cancel_url' => url('/api/store/sslcommerz/cancel'),
            'ipn_url' => url('/api/store/sslcommerz/ipn'),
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

        $response = Http::asForm()->post(config('sslcommerz.api_url'), $payload);

        return $response->json('GatewayPageURL');
    }

    private function validateSslcommerzTransaction(string $valId, float $expectedAmount, string $expectedTranId): bool
    {
        $storeId = config('sslcommerz.store_id');
        $storePass = config('sslcommerz.store_password');
        if (!$storeId || !$storePass || !$valId) {
            return false;
        }

        $response = Http::get(config('sslcommerz.validation_url'), [
            'val_id' => $valId,
            'store_id' => $storeId,
            'store_passwd' => $storePass,
            'format' => 'json',
        ]);

        if (!$response->ok()) {
            return false;
        }

        $status = $response->json('status');
        $amount = (float) $response->json('amount');
        $tranId = (string) $response->json('tran_id', '');

        return in_array($status, ['VALID', 'VALIDATED'], true)
            && $amount >= $expectedAmount
            && ($tranId === '' || $tranId === $expectedTranId);
    }

    public function sslcommerzSuccess(Request $request): RedirectResponse
    {
        $tranId = $request->input('tran_id');
        $valId = (string) $request->input('val_id', '');

        if ($tranId && $valId) {
            $order = SalesOrder::withoutGlobalScopes()
                ->where('order_tracking_code', $tranId)
                ->first();

            if ($order && $order->payment_status !== 'paid' && $this->validateSslcommerzTransaction($valId, (float) $order->total_amount, (string) $order->order_tracking_code)) {
                $order->update([
                    'payment_status' => 'paid',
                    'paid_amount' => $order->total_amount,
                    'gateway_transaction_id' => $valId,
                ]);
            }
        }

        $frontend = rtrim((string) config('sslcommerz.frontend_url'), '/');

        return redirect()->away("{$frontend}/track-order?code={$tranId}&payment=success");
    }

    public function sslcommerzFail(Request $request): RedirectResponse
    {
        $tranId = $request->input('tran_id');
        $frontend = rtrim((string) config('sslcommerz.frontend_url'), '/');

        return redirect()->away("{$frontend}/track-order?code={$tranId}&payment=failed");
    }

    public function sslcommerzCancel(Request $request): RedirectResponse
    {
        $tranId = $request->input('tran_id');
        $frontend = rtrim((string) config('sslcommerz.frontend_url'), '/');

        return redirect()->away("{$frontend}/track-order?code={$tranId}&payment=cancelled");
    }

    public function sslcommerzIpn(Request $request): JsonResponse
    {
        $tranId = $request->input('tran_id');
        $valId = (string) $request->input('val_id', '');
        $status = $request->input('status');

        if ($tranId && $valId && in_array($status, ['VALID', 'VALIDATED'], true)) {
            $order = SalesOrder::withoutGlobalScopes()
                ->where('order_tracking_code', $tranId)
                ->first();

            if ($order && $order->payment_status !== 'paid' && $this->validateSslcommerzTransaction($valId, (float) $order->total_amount, (string) $order->order_tracking_code)) {
                $order->update([
                    'payment_status' => 'paid',
                    'paid_amount' => $order->total_amount,
                    'gateway_transaction_id' => $valId,
                ]);
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
