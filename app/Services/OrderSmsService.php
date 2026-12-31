<?php

namespace App\Services;

use App\Models\SalesOrder;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OrderSmsService
{
    public const DEFAULT_ORDER_TEMPLATE = 'Thanks {name}! Order #{order_number} confirmed. Total: {total}. Track: {tracking_code} {tracking_url}';
    public const DEFAULT_DISPATCH_TEMPLATE = 'Hi {name}, your order #{order_number} has been shipped via {courier}. Tracking: {courier_tracking} {tracking_url}';

    /**
     * Send an order confirmation SMS with tracking details (fires once per order).
     */
    public function sendOrderConfirmation(SalesOrder $order): bool
    {
        if (SiteSetting::get('ecommerce_order_sms_enabled', '0') !== '1') {
            return false;
        }

        $guardKey = "order_confirm_sms_sent_{$order->id}";
        if (!Cache::add($guardKey, 1, now()->addDays(30))) {
            return false;
        }

        $order->loadMissing('customer', 'team');
        $phone = $this->normalizePhone((string) ($order->customer?->phone ?? ''));
        if ($phone === '') {
            Cache::forget($guardKey);
            return false;
        }

        $template = (string) SiteSetting::get('ecommerce_order_sms_template', self::DEFAULT_ORDER_TEMPLATE);
        if (trim($template) === '') {
            $template = self::DEFAULT_ORDER_TEMPLATE;
        }

        $message = $this->renderTemplate($template, $order);

        $sent = $this->dispatch($phone, $message, [
            'event' => 'order_confirmation',
            'order_id' => $order->id,
            'order_number' => $order->order_number,
        ]);

        if (!$sent) {
            Cache::forget($guardKey);
        }

        return $sent;
    }

    /**
     * Send a courier dispatch SMS with courier tracking code.
     */
    public function sendDispatchNotification(SalesOrder $order): bool
    {
        if (SiteSetting::get('ecommerce_dispatch_sms_enabled', '0') !== '1') {
            return false;
        }

        $guardKey = "order_dispatch_sms_sent_{$order->id}";
        if (!Cache::add($guardKey, 1, now()->addDays(30))) {
            return false;
        }

        $order->loadMissing('customer', 'team');
        $phone = $this->normalizePhone((string) ($order->customer?->phone ?? ''));
        if ($phone === '') {
            Cache::forget($guardKey);
            return false;
        }

        $template = (string) SiteSetting::get('ecommerce_dispatch_sms_template', self::DEFAULT_DISPATCH_TEMPLATE);
        if (trim($template) === '') {
            $template = self::DEFAULT_DISPATCH_TEMPLATE;
        }

        $message = $this->renderTemplate($template, $order);

        $sent = $this->dispatch($phone, $message, [
            'event' => 'order_dispatch',
            'order_id' => $order->id,
            'order_number' => $order->order_number,
        ]);

        if (!$sent) {
            Cache::forget($guardKey);
        }

        return $sent;
    }

    public function renderTemplate(string $template, SalesOrder $order): string
    {
        $trackingBase = trim((string) SiteSetting::get('ecommerce_tracking_base_url', ''));
        $trackingCode = (string) ($order->order_tracking_code ?? '');
        $trackingUrl = '';
        if ($trackingBase !== '' && $trackingCode !== '') {
            $sep = str_contains($trackingBase, '?') ? '&' : '?';
            $trackingUrl = rtrim($trackingBase, '/') . $sep . 'code=' . urlencode($trackingCode);
        }

        $currency = $order->team?->currency_symbol ?? 'BDT ';
        $total = $currency . number_format((float) $order->total_amount, 2, '.', '');
        $storeName = $order->team?->name ?? config('app.name', 'Store');

        $replacements = [
            '{name}' => (string) ($order->customer?->name ?: 'Customer'),
            '{order_number}' => (string) ($order->order_number ?? ''),
            '{tracking_code}' => $trackingCode,
            '{tracking_url}' => $trackingUrl,
            '{total}' => $total,
            '{store_name}' => $storeName,
            '{courier}' => strtoupper((string) ($order->courier_provider ?? 'Courier')),
            '{courier_tracking}' => (string) ($order->courier_tracking_code ?: $trackingCode),
        ];

        return trim(preg_replace('/\s+/', ' ', strtr($template, $replacements)));
    }

    public function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw);
        if (!$digits) {
            return '';
        }

        if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
            return $digits;
        }
        if (str_starts_with($digits, '01') && strlen($digits) === 11) {
            return '88' . $digits;
        }
        if (str_starts_with($digits, '1') && strlen($digits) === 10) {
            return '880' . $digits;
        }

        return $digits;
    }

    protected function dispatch(string $number, string $message, array $context = []): bool
    {
        $driver = (string) (SiteSetting::get('sms_driver') ?: config('services.bulksmsbd.driver', 'log'));
        $apiKey = (string) (SiteSetting::get('bulksmsbd_api_key') ?: config('services.bulksmsbd.api_key', ''));
        $senderId = (string) (SiteSetting::get('bulksmsbd_sender_id') ?: config('services.bulksmsbd.sender_id', ''));
        $endpoint = (string) (SiteSetting::get('bulksmsbd_endpoint') ?: config('services.bulksmsbd.endpoint', 'https://bulksmsbd.net/api/smsapi'));

        if ($driver === 'log' || $apiKey === '' || $senderId === '') {
            Log::info('Order SMS dispatched (log driver)', array_merge($context, [
                'number' => $number,
                'message' => $message,
            ]));
            return true;
        }

        try {
            $response = Http::timeout(8)->asForm()->post($endpoint, [
                'api_key' => $apiKey,
                'type' => 'text',
                'number' => $number,
                'senderid' => $senderId,
                'message' => $message,
            ]);

            $payload = $response->json();
            $code = (string) ($payload['response_code'] ?? '');

            if ($response->successful() && $code === '202') {
                return true;
            }

            Log::error('Order SMS dispatch failed', array_merge($context, [
                'number' => $number,
                'status' => $response->status(),
                'response' => $payload ?? $response->body(),
            ]));
            return false;
        } catch (\Throwable $e) {
            Log::error('Order SMS dispatch exception', array_merge($context, [
                'number' => $number,
                'error' => $e->getMessage(),
            ]));
            return false;
        }
    }
}
