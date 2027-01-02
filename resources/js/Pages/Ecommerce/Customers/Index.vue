<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CurrencyDisplay from '@/Components/CurrencyDisplay.vue';
import ActionDropdown from '@/Components/ActionDropdown.vue';
import PerPageSelect from '@/Components/PerPageSelect.vue';
import { formatDate } from '@/Utils/date';

const props = defineProps({
    customers: Object,
    metrics: Object,
    filters: Object,
});

const search = ref(props.filters?.search || '');
const sort = ref(props.filters?.sort || 'orders');
const perPage = ref(String(props.filters?.per_page || '15'));

function applyFilters() {
    const params = {};
    if (search.value) params.search = search.value;
    if (sort.value && sort.value !== 'orders') params.sort = sort.value;
    if (perPage.value && perPage.value !== '15') params.per_page = perPage.value;
    router.get(route('ecommerce.customers.index'), params, { preserveState: true, replace: true });
}

function resetFilters() {
    search.value = '';
    sort.value = 'orders';
    perPage.value = '15';
    router.get(route('ecommerce.customers.index'), {}, { preserveState: false, replace: true });
}

const exportUrl = computed(() => {
    const params = new URLSearchParams();
    if (search.value) params.set('search', search.value);
    if (sort.value && sort.value !== 'orders') params.set('sort', sort.value);
    const qs = params.toString();
    return route('ecommerce.customers.export') + (qs ? `?${qs}` : '');
});

const exportPdfUrl = computed(() => {
    const params = new URLSearchParams();
    if (search.value) params.set('search', search.value);
    if (sort.value && sort.value !== 'orders') params.set('sort', sort.value);
    const qs = params.toString();
    return route('ecommerce.customers.export-pdf') + (qs ? `?${qs}` : '');
});
</script>

