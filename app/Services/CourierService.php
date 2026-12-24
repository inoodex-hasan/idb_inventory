<?php

namespace App\Services;

use App\Models\SalesOrder;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CourierService
{
    public function dispatch(SalesOrder $order, string $provider): array
    {
        $order->loadMissing('customer');

        $result = match ($provider) {
            'steadfast' => $this->dispatchSteadfast($order),
            'pathao' => $this->dispatchPathao($order),
            'redx' => $this->dispatchRedx($order),
            default => throw new RuntimeException("Unsupported courier provider: {$provider}"),
        };

        $order->update([
            'courier_provider' => $provider,
            'courier_consignment_id' => $result['consignment_id'],
            'courier_tracking_code' => $result['tracking_code'],
            'courier_status' => $result['status'],
            'courier_dispatched_at' => now(),
        ]);

        return $result;
    }

    public function track(SalesOrder $order): array
    {
        if (!$order->courier_provider || !$order->courier_consignment_id) {
            throw new RuntimeException('Order has not been dispatched to a courier yet.');
        }

        $status = match ($order->courier_provider) {
            'steadfast' => $this->trackSteadfast($order->courier_consignment_id),
            'pathao' => $this->trackPathao($order->courier_consignment_id),
            'redx' => $this->trackRedx($order->courier_tracking_code ?? $order->courier_consignment_id),
            default => throw new RuntimeException("Unsupported courier provider: {$order->courier_provider}"),
        };

        $order->update(['courier_status' => $status]);

        return ['provider' => $order->courier_provider, 'status' => $status];
    }

    private function codAmount(SalesOrder $order): float
    {
        return $order->payment_status === 'paid'
            ? 0.0
            : max(0.0, (float) $order->total_amount - (float) $order->paid_amount);
    }

    private function recipientAddress(SalesOrder $order): string
    {
        $addr = $order->shipping_address ?? [];
        if (is_array($addr)) {
            return trim(implode(', ', array_filter([
                $addr['street'] ?? null,
                $addr['city'] ?? null,
                $addr['postal_code'] ?? null,
            ])));
        }

        return (string) ($order->customer?->address ?? 'Dhaka');
    }

    private function dispatchSteadfast(SalesOrder $order): array
    {
        $cfg = config('courier.steadfast');
        $response = Http::timeout(10)->withHeaders([
            'Api-Key' => $cfg['api_key'],
            'Secret-Key' => $cfg['secret_key'],
        ])->post(rtrim($cfg['base_url'], '/') . '/create_order', [
            'invoice' => $order->order_number,
            'recipient_name' => $order->customer?->name ?? 'Customer',
            'recipient_phone' => $order->customer?->phone ?? '',
            'recipient_address' => $this->recipientAddress($order),
            'cod_amount' => $this->codAmount($order),
            'note' => $order->notes ?? '',
        ]);

        if (!$response->ok() || $response->json('status') !== 200) {
            throw new RuntimeException('Steadfast dispatch failed: ' . $response->body());
        }

        $consignment = $response->json('consignment', []);

        return [
            'consignment_id' => (string) ($consignment['consignment_id'] ?? ''),
            'tracking_code' => (string) ($consignment['tracking_code'] ?? ''),
            'status' => (string) ($consignment['status'] ?? 'in_review'),
        ];
    }

    private function trackSteadfast(string $consignmentId): string
    {
        $cfg = config('courier.steadfast');
        $response = Http::timeout(10)->withHeaders([
            'Api-Key' => $cfg['api_key'],
            'Secret-Key' => $cfg['secret_key'],
        ])->get(rtrim($cfg['base_url'], '/') . "/status_by_cid/{$consignmentId}");

        if (!$response->ok()) {
            throw new RuntimeException('Steadfast tracking failed: ' . $response->body());
        }

        return (string) ($response->json('delivery_status') ?? 'unknown');
    }

    private function pathaoToken(): string
    {
        $cfg = config('courier.pathao');
        $response = Http::timeout(10)->post(rtrim($cfg['base_url'], '/') . '/aladdin/api/v1/issue-token', [
            'client_id' => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'username' => $cfg['username'],
            'password' => $cfg['password'],
            'grant_type' => 'password',
        ]);

        if (!$response->ok() || !$response->json('access_token')) {
            throw new RuntimeException('Pathao auth failed: ' . $response->body());
        }

        return (string) $response->json('access_token');
    }

    private function dispatchPathao(SalesOrder $order): array
    {
        $cfg = config('courier.pathao');
        $token = $this->pathaoToken();

        $response = Http::timeout(10)->withToken($token)->post(rtrim($cfg['base_url'], '/') . '/aladdin/api/v1/orders', [
            'store_id' => (int) $cfg['store_id'],
            'merchant_order_id' => $order->order_number,
            'recipient_name' => $order->customer?->name ?? 'Customer',
            'recipient_phone' => $order->customer?->phone ?? '',
            'recipient_address' => $this->recipientAddress($order),
            'delivery_type' => 48,
            'item_type' => 2,
            'item_quantity' => max(1, (int) $order->items()->sum('quantity')),
            'item_weight' => 0.5,
            'amount_to_collect' => $this->codAmount($order),
            'special_instruction' => $order->notes ?? '',
        ]);

        if (!$response->ok() || !$response->json('data.consignment_id')) {
            throw new RuntimeException('Pathao dispatch failed: ' . $response->body());
        }

        $data = $response->json('data', []);

        return [
            'consignment_id' => (string) ($data['consignment_id'] ?? ''),
            'tracking_code' => (string) ($data['consignment_id'] ?? ''),
            'status' => (string) ($data['order_status'] ?? 'Pending'),
        ];
    }

    private function trackPathao(string $consignmentId): string
    {
        $cfg = config('courier.pathao');
        $token = $this->pathaoToken();

        $response = Http::timeout(10)->withToken($token)->get(rtrim($cfg['base_url'], '/') . "/aladdin/api/v1/orders/{$consignmentId}/info");

        if (!$response->ok()) {
            throw new RuntimeException('Pathao tracking failed: ' . $response->body());
        }

        return (string) ($response->json('data.order_status') ?? 'unknown');
    }

    private function dispatchRedx(SalesOrder $order): array
    {
        $cfg = config('courier.redx');
        $addr = $order->shipping_address ?? [];

        $response = Http::timeout(10)->withToken($cfg['access_token'])->post(rtrim($cfg['base_url'], '/') . '/parcel', [
            'customer_name' => $order->customer?->name ?? 'Customer',
            'customer_phone' => $order->customer?->phone ?? '',
            'delivery_area' => is_array($addr) ? ($addr['city'] ?? 'Dhaka') : 'Dhaka',
            'delivery_area_id' => 1,
            'customer_address' => $this->recipientAddress($order),
            'merchant_invoice_id' => $order->order_number,
            'cash_collection_amount' => $this->codAmount($order),
            'parcel_weight' => 500,
            'instruction' => $order->notes ?? '',
        ]);

        if (!$response->ok() || !$response->json('tracking_id')) {
            throw new RuntimeException('RedX dispatch failed: ' . $response->body());
        }

        $trackingId = (string) $response->json('tracking_id');

        return [
            'consignment_id' => $trackingId,
            'tracking_code' => $trackingId,
            'status' => 'pickup_pending',
        ];
    }

    private function trackRedx(string $trackingId): string
    {
        $cfg = config('courier.redx');
        $response = Http::timeout(10)->withToken($cfg['access_token'])->get(rtrim($cfg['base_url'], '/') . "/parcel/info/{$trackingId}");

        if (!$response->ok()) {
            throw new RuntimeException('RedX tracking failed: ' . $response->body());
        }

        return (string) ($response->json('parcel.status') ?? 'unknown');
    }
}
