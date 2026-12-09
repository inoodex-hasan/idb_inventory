<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Trash2, ShieldBan } from 'lucide-vue-next';

const props = defineProps({
    blocked: Object,
    filters: Object,
});

const search = ref(props.filters?.search || '');

const form = useForm({
    phone: '',
    ip_address: '',
    reason: '',
});

const applyFilters = () => {
    router.get(route('ecommerce.blocked-customers.index'), {
        search: search.value,
    }, { preserveState: true, replace: true });
};

const submitBlock = () => {
    form.post(route('ecommerce.blocked-customers.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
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
</script>

<template>
    <AppLayout title="Blocked Customers">
        <Head title="Blocked Customers" />
        <div class="p-6 space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
                    <ShieldBan class="w-5 h-5 text-rose-600" />
                    Blocked Customers
                </h1>
                <div class="flex items-center gap-2">
                    <input
                        v-model="search"
                        type="text"
                        class="text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                        @keyup.enter="applyFilters"
                    />
                    <button type="button" class="text-xs px-3 py-2 bg-indigo-600 text-white rounded-xl hover:bg-indigo-700" @click="applyFilters">
                        Search
                    </button>
                </div>
            </div>

            <form class="bg-white border border-slate-200 rounded-xl p-4 grid grid-cols-1 md:grid-cols-4 gap-3 items-end" @submit.prevent="submitBlock">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Phone Number</label>
                    <input v-model="form.phone" type="text" class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">IP Address</label>
                    <input v-model="form.ip_address" type="text" class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Reason</label>
                    <input v-model="form.reason" type="text" class="w-full text-xs px-3 py-2 bg-slate-50/70 border border-slate-200 rounded-xl" />
                </div>
                <button type="submit" :disabled="form.processing" class="text-xs px-4 py-2 bg-rose-600 text-white rounded-xl hover:bg-rose-700">
                    Block Customer
                </button>
            </form>

            <div class="bg-white border border-slate-200 rounded-xl overflow-x-auto">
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
                        <tr v-for="item in blocked.data" :key="item.id" class="hover:bg-slate-50/60">
                            <td class="px-4 py-3 font-mono text-slate-800">{{ item.phone || '-' }}</td>
                            <td class="px-4 py-3 font-mono text-slate-600">{{ item.ip_address || '-' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ item.reason || '-' }}</td>
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    class="px-2 py-0.5 rounded-full text-[11px] font-medium"
                                    :class="item.is_active ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600'"
                                    @click="toggleBlock(item)"
                                >
                                    {{ item.is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" class="p-1.5 text-rose-600 hover:text-rose-700" @click="removeBlock(item)">
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!blocked.data?.length">
                            <td colspan="5" class="px-4 py-8 text-center text-slate-400">No blocked customers.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
