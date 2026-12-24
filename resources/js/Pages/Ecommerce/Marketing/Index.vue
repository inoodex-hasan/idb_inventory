<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    banners: Array,
    coupons: Array,
    subscribers: Array,
    pages: Object,
});

const activeTab = ref('banners');

const pageForm = useForm({
    store_tagline: props.pages?.store_tagline || '',
    store_phone: props.pages?.store_phone || '',
    store_email: props.pages?.store_email || '',
    store_whatsapp: props.pages?.store_whatsapp || '',
    store_address: props.pages?.store_address || '',
    store_hours: props.pages?.store_hours || '',
    social_facebook: props.pages?.social_facebook || '',
    social_instagram: props.pages?.social_instagram || '',
    social_youtube: props.pages?.social_youtube || '',
    seo_default_title: props.pages?.seo_default_title || '',
    seo_default_description: props.pages?.seo_default_description || '',
    page_about: props.pages?.page_about || '',
    page_privacy_policy: props.pages?.page_privacy_policy || '',
    page_terms: props.pages?.page_terms || '',
    page_return_policy: props.pages?.page_return_policy || '',
});

const submitPages = () => {
    pageForm.post(route('ecommerce.marketing.pages.update'), { preserveScroll: true });
};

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
                <button @click="activeTab = 'pages'" class="px-4 py-1.5 rounded-lg text-xs font-bold" :class="activeTab === 'pages' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Storefront Pages</button>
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

            <!-- Storefront Pages Tab -->
            <form v-if="activeTab === 'pages'" @submit.prevent="submitPages" class="bg-white rounded-xl border border-slate-200 p-6 space-y-5">
                <div>
                    <h2 class="text-sm font-extrabold uppercase text-slate-800 mb-3">Identity, Contact &amp; Footer</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Store Tagline</label>
                            <input v-model="pageForm.store_tagline" type="text" maxlength="255" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Support Hours</label>
                            <input v-model="pageForm.store_hours" type="text" maxlength="255" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Phone</label>
                            <input v-model="pageForm.store_phone" type="text" maxlength="50" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">WhatsApp</label>
                            <input v-model="pageForm.store_whatsapp" type="text" maxlength="50" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Contact Email</label>
                            <input v-model="pageForm.store_email" type="email" maxlength="255" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Address</label>
                            <input v-model="pageForm.store_address" type="text" maxlength="500" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-4">
                    <h2 class="text-sm font-extrabold uppercase text-slate-800 mb-3">Social Links</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Facebook URL</label>
                            <input v-model="pageForm.social_facebook" type="url" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Instagram URL</label>
                            <input v-model="pageForm.social_instagram" type="url" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">YouTube URL</label>
                            <input v-model="pageForm.social_youtube" type="url" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-4">
                    <h2 class="text-sm font-extrabold uppercase text-slate-800 mb-3">Default SEO</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Default Meta Title</label>
                            <input v-model="pageForm.seo_default_title" type="text" maxlength="255" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Default Meta Description</label>
                            <input v-model="pageForm.seo_default_description" type="text" maxlength="500" class="w-full rounded-xl border-slate-300 text-sm" />
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-4 space-y-3">
                    <h2 class="text-sm font-extrabold uppercase text-slate-800">Static Page Content</h2>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">About Us (`about`)</label>
                        <textarea v-model="pageForm.page_about" rows="3" class="w-full rounded-xl border-slate-300 text-sm"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Privacy Policy (`privacy-policy`)</label>
                        <textarea v-model="pageForm.page_privacy_policy" rows="3" class="w-full rounded-xl border-slate-300 text-sm"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Terms &amp; Conditions (`terms`)</label>
                        <textarea v-model="pageForm.page_terms" rows="3" class="w-full rounded-xl border-slate-300 text-sm"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Return &amp; Refund Policy (`return-policy`)</label>
                        <textarea v-model="pageForm.page_return_policy" rows="3" class="w-full rounded-xl border-slate-300 text-sm"></textarea>
                    </div>
                </div>

                <div class="pt-2">
                    <button type="submit" :disabled="pageForm.processing" class="px-5 py-2.5 bg-indigo-600 text-white text-xs font-bold uppercase rounded-xl hover:bg-indigo-700">
                        Save Storefront Pages
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
