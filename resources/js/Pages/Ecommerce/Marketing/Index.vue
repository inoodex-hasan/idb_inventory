<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    banners: Array,
    coupons: Array,
    subscribers: Array,
});

const activeTab = ref('banners');

const bannerForm = useForm({
    title: '',
    subtitle: '',
    image: '',
    link_url: '',
    position: 'hero',
    sort_order: 0,
});

const couponForm = useForm({
    code: '',
    type: 'percent',
    value: '',
    min_order_amount: 0,
    max_uses: '',
    expires_at: '',
});

const submitBanner = () => {
    bannerForm.post(route('ecommerce.marketing.banners.store'), {
        preserveScroll: true,
        onSuccess: () => bannerForm.reset(),
    });
};

const deleteBanner = (id) => router.delete(route('ecommerce.marketing.banners.destroy', id), { preserveScroll: true });

const submitCoupon = () => {
    couponForm.post(route('ecommerce.marketing.coupons.store'), {
        preserveScroll: true,
        onSuccess: () => couponForm.reset(),
    });
};

const deleteCoupon = (id) => router.delete(route('ecommerce.marketing.coupons.destroy', id), { preserveScroll: true });
</script>

<template>
    <AppLayout>
        <Head title="Storefront Marketing" />
        <template #header>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Storefront Marketing</h1>
        </template>

        <div class="space-y-6">
            <div class="flex gap-2 border-b border-slate-200 pb-2">
                <button @click="activeTab = 'banners'" class="px-4 py-1.5 rounded-lg text-xs font-bold" :class="activeTab === 'banners' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Banners</button>
                <button @click="activeTab = 'coupons'" class="px-4 py-1.5 rounded-lg text-xs font-bold" :class="activeTab === 'coupons' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Coupons</button>
                <button @click="activeTab = 'subscribers'" class="px-4 py-1.5 rounded-lg text-xs font-bold" :class="activeTab === 'subscribers' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Newsletter ({{ subscribers.length }})</button>
            </div>

            <!-- Banners Tab -->
            <div v-if="activeTab === 'banners'" class="space-y-6">
                <form @submit.prevent="submitBanner" class="bg-white rounded-xl border border-slate-200 p-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <input v-model="bannerForm.title" type="text" placeholder="Banner Title *" required class="rounded-lg border-slate-300 text-sm" />
                    <input v-model="bannerForm.subtitle" type="text" placeholder="Subtitle" class="rounded-lg border-slate-300 text-sm" />
                    <input v-model="bannerForm.image" type="text" placeholder="Image URL *" required class="rounded-lg border-slate-300 text-sm" />
                    <input v-model="bannerForm.link_url" type="text" placeholder="Link URL (optional)" class="rounded-lg border-slate-300 text-sm" />
                    <select v-model="bannerForm.position" class="rounded-lg border-slate-300 text-sm">
                        <option value="hero">Hero</option>
                        <option value="promo">Promo</option>
                        <option value="category">Category</option>
                    </select>
                    <button type="submit" :disabled="bannerForm.processing" class="rounded-lg bg-indigo-600 text-white text-xs font-bold px-4 py-2 hover:bg-indigo-700">Add Banner</button>
                </form>

                <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-bold text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Title</th>
                                <th class="px-4 py-3 text-left">Position</th>
                                <th class="px-4 py-3 text-left">Image</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="b in banners" :key="b.id">
                                <td class="px-4 py-3 font-semibold">{{ b.title }}</td>
                                <td class="px-4 py-3 uppercase text-xs font-bold text-slate-500">{{ b.position }}</td>
                                <td class="px-4 py-3 text-xs font-mono text-slate-500 truncate max-w-xs">{{ b.image }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button @click="deleteBanner(b.id)" class="text-xs font-bold text-rose-600 hover:underline">Delete</button>
                                </td>
                            </tr>
                            <tr v-if="!banners.length"><td colspan="4" class="px-4 py-6 text-center text-slate-400">No banners yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Coupons Tab -->
            <div v-if="activeTab === 'coupons'" class="space-y-6">
                <form @submit.prevent="submitCoupon" class="bg-white rounded-xl border border-slate-200 p-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <input v-model="couponForm.code" type="text" placeholder="Code (e.g. SAVE10) *" required class="rounded-lg border-slate-300 text-sm uppercase" />
                    <select v-model="couponForm.type" class="rounded-lg border-slate-300 text-sm">
                        <option value="percent">Percent (%)</option>
                        <option value="fixed">Fixed Amount</option>
                    </select>
                    <input v-model="couponForm.value" type="number" step="0.01" placeholder="Value *" required class="rounded-lg border-slate-300 text-sm" />
                    <input v-model="couponForm.min_order_amount" type="number" step="0.01" placeholder="Min Order Amount" class="rounded-lg border-slate-300 text-sm" />
                    <input v-model="couponForm.max_uses" type="number" placeholder="Max Uses (optional)" class="rounded-lg border-slate-300 text-sm" />
                    <button type="submit" :disabled="couponForm.processing" class="rounded-lg bg-indigo-600 text-white text-xs font-bold px-4 py-2 hover:bg-indigo-700">Create Coupon</button>
                </form>

                <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-bold text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Code</th>
                                <th class="px-4 py-3 text-left">Discount</th>
                                <th class="px-4 py-3 text-left">Min Order</th>
                                <th class="px-4 py-3 text-left">Used</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="c in coupons" :key="c.id">
                                <td class="px-4 py-3 font-mono font-bold">{{ c.code }}</td>
                                <td class="px-4 py-3">{{ c.value }}{{ c.type === 'percent' ? '%' : ' BDT' }}</td>
                                <td class="px-4 py-3">{{ c.min_order_amount }}</td>
                                <td class="px-4 py-3">{{ c.used_count }} / {{ c.max_uses ?? '∞' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button @click="deleteCoupon(c.id)" class="text-xs font-bold text-rose-600 hover:underline">Delete</button>
                                </td>
                            </tr>
                            <tr v-if="!coupons.length"><td colspan="5" class="px-4 py-6 text-center text-slate-400">No coupons yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Newsletter Tab -->
            <div v-if="activeTab === 'subscribers'" class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs font-bold text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Email</th>
                            <th class="px-4 py-3 text-left">Subscribed At</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="s in subscribers" :key="s.id">
                            <td class="px-4 py-3 font-medium">{{ s.email }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ s.created_at }}</td>
                        </tr>
                        <tr v-if="!subscribers.length"><td colspan="2" class="px-4 py-6 text-center text-slate-400">No subscribers yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
