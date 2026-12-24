<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FraudCheckService
{
    public function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            return '0' . substr($digits, 3);
        }

        return $digits;
    }

    public function check(string $rawPhone): array
    {
        $phone = $this->normalizePhone($rawPhone);
        $apiKey = (string) config('courier.fraud_check.api_key', '');
        $apiUrl = (string) config('courier.fraud_check.api_url', 'https://bdcourier.com/api/courier-check');
        $cacheMinutes = max(1, (int) config('courier.fraud_check.cache_minutes', 60));

        if ($phone === '') {
            return [
                'configured' => $apiKey !== '',
                'phone' => '',
                'risk_level' => 'unknown',
                'message' => 'Invalid phone number.',
            ];
        }

        if ($apiKey === '') {
            return [
                'configured' => false,
                'phone' => $phone,
                'risk_level' => 'unknown',
                'message' => 'Fraud check API key not configured (set FRAUD_CHECK_API_KEY in E-Commerce Settings → Couriers).',
            ];
        }

        $cacheKey = "fraud_check:{$phone}";
        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            $cached['cached'] = true;

            return $cached;
        }

        try {
            $response = Http::timeout(8)
                ->withToken($apiKey)
                ->acceptJson()
                ->post($apiUrl, ['phone' => $phone]);

            if (!$response->ok()) {
                Log::warning('Fraud check API error', ['status' => $response->status(), 'phone_suffix' => substr($phone, -4)]);

                return [
                    'configured' => true,
                    'phone' => $phone,
                    'risk_level' => 'unknown',
                    'message' => 'Fraud check service returned HTTP ' . $response->status(),
                ];
            }

            $payload = $response->json('courierData') ?? $response->json('data') ?? $response->json() ?? [];
            $summary = $payload['summary'] ?? null;

            $total = 0;
            $success = 0;
            $cancelled = 0;
            $couriers = [];

            if (is_array($summary)) {
                $total = (int) ($summary['total_parcel'] ?? 0);
                $success = (int) ($summary['success_parcel'] ?? 0);
                $cancelled = (int) ($summary['cancelled_parcel'] ?? 0);
            }

            foreach ($payload as $name => $stats) {
                if ($name === 'summary' || !is_array($stats)) {
                    continue;
                }
                $cTotal = (int) ($stats['total_parcel'] ?? 0);
                $cSuccess = (int) ($stats['success_parcel'] ?? 0);
                $cCancel = (int) ($stats['cancelled_parcel'] ?? 0);
                $couriers[$name] = [
                    'total' => $cTotal,
                    'success' => $cSuccess,
                    'cancelled' => $cCancel,
                    'ratio' => $cTotal > 0 ? (int) round(($cSuccess / $cTotal) * 100) : null,
                ];
                if (!is_array($summary)) {
                    $total += $cTotal;
                    $success += $cSuccess;
                    $cancelled += $cCancel;
                }
            }

            $ratio = $total > 0 ? (int) round(($success / $total) * 100) : null;
            $risk = match (true) {
                $ratio === null => 'unknown',
                $ratio >= 80 => 'low',
                $ratio >= 50 => 'medium',
                default => 'high',
            };

            $result = [
                'configured' => true,
                'phone' => $phone,
                'total_parcel' => $total,
                'success_parcel' => $success,
                'cancelled_parcel' => $cancelled,
                'success_ratio' => $ratio,
                'risk_level' => $risk,
                'couriers' => $couriers,
                'cached' => false,
            ];

            Cache::put($cacheKey, $result, now()->addMinutes($cacheMinutes));

            return $result;
        } catch (\Throwable $e) {
            Log::warning('Fraud check request failed', ['error' => $e->getMessage()]);

            return [
                'configured' => true,
                'phone' => $phone,
                'risk_level' => 'unknown',
                'message' => 'Could not reach fraud check service.',
            ];
        }
    }
}
