<script setup>
import { ref, computed } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CurrencyDisplay from '@/Components/CurrencyDisplay.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import Modal from '@/Components/Modal.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import ActionDropdown from '@/Components/ActionDropdown.vue';
import PerPageSelect from '@/Components/PerPageSelect.vue';
import { formatDate } from '@/Utils/date';

const props = defineProps({
    page_title: String,
    expenses: Object,
    metrics: Object,
    categories: Array,
    employees: Array,
    financialAccounts: Array,
    filters: Object,
    canApproveExpenses: Boolean,
    approvalRequired: Boolean,
    editWindow: Object,
});

const defaultAccount = computed(() => {
    return (props.financialAccounts || []).find(a => a.is_default) || props.financialAccounts?.[0];
});

const accountOptions = computed(() => {
    return (props.financialAccounts || []).map(acc => ({
        id: acc.id,
        value: acc.id,
        label: acc.name,
        sublabel: acc.type === 'cash'
            ? `Balance: ৳${Number(acc.current_balance).toFixed(2)}`
            : `${acc.institution_name || ''} (${acc.account_number || ''}) • Bal: ৳${Number(acc.current_balance).toFixed(2)}`,
        group: acc.type === 'cash' ? 'Cash Registers' : (acc.type === 'bank' ? 'Bank Accounts' : 'MFS Wallets'),
    }));
});

const search = ref(props.filters.search || '');
const categoryId = ref(props.filters.category_id || '');
const approvalStatus = ref(props.filters.approval_status || '');
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const perPage = ref(String(props.filters?.per_page || '15'));

const isModalOpen = ref(false);
const editingExpenseId = ref(null);
const isCategoryModalOpen = ref(false);
const isCreatingInlineCategory = ref(false);

const categoryForm = useForm({
    name: '',
    description: '',
});

const form = useForm({
    title: '',
    amount: '',
    expense_category_id: props.categories.length > 0 ? props.categories[0].id : '',
    financial_account_id: defaultAccount.value?.id || '',
    employee_id: '',
    expense_date: new Date().toISOString().slice(0, 10),
    payment_method: '',
    vendor_or_payee: '',
    receipt_reference: '',
    notes: '',
});

function openModal() {
    editingExpenseId.value = null;
    form.reset();
    form.expense_date = new Date().toISOString().slice(0, 10);
    form.financial_account_id = defaultAccount.value?.id || '';
    if (props.categories.length > 0) {
        form.expense_category_id = props.categories[0].id;
    }
    isModalOpen.value = true;
}

function openEditExpenseModal(exp) {
    editingExpenseId.value = exp.id;
    form.clearErrors();
    form.title = exp.title || '';
    form.amount = exp.amount || '';
    form.expense_category_id = exp.expense_category_id || '';
    form.financial_account_id = exp.financial_account_id || defaultAccount.value?.id || '';
    form.employee_id = exp.employee_id || '';
    form.expense_date = exp.expense_date ? String(exp.expense_date).slice(0, 10) : new Date().toISOString().slice(0, 10);
    form.payment_method = exp.payment_method || '';
    form.vendor_or_payee = exp.vendor_or_payee || '';
    form.receipt_reference = exp.receipt_reference || '';
    form.notes = exp.notes || '';
    isModalOpen.value = true;
}

function submitExpense() {
    if (editingExpenseId.value) {
        form.put(route('expenses.update', editingExpenseId.value), {
            onSuccess: () => {
                isModalOpen.value = false;
                editingExpenseId.value = null;
            },
        });
        return;
    }
    form.post(route('expenses.store'), {
        onSuccess: () => {
            isModalOpen.value = false;
        },
    });
}

const deletingExpense = ref(null);
const isDeletingExpense = ref(false);

function deleteExpense(exp) {
    deletingExpense.value = exp;
}

function executeDeleteExpense() {
    if (!deletingExpense.value) return;
    isDeletingExpense.value = true;
    router.delete(route('expenses.destroy', deletingExpense.value.id), {
        preserveScroll: true,
        onFinish: () => {
            isDeletingExpense.value = false;
            deletingExpense.value = null;
        },
    });
}

function openCategoryModal() {
    categoryForm.reset();
    isCategoryModalOpen.value = true;
}

function submitCategory() {
    categoryForm.post(route('expense-categories.store'), {
        preserveScroll: true,
        onSuccess: () => {
            categoryForm.reset();
            isCategoryModalOpen.value = false;
        },
    });
}

