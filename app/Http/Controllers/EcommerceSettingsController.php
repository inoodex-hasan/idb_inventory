<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesEcommerce;
use App\Models\BlockedCustomer;
use App\Models\IncompleteCheckout;
use App\Models\SiteSetting;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class EcommerceSettingsController extends Controller
{
    use AuthorizesEcommerce;

    public function index()
    {
        $this->authorizeEcommerce();
        $user = Auth::user();
        $teamId = $user->current_team_id;
        $warehouses = Warehouse::where('team_id', $teamId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_default']);

        return Inertia::render('Ecommerce/Settings', [
            'warehouses' => $warehouses,
            'settings' => [
                'ecommerce_warehouse_id' => SiteSetting::get('ecommerce_warehouse_id', (string) ($warehouses->first()?->id ?? '')),
                'ecommerce_cod_enabled' => (bool) SiteSetting::get('ecommerce_cod_enabled', true),
                'ecommerce_shipping_inside' => (float) SiteSetting::get('ecommerce_shipping_inside', 60),
                'ecommerce_shipping_sub_dhaka' => (float) SiteSetting::get('ecommerce_shipping_sub_dhaka', 90),
                'ecommerce_shipping_outside' => (float) SiteSetting::get('ecommerce_shipping_outside', 120),
                'ecommerce_free_shipping_threshold' => (float) SiteSetting::get('ecommerce_free_shipping_threshold', 0),
                'ecommerce_store_announcement' => SiteSetting::get('ecommerce_store_announcement', ''),
                'checkout_guard_enabled' => SiteSetting::get('checkout_guard_enabled', '1') === '1',
                'checkout_guard_duplicate_minutes' => (int) SiteSetting::get('checkout_guard_duplicate_minutes', 10),
                'ecommerce_order_sms_enabled' => SiteSetting::get('ecommerce_order_sms_enabled', '0') === '1',
                'ecommerce_dispatch_sms_enabled' => SiteSetting::get('ecommerce_dispatch_sms_enabled', '0') === '1',
                'ecommerce_tracking_base_url' => (string) SiteSetting::get('ecommerce_tracking_base_url', ''),
                'ecommerce_order_sms_template' => (string) SiteSetting::get('ecommerce_order_sms_template', \App\Services\OrderSmsService::DEFAULT_ORDER_TEMPLATE),
                'ecommerce_dispatch_sms_template' => (string) SiteSetting::get('ecommerce_dispatch_sms_template', \App\Services\OrderSmsService::DEFAULT_DISPATCH_TEMPLATE),
                'sslcz_store_id' => config('sslcommerz.store_id', ''),
                'sslcz_store_password' => '',
                'sslcz_sandbox' => (bool) config('sslcommerz.sandbox', true),
                'sslcz_frontend_url' => config('sslcommerz.frontend_url', 'http://localhost:3000'),
                'steadfast_api_key' => config('courier.steadfast.api_key', ''),
                'steadfast_secret_key' => '',
                'pathao_client_id' => config('courier.pathao.client_id', ''),
                'pathao_client_secret' => '',
                'pathao_username' => config('courier.pathao.username', ''),
                'pathao_password' => '',
                'pathao_store_id' => config('courier.pathao.store_id', ''),
                'redx_access_token' => '',
                'fraud_check_api_url' => config('courier.fraud_check.api_url', 'https://bdcourier.com/api/courier-check'),
                'fraud_check_api_key' => '',
                'courier_webhook_secret' => '',
                'configured_secrets' => [
                    'sslcz_store_password' => !empty(config('sslcommerz.store_password')),
                    'steadfast_secret_key' => !empty(config('courier.steadfast.secret_key')),
                    'pathao_client_secret' => !empty(config('courier.pathao.client_secret')),
                    'pathao_password' => !empty(config('courier.pathao.password')),
                    'redx_access_token' => !empty(config('courier.redx.access_token')),
                    'fraud_check_api_key' => !empty(config('courier.fraud_check.api_key')),
                    'courier_webhook_secret' => !empty(config('courier.webhook_secret')),
                ],
            ],
            'blocked' => BlockedCustomer::where('team_id', $teamId)->latest('id')->limit(50)->get(),
            'incompleteCheckouts' => IncompleteCheckout::where('team_id', $teamId)->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request)
    {
        $this->authorizeEcommerce();
        $user = Auth::user();
        $teamId = $user->current_team_id;

        $validated = $request->validate([
            'ecommerce_warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('team_id', $teamId)],
            'ecommerce_cod_enabled' => ['boolean'],
            'ecommerce_shipping_inside' => ['required', 'numeric', 'min:0'],
            'ecommerce_shipping_sub_dhaka' => ['nullable', 'numeric', 'min:0'],
            'ecommerce_shipping_outside' => ['required', 'numeric', 'min:0'],
            'ecommerce_free_shipping_threshold' => ['nullable', 'numeric', 'min:0'],
            'ecommerce_store_announcement' => ['nullable', 'string', 'max:255'],
            'checkout_guard_enabled' => ['boolean'],
            'checkout_guard_duplicate_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'ecommerce_order_sms_enabled' => ['boolean'],
            'ecommerce_dispatch_sms_enabled' => ['boolean'],
            'ecommerce_tracking_base_url' => ['nullable', 'url', 'max:500'],
            'ecommerce_order_sms_template' => ['nullable', 'string', 'max:500'],
            'ecommerce_dispatch_sms_template' => ['nullable', 'string', 'max:500'],
            'sslcz_store_id' => ['nullable', 'string', 'max:255'],
            'sslcz_store_password' => ['nullable', 'string', 'max:255'],
            'sslcz_sandbox' => ['boolean'],
            'sslcz_frontend_url' => ['nullable', 'string', 'max:255'],
            'steadfast_api_key' => ['nullable', 'string', 'max:255'],
            'steadfast_secret_key' => ['nullable', 'string', 'max:255'],
            'pathao_client_id' => ['nullable', 'string', 'max:255'],
            'pathao_client_secret' => ['nullable', 'string', 'max:255'],
            'pathao_username' => ['nullable', 'string', 'max:255'],
            'pathao_password' => ['nullable', 'string', 'max:255'],
            'pathao_store_id' => ['nullable', 'string', 'max:255'],
            'redx_access_token' => ['nullable', 'string', 'max:1000'],
            'fraud_check_api_url' => ['nullable', 'url', 'max:500'],
            'fraud_check_api_key' => ['nullable', 'string', 'max:500'],
            'courier_webhook_secret' => ['nullable', 'string', 'max:255'],
        ]);

        SiteSetting::set('ecommerce_warehouse_id', (string) $validated['ecommerce_warehouse_id']);
        SiteSetting::set('ecommerce_cod_enabled', $request->boolean('ecommerce_cod_enabled') ? '1' : '0');
        SiteSetting::set('ecommerce_shipping_inside', (string) $validated['ecommerce_shipping_inside']);
        SiteSetting::set('ecommerce_shipping_sub_dhaka', (string) ($validated['ecommerce_shipping_sub_dhaka'] ?? 90));
        SiteSetting::set('ecommerce_shipping_outside', (string) $validated['ecommerce_shipping_outside']);
        SiteSetting::set('ecommerce_free_shipping_threshold', (string) ($validated['ecommerce_free_shipping_threshold'] ?? 0));
        SiteSetting::set('ecommerce_store_announcement', (string) ($validated['ecommerce_store_announcement'] ?? ''));
        SiteSetting::set('checkout_guard_enabled', $request->boolean('checkout_guard_enabled') ? '1' : '0');
        SiteSetting::set('checkout_guard_duplicate_minutes', (string) ($validated['checkout_guard_duplicate_minutes'] ?? 10));
        SiteSetting::set('ecommerce_order_sms_enabled', $request->boolean('ecommerce_order_sms_enabled') ? '1' : '0');
        SiteSetting::set('ecommerce_dispatch_sms_enabled', $request->boolean('ecommerce_dispatch_sms_enabled') ? '1' : '0');
        SiteSetting::set('ecommerce_tracking_base_url', (string) ($validated['ecommerce_tracking_base_url'] ?? ''));
        SiteSetting::set('ecommerce_order_sms_template', (string) ($validated['ecommerce_order_sms_template'] ?: \App\Services\OrderSmsService::DEFAULT_ORDER_TEMPLATE));
        SiteSetting::set('ecommerce_dispatch_sms_template', (string) ($validated['ecommerce_dispatch_sms_template'] ?: \App\Services\OrderSmsService::DEFAULT_DISPATCH_TEMPLATE));

        $envUpdates = [
            'SSLCZ_STORE_ID' => $validated['sslcz_store_id'] ?? '',
            'SSLCZ_SANDBOX' => $request->boolean('sslcz_sandbox') ? 'true' : 'false',
            'SSLCZ_FRONTEND_URL' => $validated['sslcz_frontend_url'] ?? 'http://localhost:3000',
            'STEADFAST_API_KEY' => $validated['steadfast_api_key'] ?? '',
            'PATHAO_CLIENT_ID' => $validated['pathao_client_id'] ?? '',
            'PATHAO_USERNAME' => $validated['pathao_username'] ?? '',
            'PATHAO_STORE_ID' => $validated['pathao_store_id'] ?? '',
            'FRAUD_CHECK_API_URL' => $validated['fraud_check_api_url'] ?? 'https://bdcourier.com/api/courier-check',
        ];

        // Only overwrite secrets when a new non-empty value is submitted
        $secretMap = [
            'SSLCZ_STORE_PASSWORD' => $validated['sslcz_store_password'] ?? '',
            'STEADFAST_SECRET_KEY' => $validated['steadfast_secret_key'] ?? '',
            'PATHAO_CLIENT_SECRET' => $validated['pathao_client_secret'] ?? '',
            'PATHAO_PASSWORD' => $validated['pathao_password'] ?? '',
            'REDX_ACCESS_TOKEN' => $validated['redx_access_token'] ?? '',
            'FRAUD_CHECK_API_KEY' => $validated['fraud_check_api_key'] ?? '',
            'COURIER_WEBHOOK_SECRET' => $validated['courier_webhook_secret'] ?? '',
        ];
        foreach ($secretMap as $envKey => $secretValue) {
            if ($secretValue !== '') {
                $envUpdates[$envKey] = $secretValue;
            }
        }

        $this->setEnvValues($envUpdates);

        Cache::forget('site_settings_shared_payload');
        Artisan::call('config:clear');

        return back()->with('success', 'E-Commerce settings & .env credentials updated.');
    }

    private function setEnvValues(array $values): void
    {
        $envPath = base_path('.env');
        if (!file_exists($envPath)) {
            return;
        }

        $content = file_get_contents($envPath);

        foreach ($values as $key => $rawValue) {
            if (!preg_match('/^[A-Z0-9_]+$/', (string) $key)) {
                continue;
            }
            $value = str_replace(["\r", "\n", "\0"], '', (string) $rawValue);
            $escaped = preg_match('/\s|[#"\'\\\\]/', $value)
                ? '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"'
                : $value;

            $pattern = "/^{$key}=.*/m";
            if (preg_match($pattern, $content)) {
                $content = preg_replace_callback($pattern, fn () => "{$key}={$escaped}", $content);
            } else {
                $content = rtrim($content) . "\n{$key}={$escaped}\n";
            }
        }

        file_put_contents($envPath, $content);
    }
}
