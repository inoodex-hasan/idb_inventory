<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourierWebhookController extends Controller
{
    public function handle(Request $request, string $provider): JsonResponse
    {
        $provider = strtolower(trim($provider));
        if (!in_array($provider, ['steadfast', 'pathao', 'redx'], true)) {
            return response()->json(['message' => 'Unsupported courier provider.'], 404);
        }

        $expected = (string) config('courier.webhook_secret', '');
        $provided = (string) $request->header('X-Webhook-Secret', '');
        if ($expected === '' || !hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Unauthorized webhook request.'], 401);
        }

        $orderRef = match ($provider) {
            'steadfast' => (string) ($request->input('invoice') ?? ''),
            'pathao' => (string) ($request->input('merchant_order_id') ?? ''),
            'redx' => (string) ($request->input('merchant_invoice_id') ?? ''),
        };
        $consignmentRef = match ($provider) {
            'steadfast' => (string) ($request->input('consignment_id') ?? $request->input('tracking_code') ?? ''),
            'pathao' => (string) ($request->input('consignment_id') ?? ''),
            'redx' => (string) ($request->input('tracking_id') ?? ''),
        };
        $rawStatus = match ($provider) {
            'steadfast' => (string) ($request->input('status') ?? ''),
            'pathao' => (string) ($request->input('order_status') ?? $request->input('event') ?? ''),
            'redx' => (string) ($request->input('status') ?? ''),
        };

        $updatedOrder = \Illuminate\Support\Facades\DB::transaction(function () use ($orderRef, $consignmentRef, $provider, $rawStatus) {
            $order = SalesOrder::withoutGlobalScopes()
                ->where('channel', 'ecommerce')
                ->where(function ($q) use ($orderRef, $consignmentRef) {
                    if ($orderRef !== '') {
                        $q->where('order_number', $orderRef);
                    }
                    if ($consignmentRef !== '') {
                        $orderRef !== ''
                            ? $q->orWhere('courier_consignment_id', $consignmentRef)->orWhere('courier_tracking_code', $consignmentRef)
                            : $q->where('courier_consignment_id', $consignmentRef)->orWhere('courier_tracking_code', $consignmentRef);
                    }
                })
                ->lockForUpdate()
                ->first();

            if (!$order) {
                return null;
            }

            $normalized = strtolower(trim($rawStatus));
            $updates = [
                'courier_provider' => $order->courier_provider ?: $provider,
                'courier_status' => $rawStatus !== '' ? $rawStatus : $order->courier_status,
            ];

            $deliveredStatuses = ['delivered', 'order_delivered', 'partial_delivered', 'parcel_delivered'];
            $returnStatuses = ['cancelled', 'returned', 'order_return', 'delivery_failed', 'return_to_merchant', 'return'];

            if (in_array($normalized, $deliveredStatuses, true) && $order->status !== 'cancelled') {
                $updates['status'] = 'completed';
                if ($order->payment_gateway === 'cod' && $order->payment_status !== 'paid') {
                    $updates['payment_status'] = 'paid';
                    $updates['paid_amount'] = $order->total_amount;
                }
            } elseif (in_array($normalized, $returnStatuses, true)) {
                $stamp = now()->format('Y-m-d H:i');
                $flagNote = "[Webhook {$provider} @ {$stamp}] Status: {$rawStatus}";
                $updates['notes'] = trim(($order->notes ? $order->notes . "\n" : '') . $flagNote);
            }

            $order->update($updates);

            return $order;
        });

        if (!$updatedOrder) {
            return response()->json(['message' => 'Order not found.'], 404);
        }

        return response()->json([
            'status' => 'ok',
            'order_number' => $updatedOrder->order_number,
            'courier_status' => $updatedOrder->courier_status,
            'order_status' => $updatedOrder->status,
        ]);
    }
}