function submitInlineCategory() {
    if (!categoryForm.name.trim()) return;
    categoryForm.post(route('expense-categories.store'), {
        preserveScroll: true,
        onSuccess: (page) => {
            const newlyCreated = (page.props.categories || []).find(c => c.name.toLowerCase() === categoryForm.name.trim().toLowerCase());
            if (newlyCreated) {
                form.expense_category_id = newlyCreated.id;
            }
            categoryForm.reset();
            isCreatingInlineCategory.value = false;
        },
    });
}

const deletingCategory = ref(null);
const isDeletingCategory = ref(false);

function deleteCategory(cat) {
    deletingCategory.value = cat;
}

function executeDeleteCategory() {
    if (!deletingCategory.value) return;
    isDeletingCategory.value = true;
    router.delete(route('expense-categories.destroy', deletingCategory.value.id), {
        preserveScroll: true,
        onFinish: () => {
            isDeletingCategory.value = false;
            deletingCategory.value = null;
        },
    });
}

function applyFilters() {
    const params = {};
    if (search.value) params.search = search.value;
    if (categoryId.value) params.category_id = categoryId.value;
    if (approvalStatus.value) params.approval_status = approvalStatus.value;
    if (startDate.value) params.start_date = startDate.value;
    if (endDate.value) params.end_date = endDate.value;
    if (perPage.value && perPage.value !== '15') params.per_page = perPage.value;
    router.get(route('expenses.index'), params, { preserveState: true, replace: true });
}

function resetFilters() {
    search.value = '';
    categoryId.value = '';
    approvalStatus.value = '';
    startDate.value = '';
    endDate.value = '';
    perPage.value = '15';
    router.get(route('expenses.index'), {}, { preserveState: false, replace: true });
}

function filterPendingApproval() {
    approvalStatus.value = approvalStatus.value === 'pending' ? '' : 'pending';
    applyFilters();
}

const approvingExpense = ref(null);
const isApprovingExpense = ref(false);

function approveExpense(exp) {
    approvingExpense.value = exp;
}

function executeApproveExpense() {
    if (!approvingExpense.value) return;
    isApprovingExpense.value = true;
    router.post(route('expenses.approve', approvingExpense.value.id), {}, {
        preserveScroll: true,
        onFinish: () => {
            isApprovingExpense.value = false;
            approvingExpense.value = null;
        },
    });
}

const isRejectModalOpen = ref(false);
const rejectingExpense = ref(null);
const rejectForm = useForm({
    rejection_reason: '',
});

function openRejectModal(exp) {
    rejectingExpense.value = exp;
    rejectForm.rejection_reason = '';
    rejectForm.clearErrors();
    isRejectModalOpen.value = true;
}

function submitReject() {
    if (!rejectingExpense.value) return;
    rejectForm.post(route('expenses.reject', rejectingExpense.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            isRejectModalOpen.value = false;
            rejectingExpense.value = null;
            rejectForm.reset();
        },
    });
}
</script>

