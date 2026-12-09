<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Phone, MessageCircle, Trash2 } from 'lucide-vue-next';

const props = defineProps({
    checkouts: Object,
    filters: Object,
});

const search = ref(props.filters?.search || '');
const status = ref(props.filters?.status || '');

const applyFilters = () => {
    router.get(route('ecommerce.incomplete-checkouts.index'), {
        search: search.value,
        status: status.value,
    }, { preserveState: true, replace: true });
};

const updateStatus = (item, newStatus) => {
    router.post(route('ecommerce.incomplete-checkouts.status', item.id), {
        status: newStatus,
        notes: item.notes,
    }, { preserveScroll: true });
};

const removeItem = (item) => {
    if (confirm('Delete this incomplete checkout?')) {
        router.delete(route('ecommerce.incomplete-checkouts.destroy', item.id), { preserveScroll: true });
    }
};
</script>

<template>
    <AppLayout title="Incomplete Checkouts">
        <Head title="Incomplete Checkouts" />
        <div class="p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-lg font-semibold text-slate-900">Incomplete Checkouts</h1>
                <div class="flex items-center gap-2">
                    <input
                        v-model="search"
                        type="text"
                        class="text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                        @keyup.enter="applyFilters"
                    />
                    <select
                        v-model="status"
                        class="text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl"
                        @change="applyFilters"
                    >
                        <option value="">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="contacted">Contacted</option>
                        <option value="converted">Converted</option>
                        <option value="discarded">Discarded</option>
                    </select>
                    <button
                        type="button"
                        class="text-xs px-3 py-2 bg-indigo-600 text-white rounded-xl hover:bg-indigo-700"
                        @click="applyFilters"
                    >
                        Filter
                    </button>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl overflow-x-auto">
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
                        <tr v-for="item in checkouts.data" :key="item.id" class="hover:bg-slate-50/60">
                            <td class="px-4 py-3 font-medium text-slate-800">{{ item.customer_name || 'Guest' }}</td>
                            <td class="px-4 py-3 font-mono text-slate-700">{{ item.customer_phone }}</td>
                            <td class="px-4 py-3 font-mono">{{ item.cart_total }}</td>
                            <td class="px-4 py-3">
                                <select
                                    :value="item.status"
                                    class="text-xs px-2 py-1 border border-slate-200 rounded-lg bg-white"
                                    @change="updateStatus(item, $event.target.value)"
                                >
                                    <option value="pending">Pending</option>
                                    <option value="contacted">Contacted</option>
                                    <option value="converted">Converted</option>
                                    <option value="discarded">Discarded</option>
                                </select>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <a v-if="item.customer_phone" :href="`tel:${item.customer_phone}`" class="p-1.5 text-slate-600 hover:text-indigo-600" title="Call">
                                        <Phone class="w-4 h-4" />
                                    </a>
                                    <a v-if="item.customer_phone" :href="`https://wa.me/${item.customer_phone.replace(/[^0-9]/g, '')}`" target="_blank" class="p-1.5 text-emerald-600 hover:text-emerald-700" title="WhatsApp">
                                        <MessageCircle class="w-4 h-4" />
                                    </a>
                                    <button type="button" class="p-1.5 text-rose-600 hover:text-rose-700" title="Delete" @click="removeItem(item)">
                                        <Trash2 class="w-4 h-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!checkouts.data?.length">
                            <td colspan="5" class="px-4 py-8 text-center text-slate-400">No incomplete checkouts found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
