<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ActionDropdown from '@/Components/ActionDropdown.vue';
import { Phone, MessageCircle, Trash2, ShieldBan, Settings, CreditCard, Truck, ShieldAlert, ShieldCheck, ShoppingCart } from 'lucide-vue-next';

const props = defineProps({
    warehouses: Array,
    settings: Object,
    blocked: Array,
    incompleteCheckouts: Array,
});

const activeTab = ref('general');

const tabs = [
    { id: 'general', label: 'General & Shipping', icon: Settings },
    { id: 'payments', label: 'Payments', icon: CreditCard },
    { id: 'couriers', label: 'Couriers', icon: Truck },
    { id: 'fraud', label: 'Fraud Check', icon: ShieldAlert },
    { id: 'guard', label: 'Checkout Guard', icon: ShieldCheck },
    { id: 'sms', label: 'Order SMS', icon: MessageCircle },
    { id: 'blocked', label: `Blocked Customers (${props.blocked?.length || 0})`, icon: ShieldBan },
    { id: 'incomplete', label: `Incomplete Checkouts (${props.incompleteCheckouts?.length || 0})`, icon: ShoppingCart },
];

const form = useForm({
    ecommerce_warehouse_id: props.settings?.ecommerce_warehouse_id || '',
    ecommerce_cod_enabled: Boolean(props.settings?.ecommerce_cod_enabled),
    ecommerce_shipping_inside: props.settings?.ecommerce_shipping_inside ?? 60,
    ecommerce_shipping_sub_dhaka: props.settings?.ecommerce_shipping_sub_dhaka ?? 90,
    ecommerce_shipping_outside: props.settings?.ecommerce_shipping_outside ?? 120,
    ecommerce_free_shipping_threshold: props.settings?.ecommerce_free_shipping_threshold ?? 0,
    ecommerce_store_announcement: props.settings?.ecommerce_store_announcement || '',
    checkout_guard_enabled: Boolean(props.settings?.checkout_guard_enabled ?? true),
    checkout_guard_duplicate_minutes: props.settings?.checkout_guard_duplicate_minutes ?? 10,
    ecommerce_order_sms_enabled: Boolean(props.settings?.ecommerce_order_sms_enabled ?? false),
    ecommerce_dispatch_sms_enabled: Boolean(props.settings?.ecommerce_dispatch_sms_enabled ?? false),
    ecommerce_tracking_base_url: props.settings?.ecommerce_tracking_base_url || '',
    ecommerce_order_sms_template: props.settings?.ecommerce_order_sms_template || 'Thanks {name}! Order #{order_number} confirmed. Total: {total}. Track: {tracking_code} {tracking_url}',
    ecommerce_dispatch_sms_template: props.settings?.ecommerce_dispatch_sms_template || 'Hi {name}, your order #{order_number} has been shipped via {courier}. Tracking: {courier_tracking} {tracking_url}',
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
    fraud_check_api_url: props.settings?.fraud_check_api_url || 'https://bdcourier.com/api/courier-check',
    fraud_check_api_key: props.settings?.fraud_check_api_key || '',
    courier_webhook_secret: props.settings?.courier_webhook_secret || '',
});

const blockForm = useForm({
    phone: '',
    ip_address: '',
    reason: '',
});

const submit = () => {
    form.post(route('ecommerce.settings.update'), { preserveScroll: true });
};

const submitBlock = () => {
    blockForm.post(route('ecommerce.blocked-customers.store'), {
        preserveScroll: true,
        onSuccess: () => blockForm.reset(),
    });
};

const toggleBlock = (item) => {
    router.post(route('ecommerce.blocked-customers.toggle', item.id), {}, { preserveScroll: true });
};

const removeBlock = (item) => {
    if (confirm('Remove from blocklist?')) {
        router.delete(route('ecommerce.blocked-customers.destroy', item.id), { preserveScroll: true });
    }
};

const updateIncompleteStatus = (item, newStatus) => {
    router.post(route('ecommerce.incomplete-checkouts.status', item.id), {
        status: newStatus,
        notes: item.notes,
    }, { preserveScroll: true });
};

