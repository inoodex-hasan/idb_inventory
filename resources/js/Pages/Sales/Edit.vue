<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CurrencyDisplay from '@/Components/CurrencyDisplay.vue';

const props = defineProps({
    order: Object,
    customers: Array,
    warehouses: Array,
    products: Array,
    editWindow: Object,
});

const isFulfilled = computed(() => ['dispatched', 'completed'].includes(props.order.status));

const form = useForm({
    customer_id: props.order.customer_id || '',
    order_date: props.order.order_date ? String(props.order.order_date).slice(0, 10) : '',
    notes: props.order.notes || '',
    discount_amount: Number(props.order.discount_amount || 0),
    tax_amount: Number(props.order.tax_amount || 0),
    shipping_cost: Number(props.order.shipping_cost || 0),
    items: (props.order.items || []).map(item => ({
        id: item.id,
        product_id: item.product_id,
        quantity: Number(item.quantity || 1),
        unit_price: Number(item.unit_price || 0),
        warranty_days: Number(item.warranty_days || 0),
    })),
});

function onProductChange(item) {
    const prod = (props.products || []).find(p => p.id === Number(item.product_id));
    if (prod) {
        item.unit_price = Number(prod.unit_price ?? prod.selling_price ?? 0);
        item.warranty_days = Number(prod.warranty_days || 0);
    }
}

function addItem() {
    if (isFulfilled.value) return;
    form.items.push({
        id: null,
        product_id: '',
        quantity: 1,
        unit_price: 0,
        warranty_days: 0,
    });
}

function removeItem(index) {
    if (isFulfilled.value || form.items.length <= 1) return;
    form.items.splice(index, 1);
}

const subtotal = computed(() =>
    form.items.reduce((sum, it) => sum + (Number(it.quantity) || 0) * (Number(it.unit_price) || 0), 0)
);

const totalAmount = computed(() =>
    Math.max(0, subtotal.value - (Number(form.discount_amount) || 0) + (Number(form.tax_amount) || 0) + (Number(form.shipping_cost) || 0))
);

const dueAmount = computed(() => Math.max(0, totalAmount.value - Number(props.order.paid_amount || 0)));

function submit() {
    form.put(route('sales.update', props.order.id));
}
</script>

