<script setup>
import { ref, computed } from 'vue';
import { router, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    CheckCircle2,
    XCircle,
    Clock,
    ShoppingCart,
    Receipt,
    ChevronDown,
    ChevronRight,
    Search,
    RotateCcw,
    Calendar,
    Filter,
} from 'lucide-vue-next';

const props = defineProps({
    purchases: {
        type: [Array, Object],
        default: null,
    },
    expenses: {
        type: [Array, Object],
        default: null,
    },
    suppliers: {
        type: Array,
        default: () => [],
    },
    expenseCategories: {
        type: Array,
        default: () => [],
    },
    metrics: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
    canApprovePurchases: {
        type: Boolean,
        default: false,
    },
    canApproveExpenses: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const currencySymbol = computed(() => page.props.auth?.team?.currency_symbol || '৳');

const category = ref(props.filters.category || 'all');
const status = ref(props.filters.status || 'pending');
const datePreset = ref(props.filters.date_preset || 'all_time');
const dateFrom = ref(props.filters.date_from || '');
const dateTo = ref(props.filters.date_to || '');
const supplierId = ref(props.filters.supplier_id || '');
const expenseCategoryId = ref(props.filters.expense_category_id || '');
const search = ref(props.filters.search || '');

const purchasesOpen = ref(true);
const expensesOpen = ref(true);

const selectedPurchaseIds = ref([]);
const selectedExpenseIds = ref([]);

const processing = ref(false);
const showRejectModal = ref(false);
const rejectReason = ref('');
const rejectTargetItems = ref([]);

const purchaseRows = computed(() => {
    if (!props.purchases) return [];
    return Array.isArray(props.purchases) ? props.purchases : (props.purchases.data || []);
});

const expenseRows = computed(() => {
    if (!props.expenses) return [];
    return Array.isArray(props.expenses) ? props.expenses : (props.expenses.data || []);
});

const purchasePagination = computed(() => {
    if (!props.purchases || Array.isArray(props.purchases)) return null;
    return props.purchases;
});

const expensePagination = computed(() => {
    if (!props.expenses || Array.isArray(props.expenses)) return null;
    return props.expenses;
});

const selectablePurchaseIds = computed(() =>
    purchaseRows.value.filter((p) => p.approval_status !== 'approved').map((p) => p.id)
);

const selectableExpenseIds = computed(() =>
    expenseRows.value.filter((e) => e.approval_status !== 'approved').map((e) => e.id)
);

const allPurchasesSelected = computed(() =>
    selectablePurchaseIds.value.length > 0 &&
    selectablePurchaseIds.value.every((id) => selectedPurchaseIds.value.includes(id))
);

const allExpensesSelected = computed(() =>
    selectableExpenseIds.value.length > 0 &&
    selectableExpenseIds.value.every((id) => selectedExpenseIds.value.includes(id))
);

const totalSelectedCount = computed(() =>
    selectedPurchaseIds.value.length + selectedExpenseIds.value.length
);

const selectedBreakdownLabel = computed(() => {
    const parts = [];
    if (selectedPurchaseIds.value.length > 0) {
        const n = selectedPurchaseIds.value.length;
        parts.push(`${n} Purchase${n > 1 ? 's' : ''}`);
    }
    if (selectedExpenseIds.value.length > 0) {
        const n = selectedExpenseIds.value.length;
        parts.push(`${n} Expense${n > 1 ? 's' : ''}`);
    }
    return parts.join(', ');
});

const hasActiveFilters = computed(() =>
    Boolean(
        search.value ||
        supplierId.value ||
        expenseCategoryId.value ||
        datePreset.value !== 'all_time' ||
        status.value !== 'pending'
    )
);

function formatMoney(value) {
    const num = Number(value || 0);
    return `${currencySymbol.value}${num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

function applyFilters(overrides = {}) {
    const nextCategory = overrides.category ?? category.value;
    const nextStatus = overrides.status ?? status.value;
    const nextPreset = overrides.date_preset ?? datePreset.value;

    const params = {
        category: nextCategory,
        status: nextStatus,
        date_preset: nextPreset,
    };

    if (nextPreset === 'custom') {
        if (dateFrom.value) params.date_from = dateFrom.value;
        if (dateTo.value) params.date_to = dateTo.value;
    }
    if (search.value.trim()) params.search = search.value.trim();
    if (supplierId.value && (nextCategory === 'all' || nextCategory === 'purchases')) {
        params.supplier_id = supplierId.value;
    }
    if (expenseCategoryId.value && (nextCategory === 'all' || nextCategory === 'expenses')) {
        params.expense_category_id = expenseCategoryId.value;
    }

    clearSelection();

    router.get(route('approvals.index'), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function switchCategory(cat) {
    category.value = cat;
    applyFilters({ category: cat });
}

function onDatePresetChange() {
    if (datePreset.value !== 'custom') {
        dateFrom.value = '';
        dateTo.value = '';
        applyFilters();
    }
}

function resetFilters() {
    category.value = props.canApprovePurchases && props.canApproveExpenses
        ? 'all'
        : (props.canApprovePurchases ? 'purchases' : 'expenses');
    status.value = 'pending';
    datePreset.value = 'all_time';
    dateFrom.value = '';
    dateTo.value = '';
    supplierId.value = '';
    expenseCategoryId.value = '';
    search.value = '';
    applyFilters();
}

function toggleAllPurchases() {
    if (allPurchasesSelected.value) {
        selectedPurchaseIds.value = [];
    } else {
        selectedPurchaseIds.value = [...selectablePurchaseIds.value];
    }
}

function toggleAllExpenses() {
    if (allExpensesSelected.value) {
        selectedExpenseIds.value = [];
    } else {
        selectedExpenseIds.value = [...selectableExpenseIds.value];
    }
}

function togglePurchase(id) {
    const idx = selectedPurchaseIds.value.indexOf(id);
    if (idx === -1) {
        selectedPurchaseIds.value.push(id);
    } else {
        selectedPurchaseIds.value.splice(idx, 1);
    }
}

function toggleExpense(id) {
    const idx = selectedExpenseIds.value.indexOf(id);
    if (idx === -1) {
        selectedExpenseIds.value.push(id);
    } else {
        selectedExpenseIds.value.splice(idx, 1);
    }
}

function clearSelection() {
    selectedPurchaseIds.value = [];
    selectedExpenseIds.value = [];
}

function buildSelectedPayload() {
    return [
        ...selectedPurchaseIds.value.map((id) => ({ type: 'purchase', id })),
        ...selectedExpenseIds.value.map((id) => ({ type: 'expense', id })),
    ];
}

function submitApprove(items) {
    if (!items.length || processing.value) return;
    processing.value = true;
    router.post(route('approvals.bulk-approve'), { items }, {
        preserveScroll: true,
        onSuccess: () => clearSelection(),
        onFinish: () => { processing.value = false; },
    });
}

function approveSelected() {
    const items = buildSelectedPayload();
    if (!items.length) return;
    if (!confirm(`Approve ${items.length} selected item(s)?`)) return;
    submitApprove(items);
}

function openRejectModal(items) {
    if (!items.length) return;
    rejectTargetItems.value = items;
    rejectReason.value = '';
    showRejectModal.value = true;
}

function rejectSelected() {
    openRejectModal(buildSelectedPayload());
}

function confirmReject() {
    if (!rejectReason.value.trim() || !rejectTargetItems.value.length || processing.value) return;
    processing.value = true;
    router.post(route('approvals.bulk-reject'), {
        items: rejectTargetItems.value,
        rejection_reason: rejectReason.value.trim(),
    }, {
        preserveScroll: true,
        onSuccess: () => {
            showRejectModal.value = false;
            rejectReason.value = '';
            rejectTargetItems.value = [];
            clearSelection();
        },
        onFinish: () => { processing.value = false; },
    });
}

function statusBadgeClass(val) {
    if (val === 'approved') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    if (val === 'rejected') return 'bg-rose-50 text-rose-700 border-rose-200';
    return 'bg-amber-50 text-amber-700 border-amber-200';
}

function statusLabel(val) {
    if (val === 'approved') return 'Approved';
    if (val === 'rejected') return 'Rejected';
    return 'Pending';
}
</script>

<template>
    <AppLayout
        title="Approvals"
        subtitle="Review, filter, and bulk-approve pending purchases and expenses"
    >
        <div class="space-y-5 pb-24">
            <!-- KPI Summary Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <button
                    type="button"
                    @click="switchCategory(canApprovePurchases && canApproveExpenses ? 'all' : (canApprovePurchases ? 'purchases' : 'expenses'))"
                    class="text-left bg-white rounded-2xl border p-4 shadow-sm transition-all hover:shadow-md"
                    :class="category === 'all' ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-slate-200/80'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Pending</span>
                        <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                            <Clock class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-black text-slate-900 tabular-nums">{{ metrics.total_pending_count }}</span>
                        <span class="text-xs font-semibold text-slate-600 tabular-nums">{{ formatMoney(metrics.total_pending_amount) }}</span>
                    </div>
                </button>

                <button
                    v-if="canApprovePurchases"
                    type="button"
                    @click="switchCategory('purchases')"
                    class="text-left bg-white rounded-2xl border p-4 shadow-sm transition-all hover:shadow-md"
                    :class="category === 'purchases' ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-slate-200/80'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pending Purchases</span>
                        <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                            <ShoppingCart class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-black text-slate-900 tabular-nums">{{ metrics.pending_purchases_count }}</span>
                        <span class="text-xs font-semibold text-indigo-600 tabular-nums">{{ formatMoney(metrics.pending_purchases_amount) }}</span>
                    </div>
                </button>

                <button
                    v-if="canApproveExpenses"
                    type="button"
                    @click="switchCategory('expenses')"
                    class="text-left bg-white rounded-2xl border p-4 shadow-sm transition-all hover:shadow-md"
                    :class="category === 'expenses' ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-slate-200/80'"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pending Expenses</span>
                        <div class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center">
                            <Receipt class="w-4 h-4" />
                        </div>
                    </div>
                    <div class="mt-2 flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-black text-slate-900 tabular-nums">{{ metrics.pending_expenses_count }}</span>
                        <span class="text-xs font-semibold text-rose-600 tabular-nums">{{ formatMoney(metrics.pending_expenses_amount) }}</span>
                    </div>
                </button>
            </div>

            <!-- Tabs & Filters Toolbar -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <!-- Category Tabs -->
                    <div class="inline-flex items-center gap-1 p-1 rounded-xl bg-slate-100/90 border border-slate-200/60">
                        <button
                            v-if="canApprovePurchases && canApproveExpenses"
                            type="button"
                            @click="switchCategory('all')"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all"
                            :class="category === 'all' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                        >
                            All ({{ metrics.total_pending_count }})
                        </button>
                        <button
                            v-if="canApprovePurchases"
                            type="button"
                            @click="switchCategory('purchases')"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all"
                            :class="category === 'purchases' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                        >
                            Purchases ({{ metrics.pending_purchases_count }})
                        </button>
                        <button
                            v-if="canApproveExpenses"
                            type="button"
                            @click="switchCategory('expenses')"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all"
                            :class="category === 'expenses' ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                        >
                            Expenses ({{ metrics.pending_expenses_count }})
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            @click="resetFilters"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 transition"
                        >
                            <RotateCcw class="w-3.5 h-3.5" />
                            Reset
                        </button>
                    </div>
                </div>

                <!-- Filter Controls -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-1">
                    <!-- Search -->
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Search</label>
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                v-model="search"
                                type="text"
                                @keyup.enter="applyFilters()"
                                class="w-full text-xs pl-8 pr-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                            />
                        </div>
                    </div>

                    <!-- Status -->
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Status</label>
                        <select
                            v-model="status"
                            @change="applyFilters()"
                            class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="pending">Pending Approval</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                            <option value="all">All Statuses</option>
                        </select>
                    </div>

                    <!-- Date Preset -->
                    <div>
                        <label class="flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                            <Calendar class="w-3 h-3" />
                            Date Range
                        </label>
                        <select
                            v-model="datePreset"
                            @change="onDatePresetChange"
                            class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="all_time">All Time</option>
                            <option value="today">Today</option>
                            <option value="this_week">This Week</option>
                            <option value="this_month">This Month</option>
                            <option value="last_month">Last Month</option>
                            <option value="this_year">This Year</option>
                            <option value="custom">Custom Range</option>
                        </select>
                    </div>

                    <!-- Supplier Filter -->
                    <div v-if="canApprovePurchases && (category === 'all' || category === 'purchases')">
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Supplier</label>
                        <select
                            v-model="supplierId"
                            @change="applyFilters()"
                            class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="">All Suppliers</option>
                            <option v-for="s in suppliers" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
                        </select>
                    </div>

                    <!-- Expense Category Filter -->
                    <div v-if="canApproveExpenses && (category === 'all' || category === 'expenses')">
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Expense Category</label>
                        <select
                            v-model="expenseCategoryId"
                            @change="applyFilters()"
                            class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="">All Categories</option>
                            <option v-for="c in expenseCategories" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                        </select>
                    </div>
                </div>

                <!-- Custom Date Range Inputs -->
                <div v-if="datePreset === 'custom'" class="flex flex-wrap items-end gap-3 pt-2 border-t border-slate-100">
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">From Date</label>
                        <input
                            v-model="dateFrom"
                            type="date"
                            class="text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">To Date</label>
                        <input
                            v-model="dateTo"
                            type="date"
                            class="text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>
                    <button
                        type="button"
                        @click="applyFilters()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold hover:bg-indigo-700 transition"
                    >
                        <Filter class="w-3.5 h-3.5" />
                        Apply Dates
                    </button>
                </div>
            </div>

            <!-- Purchases Section -->
            <div
                v-if="canApprovePurchases && (category === 'all' || category === 'purchases')"
                class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden"
            >
                <div
                    class="px-4 py-3 bg-slate-50/80 border-b border-slate-200/70 flex items-center justify-between gap-3 cursor-pointer"
                    @click="category === 'all' ? (purchasesOpen = !purchasesOpen) : null"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <component
                            :is="purchasesOpen || category !== 'all' ? ChevronDown : ChevronRight"
                            v-if="category === 'all'"
                            class="w-4 h-4 text-slate-400 shrink-0"
                        />
                        <div class="w-7 h-7 rounded-lg bg-indigo-100 text-indigo-700 flex items-center justify-center shrink-0">
                            <ShoppingCart class="w-3.5 h-3.5" />
                        </div>
                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-800">Purchase Orders</h3>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            {{ metrics.filtered_purchases_count }}
                        </span>
                    </div>
                    <span class="text-xs font-bold text-slate-700 tabular-nums">
                        {{ formatMoney(metrics.filtered_purchases_amount) }}
                    </span>
                </div>

                <div v-show="purchasesOpen || category !== 'all'" class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50/60 text-slate-500">
                            <tr>
                                <th class="w-10 px-4 py-2.5 text-left">
                                    <input
                                        type="checkbox"
                                        :checked="allPurchasesSelected"
                                        :disabled="selectablePurchaseIds.length === 0"
                                        @change="toggleAllPurchases"
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    />
                                </th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">PO #</th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Supplier</th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Warehouse</th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Date</th>
                                <th class="px-4 py-2.5 text-right font-bold uppercase tracking-wider text-[10px]">Amount</th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Status</th>
                                <th class="px-4 py-2.5 text-right font-bold uppercase tracking-wider text-[10px]">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="purchaseRows.length === 0">
                                <td colspan="8" class="px-4 py-8 text-center text-slate-400">
                                    No purchase orders match the selected filters.
                                </td>
                            </tr>
                            <tr
                                v-for="po in purchaseRows"
                                :key="`po-${po.id}`"
                                class="hover:bg-slate-50/70 transition"
                                :class="selectedPurchaseIds.includes(po.id) ? 'bg-indigo-50/40' : ''"
                            >
                                <td class="px-4 py-3">
                                    <input
                                        type="checkbox"
                                        :checked="selectedPurchaseIds.includes(po.id)"
                                        :disabled="po.approval_status === 'approved'"
                                        @change="togglePurchase(po.id)"
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-40"
                                    />
                                </td>
                                <td class="px-4 py-3 font-mono font-bold text-indigo-700 whitespace-nowrap">
                                    <Link :href="route('purchases.index', { search: po.order_number })" class="hover:underline">
                                        {{ po.po_number || po.order_number }}
                                    </Link>
                                </td>
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ po.supplier?.name || '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ po.warehouse?.name || '—' }}</td>
                                <td class="px-4 py-3 text-slate-600 whitespace-nowrap tabular-nums">{{ po.order_date }}</td>
                                <td class="px-4 py-3 text-right font-bold text-slate-900 whitespace-nowrap tabular-nums">
                                    {{ formatMoney(po.total_amount) }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border" :class="statusBadgeClass(po.approval_status)">
                                        {{ statusLabel(po.approval_status) }}
                                    </span>
                                    <p v-if="po.approval_status === 'rejected' && po.rejection_reason" class="text-[10px] text-rose-600 mt-0.5 max-w-[180px] truncate" :title="po.rejection_reason">
                                        {{ po.rejection_reason }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            v-if="po.approval_status !== 'approved'"
                                            type="button"
                                            :disabled="processing"
                                            @click="submitApprove([{ type: 'purchase', id: po.id }])"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-[11px] font-bold hover:bg-emerald-700 disabled:opacity-50 transition"
                                        >
                                            <CheckCircle2 class="w-3.5 h-3.5" />
                                            Approve
                                        </button>
                                        <button
                                            v-if="po.approval_status === 'pending'"
                                            type="button"
                                            :disabled="processing"
                                            @click="openRejectModal([{ type: 'purchase', id: po.id }])"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-bold hover:bg-rose-100 disabled:opacity-50 transition"
                                        >
                                            <XCircle class="w-3.5 h-3.5" />
                                            Reject
                                        </button>
                                        <span v-if="po.approval_status === 'approved' && po.approver?.name" class="text-[10px] text-slate-400">
                                            by {{ po.approver.name }}
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Pagination (single category tab only) -->
                    <div
                        v-if="purchasePagination && purchasePagination.last_page > 1"
                        class="px-4 py-3 border-t border-slate-100 flex items-center justify-between text-xs"
                    >
                        <span class="text-slate-500">
                            Showing {{ purchasePagination.from }}–{{ purchasePagination.to }} of {{ purchasePagination.total }}
                        </span>
                        <div class="flex items-center gap-1">
                            <Link
                                v-for="(link, idx) in purchasePagination.links"
                                :key="idx"
                                :href="link.url || '#'"
                                :class="[
                                    'px-2.5 py-1 rounded-lg font-semibold border transition',
                                    link.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                                    !link.url ? 'opacity-40 pointer-events-none' : '',
                                ]"
                                preserve-scroll
                                v-html="link.label"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Expenses Section -->
            <div
                v-if="canApproveExpenses && (category === 'all' || category === 'expenses')"
                class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden"
            >
                <div
                    class="px-4 py-3 bg-slate-50/80 border-b border-slate-200/70 flex items-center justify-between gap-3 cursor-pointer"
                    @click="category === 'all' ? (expensesOpen = !expensesOpen) : null"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <component
                            :is="expensesOpen || category !== 'all' ? ChevronDown : ChevronRight"
                            v-if="category === 'all'"
                            class="w-4 h-4 text-slate-400 shrink-0"
                        />
                        <div class="w-7 h-7 rounded-lg bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                            <Receipt class="w-3.5 h-3.5" />
                        </div>
                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-800">Expenses</h3>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                            {{ metrics.filtered_expenses_count }}
                        </span>
                    </div>
                    <span class="text-xs font-bold text-slate-700 tabular-nums">
                        {{ formatMoney(metrics.filtered_expenses_amount) }}
                    </span>
                </div>

                <div v-show="expensesOpen || category !== 'all'" class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50/60 text-slate-500">
                            <tr>
                                <th class="w-10 px-4 py-2.5 text-left">
                                    <input
                                        type="checkbox"
                                        :checked="allExpensesSelected"
                                        :disabled="selectableExpenseIds.length === 0"
                                        @change="toggleAllExpenses"
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    />
                                </th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Expense #</th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Title / Payee</th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Category</th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Date</th>
                                <th class="px-4 py-2.5 text-right font-bold uppercase tracking-wider text-[10px]">Amount</th>
                                <th class="px-4 py-2.5 text-left font-bold uppercase tracking-wider text-[10px]">Status</th>
                                <th class="px-4 py-2.5 text-right font-bold uppercase tracking-wider text-[10px]">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-if="expenseRows.length === 0">
                                <td colspan="8" class="px-4 py-8 text-center text-slate-400">
                                    No expenses match the selected filters.
                                </td>
                            </tr>
                            <tr
                                v-for="exp in expenseRows"
                                :key="`exp-${exp.id}`"
                                class="hover:bg-slate-50/70 transition"
                                :class="selectedExpenseIds.includes(exp.id) ? 'bg-indigo-50/40' : ''"
                            >
                                <td class="px-4 py-3">
                                    <input
                                        type="checkbox"
                                        :checked="selectedExpenseIds.includes(exp.id)"
                                        :disabled="exp.approval_status === 'approved'"
                                        @change="toggleExpense(exp.id)"
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-40"
                                    />
                                </td>
                                <td class="px-4 py-3 font-mono font-bold text-indigo-700 whitespace-nowrap">
                                    <Link :href="route('expenses.index', { search: exp.expense_number })" class="hover:underline">
                                        {{ exp.expense_number }}
                                    </Link>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-800">{{ exp.title }}</div>
                                    <div v-if="exp.vendor_or_payee" class="text-[10px] text-slate-500">{{ exp.vendor_or_payee }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ exp.category?.name || 'Uncategorized' }}</td>
                                <td class="px-4 py-3 text-slate-600 whitespace-nowrap tabular-nums">{{ exp.expense_date }}</td>
                                <td class="px-4 py-3 text-right font-bold text-slate-900 whitespace-nowrap tabular-nums">
                                    {{ formatMoney(exp.amount) }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border" :class="statusBadgeClass(exp.approval_status)">
                                        {{ statusLabel(exp.approval_status) }}
                                    </span>
                                    <p v-if="exp.approval_status === 'rejected' && exp.rejection_reason" class="text-[10px] text-rose-600 mt-0.5 max-w-[180px] truncate" :title="exp.rejection_reason">
                                        {{ exp.rejection_reason }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            v-if="exp.approval_status !== 'approved'"
                                            type="button"
                                            :disabled="processing"
                                            @click="submitApprove([{ type: 'expense', id: exp.id }])"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-[11px] font-bold hover:bg-emerald-700 disabled:opacity-50 transition"
                                        >
                                            <CheckCircle2 class="w-3.5 h-3.5" />
                                            Approve
                                        </button>
                                        <button
                                            v-if="exp.approval_status === 'pending'"
                                            type="button"
                                            :disabled="processing"
                                            @click="openRejectModal([{ type: 'expense', id: exp.id }])"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-bold hover:bg-rose-100 disabled:opacity-50 transition"
                                        >
                                            <XCircle class="w-3.5 h-3.5" />
                                            Reject
                                        </button>
                                        <span v-if="exp.approval_status === 'approved' && exp.approver?.name" class="text-[10px] text-slate-400">
                                            by {{ exp.approver.name }}
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Pagination (single category tab only) -->
                    <div
                        v-if="expensePagination && expensePagination.last_page > 1"
                        class="px-4 py-3 border-t border-slate-100 flex items-center justify-between text-xs"
                    >
                        <span class="text-slate-500">
                            Showing {{ expensePagination.from }}–{{ expensePagination.to }} of {{ expensePagination.total }}
                        </span>
                        <div class="flex items-center gap-1">
                            <Link
                                v-for="(link, idx) in expensePagination.links"
                                :key="idx"
                                :href="link.url || '#'"
                                :class="[
                                    'px-2.5 py-1 rounded-lg font-semibold border transition',
                                    link.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50',
                                    !link.url ? 'opacity-40 pointer-events-none' : '',
                                ]"
                                preserve-scroll
                                v-html="link.label"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sticky Bulk Action Bar -->
        <div
            v-if="totalSelectedCount > 0"
            class="fixed bottom-5 left-1/2 -translate-x-1/2 z-40 bg-slate-900 text-white rounded-2xl shadow-2xl border border-slate-700 px-5 py-3 flex flex-wrap items-center gap-4"
        >
            <div class="text-xs font-bold">
                <span class="text-amber-300">{{ selectedBreakdownLabel }}</span> selected
            </div>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    :disabled="processing"
                    @click="approveSelected"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold disabled:opacity-50 transition"
                >
                    <CheckCircle2 class="w-4 h-4" />
                    Approve Selected ({{ totalSelectedCount }})
                </button>
                <button
                    type="button"
                    :disabled="processing"
                    @click="rejectSelected"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold disabled:opacity-50 transition"
                >
                    <XCircle class="w-4 h-4" />
                    Reject Selected
                </button>
                <button
                    type="button"
                    @click="clearSelection"
                    class="px-2.5 py-1.5 rounded-xl text-xs font-semibold text-slate-300 hover:text-white hover:bg-slate-800 transition"
                >
                    Clear
                </button>
            </div>
        </div>

        <!-- Reject Reason Modal -->
        <div
            v-if="showRejectModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            @click.self="showRejectModal = false"
        >
            <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-extrabold text-slate-900">
                        Reject {{ rejectTargetItems.length }} Item{{ rejectTargetItems.length > 1 ? 's' : '' }}
                    </h3>
                    <button
                        type="button"
                        @click="showRejectModal = false"
                        class="text-slate-400 hover:text-slate-600 text-sm font-bold"
                    >
                        ×
                    </button>
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                        Rejection Reason
                    </label>
                    <textarea
                        v-model="rejectReason"
                        rows="3"
                        class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="showRejectModal = false"
                        class="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        :disabled="processing || !rejectReason.trim()"
                        @click="confirmReject"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 transition"
                    >
                        Confirm Reject
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