const removeIncomplete = (item) => {
    if (confirm('Delete this incomplete checkout?')) {
        router.delete(route('ecommerce.incomplete-checkouts.destroy', item.id), { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout>
        <Head title="E-Commerce Settings" />
        <template #header>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">E-Commerce &amp; Shipping Settings</h1>
        </template>

        <div class="space-y-4">
            <!-- Tabs -->
            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2">
                <button
                    v-for="tab in tabs"
                    :key="tab.id"
                    type="button"
                    class="px-3.5 py-2 text-xs font-bold rounded-xl transition inline-flex items-center gap-1.5"
                    :class="activeTab === tab.id ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'"
                    @click="activeTab = tab.id"
                >
                    <component :is="tab.icon" class="w-3.5 h-3.5" />
                    <span>{{ tab.label }}</span>
                </button>
            </div>

            <!-- Settings Form Tabs -->
            <form
                v-if="['general', 'payments', 'couriers', 'fraud', 'guard', 'sms'].includes(activeTab)"
                @submit.prevent="submit"
                class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-6 space-y-5"
            >
                <!-- General & Shipping -->
                <div v-show="activeTab === 'general'" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Fulfillment Warehouse *</label>
                            <select v-model="form.ecommerce_warehouse_id" required class="w-full rounded-xl border-slate-300 text-sm">
                                <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }} ({{ w.code }})</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Storefront Announcement</label>
                            <input v-model="form.ecommerce_store_announcement" type="text" maxlength="255" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Shipping (Inside City)</label>
                            <input v-model="form.ecommerce_shipping_inside" type="number" min="0" step="0.01" required class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Shipping (Sub-Dhaka)</label>
                            <input v-model="form.ecommerce_shipping_sub_dhaka" type="number" min="0" step="0.01" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Shipping (Outside City)</label>
                            <input v-model="form.ecommerce_shipping_outside" type="number" min="0" step="0.01" required class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Free Shipping Threshold (0 = Disabled)</label>
                            <input v-model="form.ecommerce_free_shipping_threshold" type="number" min="0" step="0.01" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                    </div>
                    <label class="flex items-center gap-2.5 cursor-pointer pt-2">
                        <input type="checkbox" v-model="form.ecommerce_cod_enabled" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                        <span class="text-xs font-bold uppercase text-slate-700">Enable Cash on Delivery (COD)</span>
                    </label>
                </div>

                <!-- Payments (SSLCommerz) -->
                <div v-show="activeTab === 'payments'" class="space-y-3">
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
                            <input v-model="form.sslcz_frontend_url" type="text" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                        </div>
                        <label class="flex items-center gap-2.5 cursor-pointer pt-5">
                            <input type="checkbox" v-model="form.sslcz_sandbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                            <span class="text-xs font-bold uppercase text-slate-700">Sandbox Mode</span>
                        </label>
                    </div>
                </div>

                <!-- Couriers -->
                <div v-show="activeTab === 'couriers'" class="space-y-4">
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
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pathao Client ID</label>
                            <input v-model="form.pathao_client_id" type="text" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pathao Client Secret</label>
                            <input v-model="form.pathao_client_secret" type="password" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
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
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pathao Store ID</label>
                            <input v-model="form.pathao_store_id" type="text" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">RedX Access Token</label>
                            <input v-model="form.redx_access_token" type="password" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Courier Webhook Secret (for auto status updates)</label>
                            <input v-model="form.courier_webhook_secret" type="password" placeholder="Set a strong secret token" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                            <p class="text-[11px] text-slate-500 mt-1">Webhook URL: <code>/api/v1/webhooks/courier/{steadfast|pathao|redx}</code> with header <code>X-Webhook-Secret</code> or <code>?secret=...</code></p>
                        </div>
                    </div>
                </div>

                <!-- Fraud Check -->
                <div v-show="activeTab === 'fraud'" class="space-y-4">
                    <h2 class="text-sm font-extrabold uppercase text-slate-800">BD Courier Fraud Check (.env)</h2>
                    <p class="text-xs text-slate-500">Checks cross-store parcel delivery/return success rates (Steadfast, Pathao, RedX) from <strong>Online Orders</strong>.</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Fraud Check API URL (BDCourier)</label>
                            <input v-model="form.fraud_check_api_url" type="url" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Fraud Check API Key</label>
                            <input v-model="form.fraud_check_api_key" type="password" class="w-full rounded-xl border-slate-300 text-sm font-mono" />
                        </div>
                    </div>
                </div>

                <!-- Checkout Guard -->
                <div v-show="activeTab === 'guard'" class="space-y-4">
                    <h2 class="text-sm font-extrabold uppercase text-slate-800">Checkout Guard &amp; Duplicate Protection</h2>
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" v-model="form.checkout_guard_enabled" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                        <span class="text-xs font-bold uppercase text-slate-700">Enable Duplicate Order Guard</span>
                    </label>
                    <div class="max-w-xs">
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Duplicate Cooldown (Minutes)</label>
                        <input v-model="form.checkout_guard_duplicate_minutes" type="number" min="1" max="1440" class="w-full rounded-xl border-slate-300 text-sm" />
                        <p class="text-[11px] text-slate-500 mt-1">Blocks repeat orders from the same phone number within this window.</p>
                    </div>
                </div>

                <!-- Order SMS Notifications -->
                <div v-show="activeTab === 'sms'" class="space-y-4">
                    <h2 class="text-sm font-extrabold uppercase text-slate-800">Order &amp; Tracking SMS Notifications</h2>
                    <p class="text-xs text-slate-500">Uses your BulkSMSBD credentials configured in <strong>Company Settings → SMS Gateway</strong>.</p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50/70 cursor-pointer">
                            <input type="checkbox" v-model="form.ecommerce_order_sms_enabled" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                            <span class="text-xs font-bold text-slate-700">Send SMS after online order (COD / Paid)</span>
                        </label>
                        <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50/70 cursor-pointer">
                            <input type="checkbox" v-model="form.ecommerce_dispatch_sms_enabled" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                            <span class="text-xs font-bold text-slate-700">Send SMS when dispatched to courier</span>
                        </label>
                    </div>

                    <div class="max-w-xl">
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Storefront Tracking Base URL (Optional)</label>
                        <input v-model="form.ecommerce_tracking_base_url" type="url" placeholder="https://gozenith.com.bd/track-order" class="w-full rounded-xl border-slate-300 text-sm" />
                        <p class="text-[11px] text-slate-500 mt-1">Appends <code>?code=TRK-...</code> automatically to <code>{tracking_url}</code>.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Order Confirmation SMS Template</label>
                        <textarea v-model="form.ecommerce_order_sms_template" rows="2" maxlength="500" class="w-full rounded-xl border-slate-300 text-sm"></textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Courier Dispatch SMS Template</label>
                        <textarea v-model="form.ecommerce_dispatch_sms_template" rows="2" maxlength="500" class="w-full rounded-xl border-slate-300 text-sm"></textarea>
                    </div>

                    <p class="text-[11px] text-slate-500">
                        Available placeholders: <code>{name}</code>, <code>{order_number}</code>, <code>{tracking_code}</code>, <code>{tracking_url}</code>, <code>{total}</code>, <code>{store_name}</code>, <code>{courier}</code>, <code>{courier_tracking}</code>.
                    </p>
                </div>

                <div class="pt-2">
                    <button type="submit" :disabled="form.processing" class="px-5 py-2.5 bg-indigo-600 text-white text-xs font-bold uppercase rounded-xl hover:bg-indigo-700">
                        Save Settings
                    </button>
                </div>
            </form>

            <!-- Blocked Customers Tab -->
            <div v-if="activeTab === 'blocked'" class="space-y-4">
                <form class="bg-white border border-slate-200 rounded-2xl p-4 grid grid-cols-1 md:grid-cols-4 gap-3 items-end" @submit.prevent="submitBlock">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Phone Number</label>
                        <input v-model="blockForm.phone" type="text" class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">IP Address</label>
                        <input v-model="blockForm.ip_address" type="text" class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Reason</label>
                        <input v-model="blockForm.reason" type="text" class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl" />
                    </div>
                    <button type="submit" :disabled="blockForm.processing" class="text-xs px-4 py-2.5 bg-rose-600 text-white font-bold uppercase rounded-xl hover:bg-rose-700 flex items-center justify-center gap-1.5">
                        <ShieldBan class="w-4 h-4" /> Block
                    </button>
                </form>

                <div class="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
                            <tr>
                                <th class="px-4 py-3 font-medium">Phone</th>
                                <th class="px-4 py-3 font-medium">IP Address</th>
                                <th class="px-4 py-3 font-medium">Reason</th>
                                <th class="px-4 py-3 font-medium">Status</th>
                                <th class="px-4 py-3 font-medium text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in blocked" :key="item.id" class="hover:bg-slate-50/60">
                                <td class="px-4 py-3 font-mono text-slate-800">{{ item.phone || '-' }}</td>
                                <td class="px-4 py-3 font-mono text-slate-600">{{ item.ip_address || '-' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ item.reason || '-' }}</td>
                                <td class="px-4 py-3">
                                    <button type="button" class="px-2 py-0.5 rounded-full text-[11px] font-medium" :class="item.is_active ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600'" @click="toggleBlock(item)">
                                        {{ item.is_active ? 'Active' : 'Inactive' }}
                                    </button>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <ActionDropdown>
                                        <div class="p-1 space-y-0.5 text-left">
                                            <button type="button" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg" @click="toggleBlock(item)">
                                                <span>{{ item.is_active ? 'Deactivate' : 'Activate' }}</span>
                                            </button>
                                            <button type="button" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg" @click="removeBlock(item)">
                                                <Trash2 class="w-3.5 h-3.5" />
                                                <span>Remove</span>
                                            </button>
                                        </div>
                                    </ActionDropdown>
                                </td>
                            </tr>
                            <tr v-if="!blocked?.length">
                                <td colspan="5" class="px-4 py-8 text-center text-slate-400">No blocked customers.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Incomplete Checkouts Tab -->
            <div v-if="activeTab === 'incomplete'" class="bg-white border border-slate-200 rounded-2xl overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 font-medium">Customer</th>
                            <th class="px-4 py-3 font-medium">Phone</th>
                            <th class="px-4 py-3 font-medium">Cart Total</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in incompleteCheckouts" :key="item.id" class="hover:bg-slate-50/60">
                            <td class="px-4 py-3 font-medium text-slate-800">{{ item.customer_name || 'Guest' }}</td>
                            <td class="px-4 py-3 font-mono text-slate-700">{{ item.customer_phone }}</td>
                            <td class="px-4 py-3 font-mono">{{ item.cart_total }}</td>
                            <td class="px-4 py-3">
                                <select :value="item.status" class="text-xs px-2 py-1 border border-slate-200 rounded-lg bg-white" @change="updateIncompleteStatus(item, $event.target.value)">
                                    <option value="pending">Pending</option>
                                    <option value="contacted">Contacted</option>
                                    <option value="converted">Converted</option>
                                    <option value="discarded">Discarded</option>
                                </select>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <ActionDropdown>
                                    <div class="p-1 space-y-0.5 text-left">
                                        <a v-if="item.customer_phone" :href="`tel:${item.customer_phone}`" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg">
                                            <Phone class="w-3.5 h-3.5 text-slate-400" />
                                            <span>Call</span>
                                        </a>
                                        <a v-if="item.customer_phone" :href="`https://wa.me/${item.customer_phone.replace(/[^0-9]/g, '')}`" target="_blank" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 rounded-lg">
                                            <MessageCircle class="w-3.5 h-3.5 text-emerald-500" />
                                            <span>WhatsApp</span>
                                        </a>
                                        <button type="button" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg" @click="removeIncomplete(item)">
                                            <Trash2 class="w-3.5 h-3.5 text-rose-400" />
                                            <span>Delete</span>
                                        </button>
                                    </div>
                                </ActionDropdown>
                            </td>
                        </tr>
                        <tr v-if="!incompleteCheckouts?.length">
                            <td colspan="5" class="px-4 py-8 text-center text-slate-400">No incomplete checkouts found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
