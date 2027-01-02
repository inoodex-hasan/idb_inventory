<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { LayoutList, Clock, CheckCircle2, Truck, PackageCheck, XCircle } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import ActionDropdown from '@/Components/ActionDropdown.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import CurrencyDisplay from '@/Components/CurrencyDisplay.vue';
import PerPageSelect from '@/Components/PerPageSelect.vue';

const props = defineProps({
    orders: Object,
    counts: Object,
    filters: Object,
});

const search = ref(props.filters?.search || '');
const activeStatus = ref(props.filters?.status || '');
const perPage = ref(String(props.filters?.per_page || '15'));

const statusTabs = [
    { key: '', label: 'All', icon: LayoutList },
    { key: 'draft', label: 'Pending', icon: Clock },
    { key: 'confirmed', label: 'Confirmed', icon: CheckCircle2 },
    { key: 'dispatched', label: 'Dispatched', icon: Truck },
    { key: 'completed', label: 'Completed', icon: PackageCheck },
    { key: 'cancelled', label: 'Cancelled', icon: XCircle },
];

const applyFilters = (status = activeStatus.value) => {
    activeStatus.value = status;
    router.get(route('ecommerce.orders.index'), {
        status: status || undefined,
        search: search.value || undefined,
        per_page: perPage.value !== '15' ? perPage.value : undefined,
    }, { preserveState: true, replace: true });
};

const confirmOrder = (id) => router.post(route('ecommerce.orders.confirm', id), {}, { preserveScroll: true });
const dispatchOrder = (id) => router.post(route('ecommerce.orders.dispatch', id), {}, { preserveScroll: true });
const cancelOrder = (id) => {
    if (confirm('Cancel this online order and release reserved stock?')) {
        router.post(route('ecommerce.orders.cancel', id), {}, { preserveScroll: true });
    }
};

const selectedIds = ref([]);
const bulkCourierProvider = ref('steadfast');
const allSelected = computed(() => props.orders?.data?.length > 0 && props.orders.data.every((o) => selectedIds.value.includes(o.id)));
const toggleSelectAll = () => {
    if (allSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = (props.orders?.data || []).map((o) => o.id);
    }
};
const bulkConfirm = () => {
    if (!selectedIds.value.length) return;
    router.post(route('ecommerce.orders.bulk-confirm'), { ids: selectedIds.value }, {
        preserveScroll: true,
        onSuccess: () => { selectedIds.value = []; },
    });
};
const bulkSendCourier = () => {
    if (!selectedIds.value.length) return;
    router.post(route('ecommerce.orders.bulk-courier'), { ids: selectedIds.value, provider: bulkCourierProvider.value }, {
        preserveScroll: true,
        onSuccess: () => { selectedIds.value = []; },
    });
};
const printBulkLabels = () => {
    if (!selectedIds.value.length) return;
    window.open(route('ecommerce.orders.bulk-labels', { ids: selectedIds.value.join(',') }), '_blank');
};

const selectedCourier = ref({});
const sendToCourier = (id) => {
    const provider = selectedCourier.value[id] || 'steadfast';
    router.post(route('ecommerce.orders.courier.dispatch', id), { provider }, { preserveScroll: true });
};
const trackCourier = async (order) => {
    const res = await fetch(route('ecommerce.orders.courier.track', order.id));
    if (res.ok) {
        router.reload({ only: ['orders'], preserveScroll: true });
    }
};

const fraudResults = ref({});
const fraudLoading = ref({});
const checkFraud = async (order) => {
    fraudLoading.value[order.id] = true;
    try {
        const res = await fetch(route('ecommerce.orders.fraud-check', order.id));
        if (res.ok) {
            fraudResults.value[order.id] = await res.json();
        }
    } finally {
        fraudLoading.value[order.id] = false;
    }
};
</script>