<template>
    <AppLayout>
        <Head :title="`Edit Sale ${order.order_number}`" />

        <template #header>
            <div class="flex items-center justify-between gap-2 w-full">
                <div class="min-w-0">
                    <h1 class="text-base sm:text-xl font-extrabold text-slate-900 tracking-tight truncate">
                        Edit Sale — {{ order.order_number }}
                    </h1>
                </div>
                <Link
                    :href="route('sales.index')"
                    class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700"
                >
                    Back to Sales
                </Link>
            </div>
        </template>

        <form @submit.prevent="submit" class="space-y-5">
            <div v-if="isFulfilled" class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
                This sale is already <strong>{{ order.status }}</strong>. Products and quantities are locked to keep warehouse stock accurate, but you can still update customer, date, prices, discounts, shipping, tax, and notes.
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-6 shadow-xs grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Customer</label>
                    <select v-model="form.customer_id" class="w-full text-xs px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl">
                        <option value="">Walk-in Customer</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }} {{ c.phone ? `(${c.phone})` : '' }}</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Order Date *</label>
                    <input v-model="form.order_date" type="date" required class="w-full text-xs px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Warehouse</label>
                    <input :value="order.warehouse?.name || '-'" type="text" disabled class="w-full text-xs px-3 py-2.5 bg-slate-100 border border-slate-200 rounded-xl text-slate-500" />
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Notes</label>
                    <textarea v-model="form.notes" rows="2" class="w-full text-xs px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl"></textarea>
                </div>
            </div>

            <!-- Line Items -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-4 sm:px-6 py-3.5 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">Line Items</h2>
                    <button
                        v-if="!isFulfilled"
                        type="button"
                        @click="addItem"
                        class="px-3 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold"
                    >
                        + Add Item
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs min-w-[640px]">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500 border-b border-slate-200">
                            <tr>
                                <th class="py-3 px-4">Product</th>
                                <th class="py-3 px-4 w-28">Qty</th>
                                <th class="py-3 px-4 w-32">Unit Price</th>
                                <th class="py-3 px-4 w-28">Warranty (d)</th>
                                <th class="py-3 px-4 text-right w-32">Line Total</th>
                                <th v-if="!isFulfilled" class="py-3 px-4 w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(item, idx) in form.items" :key="idx">
                                <td class="py-3 px-4">
                                    <select
                                        v-model="item.product_id"
                                        @change="onProductChange(item)"
                                        :disabled="isFulfilled"
                                        required
                                        class="w-full text-xs px-2.5 py-2 bg-slate-50 border border-slate-200 rounded-lg disabled:bg-slate-100"
                                    >
                                        <option value="">Select product...</option>
                                        <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }} ({{ p.sku }})</option>
                                    </select>
                                </td>
                                <td class="py-3 px-4">
                                    <input
                                        v-model.number="item.quantity"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        :disabled="isFulfilled"
                                        required
                                        class="w-full text-xs px-2.5 py-2 bg-slate-50 border border-slate-200 rounded-lg disabled:bg-slate-100"
                                    />
                                </td>
                                <td class="py-3 px-4">
                                    <input
                                        v-model.number="item.unit_price"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                        class="w-full text-xs px-2.5 py-2 bg-slate-50 border border-slate-200 rounded-lg"
                                    />
                                </td>
                                <td class="py-3 px-4">
                                    <input
                                        v-model.number="item.warranty_days"
                                        type="number"
                                        min="0"
                                        class="w-full text-xs px-2.5 py-2 bg-slate-50 border border-slate-200 rounded-lg"
                                    />
                                </td>
                                <td class="py-3 px-4 text-right font-mono font-bold text-slate-900">
                                    <CurrencyDisplay :amount="(Number(item.quantity) || 0) * (Number(item.unit_price) || 0)" />
                                </td>
                                <td v-if="!isFulfilled" class="py-3 px-4 text-right">
                                    <button
                                        type="button"
                                        @click="removeItem(idx)"
                                        :disabled="form.items.length <= 1"
                                        class="text-rose-500 hover:text-rose-700 disabled:opacity-30 font-bold"
                                    >
                                        &times;
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Totals -->
            <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-6 shadow-xs grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Discount</label>
                        <input v-model.number="form.discount_amount" type="number" step="0.01" min="0" class="w-full text-xs px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Tax</label>
                        <input v-model.number="form.tax_amount" type="number" step="0.01" min="0" class="w-full text-xs px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 uppercase mb-1">Shipping</label>
                        <input v-model.number="form.shipping_cost" type="number" step="0.01" min="0" class="w-full text-xs px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl" />
                    </div>
                </div>

                <div class="space-y-1.5 text-xs">
                    <div class="flex justify-between text-slate-600">
                        <span>Subtotal</span>
                        <CurrencyDisplay :amount="subtotal" />
                    </div>
                    <div class="flex justify-between text-slate-900 font-extrabold text-sm pt-1 border-t border-slate-100">
                        <span>New Total</span>
                        <CurrencyDisplay :amount="totalAmount" />
                    </div>
                    <div class="flex justify-between text-emerald-600">
                        <span>Already Paid</span>
                        <CurrencyDisplay :amount="order.paid_amount" />
                    </div>
                    <div class="flex justify-between text-rose-600 font-bold">
                        <span>Due Balance</span>
                        <CurrencyDisplay :amount="dueAmount" />
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <Link :href="route('sales.index')" class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50">
                    Cancel
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs disabled:opacity-50"
                >
                    {{ form.processing ? 'Saving...' : 'Save Changes' }}
                </button>
            </div>
        </form>
    </AppLayout>
</template>
