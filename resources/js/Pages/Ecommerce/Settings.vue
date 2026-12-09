<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    warehouses: Array,
    settings: Object,
});

const form = useForm({
    ecommerce_warehouse_id: props.settings?.ecommerce_warehouse_id || '',
    ecommerce_cod_enabled: Boolean(props.settings?.ecommerce_cod_enabled),
    ecommerce_shipping_inside: props.settings?.ecommerce_shipping_inside ?? 60,
    ecommerce_shipping_outside: props.settings?.ecommerce_shipping_outside ?? 120,
    ecommerce_store_announcement: props.settings?.ecommerce_store_announcement || '',
    sslcz_store_id: props.settings?.sslcz_store_id || '',
    sslcz_store_password: props.settings?.sslcz_store_password || '',
    sslcz_sandbox: Boolean(props.settings?.sslcz_sandbox ?? true),
    sslcz_frontend_url: props.settings?.sslcz_frontend_url || 'http://localhost:3000',
    steadfast_api_key: props.settings?.steadfast_api_key || '',
    steadfast_secret_key: props.settings?.steadfast_secret_key || '',
    pathao_client_id: props.settings?.pathao_client_id || '',
    pathao_client_secret: props.settings?.pathao_client_secret || '',
    pathao_username: props.settings?.pathao_username || '',
    pathao_password: props.settings?.pathao_password || '',
    pathao_store_id: props.settings?.pathao_store_id || '',
    redx_access_token: props.settings?.redx_access_token || '',
});

const submit = () => {
    form.post(route('ecommerce.settings.update'), { preserveScroll: true });
};
</script>

<template>
    <AppLayout>
        <Head title="E-Commerce Settings" />
        <template #header>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">E-Commerce &amp; Shipping Settings</h1>
        </template>

        <form @submit.prevent="submit" class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Fulfillment Warehouse *</label>
                    <select v-model="form.ecommerce_warehouse_id" required class="w-full rounded-xl border-slate-300 text-sm">
                        <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }} ({{ w.code }})</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Storefront Announcement</label>
                    <input v-model="form.ecommerce_store_announcement" type="text" maxlength="255" placeholder="Free delivery on orders over ৳2,000!" class="w-full rounded-xl border-slate-300 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Shipping (Inside City)</label>
                    <input v-model="form.ecommerce_shipping_inside" type="number" min="0" step="0.01" required class="w-full rounded-xl border-slate-300 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Shipping (Outside City)</label>
                    <input v-model="form.ecommerce_shipping_outside" type="number" min="0" step="0.01" required class="w-full rounded-xl border-slate-300 text-sm" />
                </div>
            </div>

            <label class="flex items-center gap-2.5 cursor-pointer pt-2">
                <input type="checkbox" v-model="form.ecommerce_cod_enabled" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                <span class="text-xs font-bold uppercase text-slate-700">Enable Cash on Delivery (COD)</span>
            </label>

            <!-- SSLCommerz Credentials -->
            <div class="border-t border-slate-200 pt-5 space-y-3">
                <h2 class="text-sm font-extrabold uppercase text-slate-800">SSLCommerz Payment Gateway (.env)</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Store ID</label>
                        <input v-model="form.sslcz_store_id" type="text" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Store Password</label>
                        <input v-model="form.sslcz_store_password" type="password" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Frontend URL (utshop)</label>
                        <input v-model="form.sslcz_frontend_url" type="text" placeholder="http://localhost:3000" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <label class="flex items-center gap-2.5 cursor-pointer pt-5">
                        <input type="checkbox" v-model="form.sslcz_sandbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                        <span class="text-xs font-bold uppercase text-slate-700">Sandbox Mode</span>
                    </label>
                </div>
            </div>

            <!-- Courier API Credentials -->
            <div class="border-t border-slate-200 pt-5 space-y-4">
                <h2 class="text-sm font-extrabold uppercase text-slate-800">Courier API Credentials (.env)</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Steadfast API Key</label>
                        <input v-model="form.steadfast_api_key" type="text" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Steadfast Secret Key</label>
                        <input v-model="form.steadfast_secret_key" type="password" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pathao Client ID</label>
                        <input v-model="form.pathao_client_id" type="text" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pathao Client Secret</label>
                        <input v-model="form.pathao_client_secret" type="password" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pathao Store ID</label>
                        <input v-model="form.pathao_store_id" type="text" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pathao Username</label>
                        <input v-model="form.pathao_username" type="text" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pathao Password</label>
                        <input v-model="form.pathao_password" type="password" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">RedX Access Token</label>
                        <input v-model="form.redx_access_token" type="password" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-2">
                <button type="submit" :disabled="form.processing" class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold">
                    {{ form.processing ? 'Saving...' : 'Save E-Commerce Settings' }}
                </button>
            </div>
        </form>
    </AppLayout>
</template>