<template>
    <AppLayout>
        <Head title="Online Customers" />

        <template #header>
            <div class="flex items-center justify-between gap-2 w-full">
                <h1 class="text-base sm:text-xl font-extrabold text-slate-900 tracking-tight truncate">
                    Online Customers
                </h1>
            </div>
        </template>

        <div class="space-y-4 sm:space-y-6">
            <!-- KPI Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
                <div class="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                    <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-400">Online Customers</span>
                    <div class="text-base sm:text-2xl font-black text-slate-900 mt-1 sm:mt-2">
                        {{ metrics?.total_customers || 0 }}
                    </div>
                </div>

                <div class="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                    <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-400">Repeat Customers</span>
                    <div class="text-base sm:text-2xl font-black text-indigo-600 mt-1 sm:mt-2">
                        {{ metrics?.repeat_customers || 0 }}
                    </div>
                </div>

                <div class="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                    <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-400">Total Orders</span>
                    <div class="text-base sm:text-2xl font-black text-blue-600 mt-1 sm:mt-2">
                        {{ metrics?.total_orders || 0 }}
                    </div>
                </div>

                <div class="bg-white p-3.5 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                    <span class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-400">Online Revenue</span>
                    <div class="text-base sm:text-2xl font-black text-emerald-600 mt-1 sm:mt-2">
                        <CurrencyDisplay :amount="metrics?.total_revenue || 0" />
                    </div>
                </div>
            </div>

            <!-- Filter & Export Toolbar -->
            <div class="bg-white p-3 sm:p-4 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-2 flex-1">
                    <div class="relative flex-1 min-w-[180px] max-w-sm">
                        <input
                            v-model="search"
                            @keyup.enter="applyFilters"
                            type="text"
                            placeholder="Search name, phone, email..."
                            class="w-full pl-9 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-100"
                        />
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>

                    <select
                        v-model="sort"
                        @change="applyFilters"
                        class="py-2 pl-2.5 pr-8 text-xs rounded-xl border border-slate-200 focus:border-indigo-500"
                    >
                        <option value="orders">Most Orders</option>
                        <option value="spent">Highest Spent</option>
                        <option value="recent">Most Recent Order</option>
                    </select>

                    <button
                        v-if="search || sort !== 'orders'"
                        type="button"
                        @click="resetFilters"
                        class="px-2.5 py-2 text-xs font-semibold text-indigo-600 hover:text-indigo-800"
                    >
                        Reset
                    </button>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <a
                        :href="exportPdfUrl"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs transition shrink-0"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                        </svg>
                        <span>Export PDF</span>
                    </a>
                    <a
                        :href="exportUrl"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition shrink-0"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Export Excel</span>
                    </a>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left text-xs min-w-[760px]">
                        <thead>
                            <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-500 uppercase text-[10px] font-bold">
                                <th class="py-3 px-4 whitespace-nowrap">Customer</th>
                                <th class="py-3 px-4 whitespace-nowrap">Contact</th>
                                <th class="py-3 px-4 whitespace-nowrap">Address</th>
                                <th class="py-3 px-4 text-center whitespace-nowrap">Orders</th>
                                <th class="py-3 px-4 text-center whitespace-nowrap">Delivered / Cancelled</th>
                                <th class="py-3 px-4 text-right whitespace-nowrap">Total Spent</th>
                                <th class="py-3 px-4 whitespace-nowrap">Last Order</th>
                                <th class="py-3 px-4 text-right whitespace-nowrap">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="c in customers.data" :key="c.id" class="hover:bg-slate-50/70 transition">
                                <td class="py-3.5 px-4 font-bold text-slate-900 whitespace-nowrap">
                                    {{ c.name }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-mono text-slate-800">{{ c.phone || '-' }}</div>
                                    <div v-if="c.email" class="text-[11px] text-slate-400">{{ c.email }}</div>
                                </td>
                                <td class="py-3.5 px-4 text-slate-600 max-w-[220px] truncate" :title="c.address || '-'">
                                    {{ c.address || '-' }}
                                </td>
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/70">
                                        {{ c.orders_count }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <span class="text-emerald-600 font-bold">{{ c.completed_orders_count || 0 }}</span>
                                    <span class="text-slate-300 mx-1">/</span>
                                    <span class="text-rose-500 font-bold">{{ c.cancelled_orders_count || 0 }}</span>
                                </td>
                                <td class="py-3.5 px-4 text-right font-mono font-bold text-slate-900 whitespace-nowrap">
                                    <CurrencyDisplay :amount="c.total_spent || 0" />
                                </td>
                                <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                                    {{ c.last_order_date ? formatDate(c.last_order_date) : '-' }}
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <ActionDropdown>
                                        <div class="p-1 space-y-0.5 text-left">
                                            <Link
                                                :href="route('ecommerce.orders.index', { search: c.phone || c.name })"
                                                class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-indigo-600 rounded-lg transition"
                                            >
                                                <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                                                </svg>
                                                <span>View Orders</span>
                                            </Link>
                                        </div>
                                    </ActionDropdown>
                                </td>
                            </tr>
                            <tr v-if="!customers.data.length">
                                <td colspan="8" class="py-12 text-center text-slate-400">
                                    No online customers found.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="customers.total > 0" class="px-4 py-3 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
                    <div class="flex items-center gap-3 text-slate-500">
                        <PerPageSelect v-model="perPage" @change="applyFilters" />
                        <span>Showing {{ customers.from || 0 }} to {{ customers.to || 0 }} of {{ customers.total }} customers</span>
                    </div>
                    <div v-if="customers.links && customers.links.length > 3" class="flex items-center gap-1">
                        <Link
                            v-for="(link, i) in customers.links"
                            :key="i"
                            :href="link.url || '#'"
                            v-html="link.label"
                            class="px-2.5 py-1 rounded-lg font-semibold transition"
                            :class="link.active ? 'bg-indigo-600 text-white' : (link.url ? 'text-slate-600 hover:bg-slate-200' : 'text-slate-300 cursor-not-allowed')"
                        />
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