<template>
    <AppLayout>
        <Head title="Online Orders" />
        <template #header>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Online Orders</h1>
        </template>

        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="tab in statusTabs"
                        :key="tab.key"
                        @click="applyFilters(tab.key)"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition inline-flex items-center gap-1.5"
                        :class="activeStatus === tab.key ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
                    >
                        <component :is="tab.icon" class="w-3.5 h-3.5" />
                        <span>{{ tab.label }} ({{ counts?.[tab.key || 'all'] ?? 0 }})</span>
                    </button>
                </div>
                <form @submit.prevent="applyFilters(activeStatus)" class="flex gap-2">
                    <input v-model="search" type="text" placeholder="Search order # / tracking / customer..." class="rounded-xl border-slate-300 text-xs sm:text-sm" />
                    <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">Search</button>
                </form>
            </div>

            <div v-if="selectedIds.length > 0" class="flex flex-wrap items-center justify-between gap-3 bg-indigo-50 border border-indigo-200 rounded-2xl px-4 py-3">
                <div class="text-xs font-bold text-indigo-900">{{ selectedIds.length }} order(s) selected</div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="bulkConfirm" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-bold hover:bg-indigo-700">Confirm Selected</button>
                    <div class="flex items-center gap-1">
                        <select v-model="bulkCourierProvider" class="rounded-lg border-indigo-200 text-xs py-1">
                            <option value="steadfast">Steadfast</option>
                            <option value="pathao">Pathao</option>
                            <option value="redx">RedX</option>
                        </select>
                        <button type="button" @click="bulkSendCourier" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white text-xs font-bold hover:bg-slate-900">Send to Courier</button>
                    </div>
                    <button type="button" @click="printBulkLabels" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 text-xs font-bold hover:bg-slate-50">Print Labels</button>
                    <button type="button" @click="selectedIds = []" class="px-2 py-1.5 text-xs font-semibold text-slate-500 hover:text-slate-800">Clear</button>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-x-auto">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3 w-8"><input type="checkbox" :checked="allSelected" @change="toggleSelectAll" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" /></th>
                            <th class="px-4 py-3">Order #</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">Payment</th>
                            <th class="px-4 py-3">Total</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Courier</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="order in orders.data" :key="order.id" class="hover:bg-slate-50/50">
                            <td class="px-4 py-3"><input type="checkbox" :value="order.id" v-model="selectedIds" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" /></td>
                            <td class="px-4 py-3 font-bold text-slate-900">
                                {{ order.order_number }}
                                <div v-if="order.order_tracking_code" class="text-[11px] font-mono text-slate-400">{{ order.order_tracking_code }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800">{{ order.customer?.name || 'Guest' }}</div>
                                <div class="text-xs text-slate-400 flex items-center gap-1.5">
                                    <span>{{ order.customer?.phone }}</span>
                                    <span
                                        v-if="order.customer_ratio"
                                        class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                                        :class="order.customer_ratio.rate >= 80 ? 'bg-emerald-100 text-emerald-700' : (order.customer_ratio.rate >= 50 ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700')"
                                        :title="`Delivered: ${order.customer_ratio.delivered} / Total: ${order.customer_ratio.total}`"
                                    >
                                        {{ order.customer_ratio.rate }}% ({{ order.customer_ratio.delivered }}/{{ order.customer_ratio.total }})
                                    </span>
                                    <button
                                        v-if="order.customer?.phone"
                                        type="button"
                                        class="px-1.5 py-0.5 rounded border border-slate-200 text-[10px] font-bold text-slate-600 hover:bg-slate-100"
                                        :disabled="fraudLoading[order.id]"
                                        @click="checkFraud(order)"
                                    >
                                        {{ fraudLoading[order.id] ? '...' : 'Fraud Check' }}
                                    </button>
                                </div>
                                <div v-if="fraudResults[order.id]" class="mt-1 text-[10px] font-semibold">
                                    <span
                                        v-if="fraudResults[order.id].configured && fraudResults[order.id].success_ratio !== null && fraudResults[order.id].success_ratio !== undefined"
                                        class="px-1.5 py-0.5 rounded"
                                        :class="fraudResults[order.id].risk_level === 'low' ? 'bg-emerald-100 text-emerald-700' : (fraudResults[order.id].risk_level === 'medium' ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700')"
                                    >
                                        Courier: {{ fraudResults[order.id].success_ratio }}% ({{ fraudResults[order.id].success_parcel }}/{{ fraudResults[order.id].total_parcel }})
                                    </span>
                                    <span v-else class="text-slate-500">{{ fraudResults[order.id].message || 'No parcel history found.' }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 uppercase text-xs font-semibold text-slate-600">{{ order.payment_gateway || 'COD' }}</td>
                            <td class="px-4 py-3 font-bold"><CurrencyDisplay :amount="order.total_amount" /></td>
                            <td class="px-4 py-3"><StatusBadge :status="order.status" /></td>
                            <td class="px-4 py-3">
                                <div v-if="order.courier_provider" class="space-y-0.5">
                                    <div class="text-xs font-bold uppercase text-slate-700">{{ order.courier_provider }}</div>
                                    <div class="text-[11px] font-mono text-slate-500">{{ order.courier_tracking_code }}</div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-[11px] font-semibold text-indigo-600">{{ order.courier_status || 'pending' }}</span>
                                        <button @click="trackCourier(order)" class="text-[11px] font-bold text-slate-500 hover:text-indigo-600 underline">Refresh</button>
                                    </div>
                                </div>
                                <div v-else class="flex items-center gap-1.5">
                                    <select v-model="selectedCourier[order.id]" class="rounded-lg border-slate-300 text-xs py-1">
                                        <option value="steadfast">Steadfast</option>
                                        <option value="pathao">Pathao</option>
                                        <option value="redx">RedX</option>
                                    </select>
                                    <button @click="sendToCourier(order.id)" class="px-2 py-1 rounded-lg bg-slate-800 text-white text-[11px] font-bold hover:bg-slate-900">Send</button>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <ActionDropdown>
                                    <div class="p-1 space-y-0.5 text-left">
                                        <a v-if="order.customer?.phone" :href="`tel:${order.customer.phone}`" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg">
                                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                                            <span>Call Customer</span>
                                        </a>
                                        <a v-if="order.customer?.phone" :href="`https://wa.me/${order.customer.phone.replace(/[^0-9]/g, '')}?text=${encodeURIComponent('Order ' + order.order_number)}`" target="_blank" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 rounded-lg">
                                            <svg class="w-4 h-4 text-emerald-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>
                                            <span>WhatsApp</span>
                                        </a>
                                        <button type="button" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg" @click="() => { const n = prompt('Order Note:', order.notes || ''); if (n !== null) router.post(route('ecommerce.orders.note', order.id), { notes: n }, { preserveScroll: true }); }">
                                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                            <span>Edit Note</span>
                                        </button>
                                        <button v-if="order.status === 'draft'" type="button" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-indigo-50 rounded-lg" @click="confirmOrder(order.id)">
                                            <svg class="w-4 h-4 text-indigo-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                            <span>Confirm Order</span>
                                        </button>
                                        <button v-if="order.status === 'confirmed'" type="button" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 rounded-lg" @click="dispatchOrder(order.id)">
                                            <svg class="w-4 h-4 text-emerald-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0" /></svg>
                                            <span>Dispatch Order</span>
                                        </button>
                                        <button v-if="['draft', 'confirmed'].includes(order.status)" type="button" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg" @click="cancelOrder(order.id)">
                                            <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                                            <span>Cancel Order</span>
                                        </button>
                                    </div>
                                </ActionDropdown>
                            </td>
                        </tr>
                        <tr v-if="!orders.data?.length">
                            <td colspan="8" class="px-4 py-10 text-center text-slate-400 text-sm">No online orders yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="orders.total > 0" class="px-4 py-3 bg-white border border-slate-200/80 rounded-2xl flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
                <div class="flex items-center gap-3">
                    <PerPageSelect v-model="perPage" @change="applyFilters(activeStatus)" />
                    <span>Showing {{ orders.from || 0 }} to {{ orders.to || 0 }} of {{ orders.total }} orders</span>
                </div>
                <div v-if="orders.links && orders.links.length > 3" class="flex items-center gap-1">
                    <button
                        v-for="(link, i) in orders.links"
                        :key="i"
                        type="button"
                        @click="link.url && router.visit(link.url)"
                        :disabled="!link.url"
                        v-html="link.label"
                        class="px-2.5 py-1 rounded-lg font-semibold transition"
                        :class="link.active ? 'bg-indigo-600 text-white' : (link.url ? 'text-slate-600 hover:bg-slate-200' : 'text-slate-300 cursor-not-allowed')"
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