<template>
    <AppLayout>
        <Head :title="page_title" />

        <template #header>
            <div class="flex items-center justify-between gap-2 w-full">
                <div class="min-w-0">
                    <h1 class="text-base sm:text-lg md:text-xl font-extrabold text-slate-900 tracking-tight truncate">
                        {{ page_title }}
                    </h1>
                </div>
            </div>
        </template>

        <div class="space-y-4 sm:space-y-6">
            <!-- KPI Metric Cards (3-col compact) -->
            <div class="grid grid-cols-3 gap-2 sm:gap-4">
                <div class="bg-white p-3 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col justify-between">
                    <div class="text-[10px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Total Recorded</div>
                    <div class="text-base sm:text-2xl font-bold text-slate-900 mt-1">
                        <CurrencyDisplay :amount="metrics.total_expenses" />
                    </div>
                    <div class="text-[9px] sm:text-[10px] text-slate-400 mt-0.5 hidden xs:block">{{ metrics.count }} vouchers</div>
                </div>

                <div class="bg-white p-3 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col justify-between">
                    <div class="text-[10px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">This Month</div>
                    <div class="text-base sm:text-2xl font-bold text-rose-600 mt-1">
                        <CurrencyDisplay :amount="metrics.this_month" />
                    </div>
                    <div class="text-[9px] sm:text-[10px] text-slate-400 mt-0.5 hidden xs:block">Current cycle</div>
                </div>

                <div class="bg-white p-3 sm:p-5 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col justify-between">
                    <div class="text-[10px] sm:text-xs font-bold text-slate-400 uppercase tracking-wider">Vouchers</div>
                    <div class="text-base sm:text-2xl font-bold text-indigo-600 mt-1">{{ metrics.count }}</div>
                    <div class="text-[9px] sm:text-[10px] text-slate-400 mt-0.5 hidden xs:block">Claims logged</div>
                </div>
            </div>

            <!-- Filter Toolbar -->
            <div class="bg-white p-3 sm:p-4 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col md:flex-row gap-2.5 items-stretch md:items-center justify-between">
                <div class="flex flex-wrap items-center gap-2 flex-1">
                    <div class="relative flex-1 min-w-[130px] max-w-sm">
                        <input
                            v-model="search"
                            @keyup.enter="applyFilters"
                            type="text"
                            placeholder="Search title, payee, voucher..."
                            class="w-full pl-9 pr-3 py-2 text-xs rounded-xl border border-slate-200 focus:outline-none focus:ring-1 focus:ring-indigo-500 placeholder:text-slate-400"
                        />
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>

                    <select
                        v-model="categoryId"
                        @change="applyFilters"
                        class="text-xs rounded-xl border border-slate-200 py-2 pl-2.5 pr-8 min-w-[110px] focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    >
                        <option value="">All Categories</option>
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>

                    <select
                        v-model="approvalStatus"
                        @change="applyFilters"
                        class="text-xs rounded-xl border border-slate-200 py-2 pl-2.5 pr-8 min-w-[125px] focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    >
                        <option value="">All Approvals</option>
                        <option value="pending">Pending Approval</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>

                    <button
                        v-if="(metrics?.pending_count || 0) > 0"
                        type="button"
                        @click="filterPendingApproval"
                        class="px-2.5 py-2 rounded-xl text-xs font-bold border transition whitespace-nowrap"
                        :class="approvalStatus === 'pending'
                            ? 'bg-amber-500 text-white border-amber-500'
                            : 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'"
                    >
                        Pending ({{ metrics.pending_count }})
                    </button>

                    <input
                        v-model="startDate"
                        @change="applyFilters"
                        type="date"
                        class="text-xs rounded-xl border border-slate-200 py-2 px-2.5"
                    />

                    <input
                        v-model="endDate"
                        @change="applyFilters"
                        type="date"
                        class="text-xs rounded-xl border border-slate-200 py-2 px-2.5"
                    />

                    <button
                        @click="applyFilters"
                        class="px-3 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-semibold transition"
                    >
                        Filter
                    </button>

                    <button
                        v-if="search || categoryId || approvalStatus || startDate || endDate"
                        @click="resetFilters"
                        class="px-2 py-2 text-slate-500 hover:text-slate-800 text-xs font-semibold transition"
                    >
                        Reset
                    </button>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="openCategoryModal"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-xl text-xs font-semibold transition"
                    >
                        <svg class="w-4 h-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                        </svg>
                        <span>Categories</span>
                    </button>

                    <button
                        @click="openModal"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-xs transition-all active:scale-95"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Record Expense</span>
                    </button>
                </div>
            </div>

            <!-- Table Container -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left border-collapse text-xs min-w-[700px]">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-slate-500 uppercase tracking-wider font-bold text-[10px]">
                                <th class="py-3 px-4 whitespace-nowrap">Expense Voucher</th>
                                <th class="py-3 px-4 whitespace-nowrap">Category</th>
                                <th class="py-3 px-4 whitespace-nowrap">Payee / Vendor</th>
                                <th class="py-3 px-4 whitespace-nowrap">Date</th>
                                <th class="py-3 px-4 whitespace-nowrap">Payment Method</th>
                                <th class="py-3 px-4 text-center whitespace-nowrap">Status</th>
                                <th class="py-3 px-4 text-right whitespace-nowrap">Amount</th>
                                <th class="py-3 px-4 text-right whitespace-nowrap">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="exp in expenses.data" :key="exp.id" class="hover:bg-slate-50/80 transition-colors">
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-bold text-slate-900 max-w-[200px] lg:max-w-[260px] truncate" :title="exp.title">{{ exp.title }}</div>
                                    <div class="font-mono text-[11px] text-indigo-600 font-semibold">
                                        #{{ exp.expense_number }}
                                        <span v-if="exp.receipt_reference" class="text-slate-400 font-normal ml-1">
                                            (Ref: {{ exp.receipt_reference }})
                                        </span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 bg-slate-100 text-slate-700 rounded-md font-medium text-[11px]">
                                        {{ exp.category?.name || 'General' }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-slate-700 whitespace-nowrap">
                                    <div class="font-medium max-w-[160px] lg:max-w-[200px] truncate" :title="exp.vendor_or_payee || '-'">{{ exp.vendor_or_payee || '-' }}</div>
                                    <div v-if="exp.employee" class="text-[11px] text-slate-400 max-w-[160px] truncate" :title="exp.employee.name">
                                        Claimed by: {{ exp.employee.name }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-xs text-slate-600 font-medium whitespace-nowrap">
                                    {{ formatDate(exp.expense_date) }}
                                </td>
                                <td class="py-3.5 px-4 text-slate-700 whitespace-nowrap">
                                    <div class="font-medium text-xs">{{ exp.payment_method || exp.financial_account?.name || '-' }}</div>
                                    <div v-if="exp.financial_account?.account_number" class="text-[10px] text-slate-400 font-mono">
                                        {{ exp.financial_account.institution_name }} ({{ exp.financial_account.account_number }})
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <span
                                        v-if="exp.approval_status === 'pending'"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200"
                                    >
                                        Pending
                                    </span>
                                    <span
                                        v-else-if="exp.approval_status === 'rejected'"
                                        :title="exp.rejection_reason || 'Rejected'"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200 cursor-help"
                                    >
                                        Rejected
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200"
                                    >
                                        Approved
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-right font-bold text-rose-600 whitespace-nowrap">
                                    <CurrencyDisplay :amount="exp.amount" />
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <ActionDropdown>
                                        <div class="p-1 space-y-0.5">
                                            <button
                                                v-if="exp.can_edit !== false"
                                                @click="openEditExpenseModal(exp)"
                                                type="button"
                                                class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 hover:text-indigo-600 rounded-lg transition text-left"
                                            >
                                                <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                                <span>Edit Expense</span>
                                            </button>
                                            <div
                                                v-else
                                                class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-300 cursor-not-allowed text-left"
                                                :title="`Edit locked (${editWindow?.label || 'expired'})`"
                                            >
                                                <svg class="w-4 h-4 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                                </svg>
                                                <span>Edit Locked</span>
                                            </div>

                                            <button
                                                v-if="canApproveExpenses && exp.approval_status !== 'approved'"
                                                @click="approveExpense(exp)"
                                                type="button"
                                                class="w-full flex items-center gap-2 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 rounded-lg transition text-left"
                                            >
                                                <svg class="w-4 h-4 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                                <span>Approve Expense</span>
                                            </button>

                                            <button
                                                v-if="canApproveExpenses && exp.approval_status === 'pending'"
                                                @click="openRejectModal(exp)"
                                                type="button"
                                                class="w-full flex items-center gap-2 px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 rounded-lg transition text-left"
                                            >
                                                <svg class="w-4 h-4 text-rose-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                                <span>Reject Expense</span>
                                            </button>

                                            <button
                                                @click="deleteExpense(exp)"
                                                type="button"
                                                class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg transition text-left"
                                            >
                                                <svg class="w-4 h-4 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                                <span>Delete Expense</span>
                                            </button>
                                        </div>
                                    </ActionDropdown>
                                </td>
                            </tr>

                            <tr v-if="expenses.data.length === 0">
                                <td colspan="8" class="py-10 text-center text-slate-400">
                                    No expense records found. Click "+ Record Expense" to log overheads.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="expenses.total > 0" class="px-4 py-3 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
                    <div class="flex items-center gap-3">
                        <PerPageSelect v-model="perPage" @change="applyFilters" />
                        <span>Showing {{ expenses.from || 0 }} to {{ expenses.to || 0 }} of {{ expenses.total }} expenses</span>
                    </div>
                    <div v-if="expenses.links && expenses.links.length > 3" class="flex items-center gap-1">
                        <button
                            v-for="(link, i) in expenses.links"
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
        </div>

        <!-- Modal: Record Expense -->
        <Modal :show="isModalOpen" @close="isModalOpen = false" max-width="2xl">
            <div class="p-6 sm:p-7">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">{{ editingExpenseId ? 'Edit Expense' : 'Record Business Expense' }}</h3>
                        <p class="text-xs text-slate-500 mt-0.5">{{ editingExpenseId ? 'Update expense details and adjust linked account balances automatically' : 'Log an overhead or operational expense with dynamic disbursement tracking' }}</p>
                    </div>
                    <button @click="isModalOpen = false" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
                </div>

                <form @submit.prevent="submitExpense" class="mt-5 space-y-4 text-xs">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Expense Title / Description *</label>
                        <input
                            v-model="form.title"
                            type="text"
                            required
                            class="w-full text-xs rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2.5 px-3"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Amount *</label>
                            <input
                                v-model.number="form.amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                class="w-full text-xs font-bold rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2.5 px-3"
                            />
                        </div>

                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Expense Date *</label>
                            <input
                                v-model="form.expense_date"
                                type="date"
                                required
                                class="w-full text-xs rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2.5 px-3"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block font-semibold text-slate-700">Category</label>
                                <button
                                    type="button"
                                    @click="isCreatingInlineCategory = !isCreatingInlineCategory"
                                    class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800"
                                >
                                    {{ isCreatingInlineCategory ? 'Select Existing' : '+ New' }}
                                </button>
                            </div>

                            <div v-if="isCreatingInlineCategory" class="flex gap-1.5">
                                <input
                                    v-model="categoryForm.name"
                                    type="text"
                                    class="flex-1 text-xs rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2 px-2.5 font-medium"
                                    @keyup.enter.prevent="submitInlineCategory"
                                />
                                <button
                                    type="button"
                                    :disabled="!categoryForm.name.trim() || categoryForm.processing"
                                    @click="submitInlineCategory"
                                    class="px-3 py-2 bg-indigo-600 text-white rounded-xl text-xs font-bold hover:bg-indigo-700 disabled:opacity-50 transition shrink-0"
                                >
                                    Add
                                </button>
                            </div>

                            <select
                                v-else
                                v-model="form.expense_category_id"
                                class="w-full text-xs rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2.5 px-3"
                            >
                                <option value="">General</option>
                                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Payment Method / Account *</label>
                            <SearchableSelect
                                v-model="form.financial_account_id"
                                :options="accountOptions"
                                size="compact"
                                :error="form.errors.financial_account_id"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Payee / Vendor Name</label>
                            <input
                                v-model="form.vendor_or_payee"
                                type="text"
                                class="w-full text-xs rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2.5 px-3"
                            />
                        </div>

                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">Receipt Reference #</label>
                            <input
                                v-model="form.receipt_reference"
                                type="text"
                                class="w-full text-xs rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2.5 px-3"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Disbursed To Employee (Optional)</label>
                        <select
                            v-model="form.employee_id"
                            class="w-full text-xs rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2.5 px-3"
                        >
                            <option value="">None / Company direct</option>
                            <option v-for="e in employees" :key="e.id" :value="e.id">
                                {{ e.name }} ({{ e.employee_code }})
                            </option>
                        </select>
                    </div>

                    <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
                        <button
                            type="button"
                            @click="isModalOpen = false"
                            class="px-4 py-2.5 border border-slate-200 text-slate-600 rounded-xl font-semibold hover:bg-slate-50 transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-semibold shadow-sm transition disabled:opacity-50"
                        >
                            Save Expense Voucher
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- Manage Categories Modal -->
        <Modal :show="isCategoryModalOpen" @close="isCategoryModalOpen = false" max-width="lg">
            <div class="p-6">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Manage Expense Categories</h2>
                        <p class="text-xs text-slate-500">Add or manage categories for daily business expense classification</p>
                    </div>
                    <button @click="isCategoryModalOpen = false" class="text-slate-400 hover:text-slate-600 text-lg leading-none">
                        &times;
                    </button>
                </div>

                <!-- Add Category Form -->
                <form @submit.prevent="submitCategory" class="mt-4 p-4 bg-slate-50 rounded-2xl space-y-3 border border-slate-100">
                    <div class="text-xs font-bold text-slate-800">New Category</div>
                    <div class="space-y-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Category Name *</label>
                            <input
                                v-model="categoryForm.name"
                                type="text"
                                required
                                class="w-full text-xs rounded-xl border border-slate-200 bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2 px-3 font-medium"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Description (Optional)</label>
                            <input
                                v-model="categoryForm.description"
                                type="text"
                                class="w-full text-xs rounded-xl border border-slate-200 bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 py-2 px-3"
                            />
                        </div>
                    </div>
                    <div class="flex justify-end pt-1">
                        <button
                            type="submit"
                            :disabled="!categoryForm.name.trim() || categoryForm.processing"
                            class="px-4 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-sm transition disabled:opacity-50"
                        >
                            Create Category
                        </button>
                    </div>
                </form>

                <!-- Category List -->
                <div class="mt-4 space-y-2 max-h-60 overflow-y-auto">
                    <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider px-1">
                        Categories ({{ categories.length }})
                    </div>
                    <div v-if="categories.length === 0" class="text-center py-4 text-xs text-slate-400 italic">
                        No categories defined yet.
                    </div>
                    <div
                        v-for="cat in categories"
                        :key="cat.id"
                        class="flex items-center justify-between p-2.5 rounded-xl border border-slate-100 bg-white hover:bg-slate-50 transition text-xs"
                    >
                        <div class="min-w-0 pr-2">
                            <div class="font-bold text-slate-800 truncate">{{ cat.name }}</div>
                            <div v-if="cat.description" class="text-[11px] text-slate-400 mt-0.5 truncate">
                                {{ cat.description }}
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="deleteCategory(cat)"
                            class="p-1 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition shrink-0"
                            title="Delete category"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="mt-5 flex justify-end border-t border-slate-100 pt-3">
                    <button
                        type="button"
                        @click="isCategoryModalOpen = false"
                        class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-xs font-semibold hover:bg-slate-50 transition"
                    >
                        Close
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Approve Expense Confirmation Modal -->
        <ConfirmationModal
            :show="!!approvingExpense"
            title="Approve Expense"
            variant="info"
            icon="info"
            :item-name="approvingExpense ? `#${approvingExpense.expense_number} - ${approvingExpense.title}` : ''"
            message="Approve this expense voucher? Once approved, the amount will be deducted from the selected financial account."
            confirm-text="Approve Expense"
            processing-text="Approving..."
            :processing="isApprovingExpense"
            @confirm="executeApproveExpense"
            @close="approvingExpense = null"
        />

        <!-- Reject Expense Modal -->
        <Modal :show="isRejectModalOpen" @close="isRejectModalOpen = false" maxWidth="md">
            <form @submit.prevent="submitReject" class="p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Reject Expense</h3>
                        <p class="text-xs text-slate-500 mt-0.5">#{{ rejectingExpense?.expense_number }} - {{ rejectingExpense?.title }}</p>
                    </div>
                    <button type="button" @click="isRejectModalOpen = false" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Rejection Reason *</label>
                    <textarea
                        v-model="rejectForm.rejection_reason"
                        rows="3"
                        required
                        placeholder="Explain why this expense is rejected..."
                        class="w-full text-xs rounded-xl border border-slate-200 focus:border-rose-500 focus:ring-1 focus:ring-rose-500 p-3"
                    ></textarea>
                    <div v-if="rejectForm.errors.rejection_reason" class="text-xs text-rose-500 mt-1">{{ rejectForm.errors.rejection_reason }}</div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="isRejectModalOpen = false"
                        class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="rejectForm.processing"
                        class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs transition disabled:opacity-50"
                    >
                        {{ rejectForm.processing ? 'Rejecting...' : 'Confirm Reject' }}
                    </button>
                </div>
            </form>
        </Modal>

        <!-- Delete Expense Confirmation Modal -->
        <ConfirmationModal
            :show="!!deletingExpense"
            title="Delete Expense"
            :item-name="deletingExpense ? `#${deletingExpense.expense_number} - ${deletingExpense.title}` : ''"
            message="Are you sure you want to delete this expense voucher? The payment transaction and ledger records will be updated accordingly."
            confirm-text="Delete Expense"
            :processing="isDeletingExpense"
            @confirm="executeDeleteExpense"
            @close="deletingExpense = null"
        />

        <!-- Delete Expense Category Confirmation Modal -->
        <ConfirmationModal
            :show="!!deletingCategory"
            title="Delete Expense Category"
            :item-name="deletingCategory ? deletingCategory.name : ''"
            message="Are you sure you want to delete this expense category? Any existing expenses should be reassigned."
            confirm-text="Delete Category"
            :processing="isDeletingCategory"
            @confirm="executeDeleteCategory"
            @close="deletingCategory = null"
        />
    </AppLayout>
</template>
