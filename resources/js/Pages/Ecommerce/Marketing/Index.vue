<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ActionDropdown from '@/Components/ActionDropdown.vue';
import Modal from '@/Components/Modal.vue';

const props = defineProps({
    banners: Array,
    coupons: Array,
    subscribers: Array,
    messages: Array,
    reviews: Array,
    pages: Object,
});

const activeTab = ref('banners');

const pageForm = useForm({
    store_logo_file: null,
    remove_store_logo: false,
    store_favicon_file: null,
    remove_store_favicon: false,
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

const toStorageUrl = (p) => (!p ? null : (p.startsWith('http') || p.startsWith('/') ? p : `/storage/${p}`));
const logoPreview = ref(toStorageUrl(props.pages?.store_logo));
const faviconPreview = ref(toStorageUrl(props.pages?.store_favicon));

const handleLogoChange = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    pageForm.store_logo_file = file;
    pageForm.remove_store_logo = false;
    logoPreview.value = URL.createObjectURL(file);
    e.target.value = '';
};
const removeLogo = () => {
    pageForm.store_logo_file = null;
    pageForm.remove_store_logo = true;
    logoPreview.value = null;
};

const handleFaviconChange = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    pageForm.store_favicon_file = file;
    pageForm.remove_store_favicon = false;
    faviconPreview.value = URL.createObjectURL(file);
    e.target.value = '';
};
const removeFavicon = () => {
    pageForm.store_favicon_file = null;
    pageForm.remove_store_favicon = true;
    faviconPreview.value = null;
};

const submitPages = () => {
    pageForm.post(route('ecommerce.marketing.pages.update'), { preserveScroll: true });
};

const bannerForm = useForm({
    title: '',
    subtitle: '',
    image: '',
    image_file: null,
    link_url: '',
    position: 'hero',
    sort_order: 0,
    is_active: true,
});

const bannerPreview = ref(null);

const handleBannerImage = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    bannerForm.image_file = file;
    bannerForm.image = '';
    bannerPreview.value = URL.createObjectURL(file);
    e.target.value = '';
};

const removeBannerImage = () => {
    bannerForm.image_file = null;
    bannerPreview.value = null;
};

const couponForm = useForm({
    code: '',
    type: 'percent',
    value: '',
    min_order_amount: 0,
    max_uses: '',
    expires_at: '',
    is_active: true,
});

const editingBannerId = ref(null);
const editingCouponId = ref(null);
const isBannerModalOpen = ref(false);
const isCouponModalOpen = ref(false);

const openAddBanner = () => {
    cancelEditBanner();
    isBannerModalOpen.value = true;
};

const startEditBanner = (b) => {
    editingBannerId.value = b.id;
    bannerForm.title = b.title || '';
    bannerForm.subtitle = b.subtitle || '';
    bannerForm.image = b.image || '';
    bannerForm.image_file = null;
    bannerForm.link_url = b.link_url || '';
    bannerForm.position = b.position || 'hero';
    bannerForm.sort_order = b.sort_order ?? 0;
    bannerForm.is_active = b.is_active !== false;
    bannerPreview.value = b.image
        ? (b.image.startsWith('http') || b.image.startsWith('/') ? b.image : `/storage/${b.image}`)
        : null;
    isBannerModalOpen.value = true;
};

const cancelEditBanner = () => {
    editingBannerId.value = null;
    isBannerModalOpen.value = false;
    bannerForm.reset();
    bannerPreview.value = null;
};

const submitBanner = () => {
    const url = editingBannerId.value
        ? route('ecommerce.marketing.banners.update', editingBannerId.value)
        : route('ecommerce.marketing.banners.store');
    bannerForm.post(url, {
        preserveScroll: true,
        onSuccess: () => cancelEditBanner(),
    });
};

const deleteBanner = (id) => router.delete(route('ecommerce.marketing.banners.destroy', id), { preserveScroll: true });

const openAddCoupon = () => {
    cancelEditCoupon();
    isCouponModalOpen.value = true;
};

const startEditCoupon = (c) => {
    editingCouponId.value = c.id;
    couponForm.code = c.code || '';
    couponForm.type = c.type || 'percent';
    couponForm.value = c.value ?? '';
    couponForm.min_order_amount = c.min_order_amount ?? 0;
    couponForm.max_uses = c.max_uses ?? '';
    couponForm.expires_at = c.expires_at ? String(c.expires_at).slice(0, 10) : '';
    couponForm.is_active = c.is_active !== false;
    isCouponModalOpen.value = true;
};

const cancelEditCoupon = () => {
    editingCouponId.value = null;
    isCouponModalOpen.value = false;
    couponForm.reset();
};

const submitCoupon = () => {
    if (editingCouponId.value) {
        couponForm.put(route('ecommerce.marketing.coupons.update', editingCouponId.value), {
            preserveScroll: true,
            onSuccess: () => cancelEditCoupon(),
        });
    } else {
        couponForm.post(route('ecommerce.marketing.coupons.store'), {
            preserveScroll: true,
            onSuccess: () => cancelEditCoupon(),
        });
    }
};

const deleteCoupon = (id) => router.delete(route('ecommerce.marketing.coupons.destroy', id), { preserveScroll: true });
const updateMessageStatus = (id, status) => router.post(route('ecommerce.marketing.messages.status', id), { status }, { preserveScroll: true });
const deleteMessage = (id) => router.delete(route('ecommerce.marketing.messages.destroy', id), { preserveScroll: true });
const toggleReview = (id) => router.post(route('ecommerce.marketing.reviews.toggle', id), {}, { preserveScroll: true });
const deleteReview = (id) => router.delete(route('ecommerce.marketing.reviews.destroy', id), { preserveScroll: true });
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
                <button @click="activeTab = 'messages'" class="px-4 py-1.5 rounded-lg text-xs font-bold" :class="activeTab === 'messages' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Messages ({{ messages?.length || 0 }})</button>
                <button @click="activeTab = 'reviews'" class="px-4 py-1.5 rounded-lg text-xs font-bold" :class="activeTab === 'reviews' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Reviews ({{ reviews?.length || 0 }})</button>
                <button @click="activeTab = 'pages'" class="px-4 py-1.5 rounded-lg text-xs font-bold" :class="activeTab === 'pages' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'">Storefront Pages</button>
            </div>

            <!-- Banners Tab -->
            <div v-if="activeTab === 'banners'" class="space-y-4">
                <div class="flex justify-end">
                    <button type="button" @click="openAddBanner" class="rounded-xl bg-indigo-600 text-white text-xs font-bold px-4 py-2 hover:bg-indigo-700">+ Add Banner</button>
                </div>

                <Modal :show="isBannerModalOpen" @close="cancelEditBanner" max-width="2xl">
                    <form @submit.prevent="submitBanner" class="p-6 space-y-4">
                        <h2 class="text-base font-extrabold text-slate-900">{{ editingBannerId ? 'Edit Banner' : 'Add Banner' }}</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <input v-model="bannerForm.title" type="text" placeholder="Banner Title *" required class="rounded-lg border-slate-300 text-sm" />
                            <input v-model="bannerForm.subtitle" type="text" placeholder="Subtitle" class="rounded-lg border-slate-300 text-sm" />
                            <input v-model="bannerForm.link_url" type="text" placeholder="Link URL (optional)" class="rounded-lg border-slate-300 text-sm" />
                            <select v-model="bannerForm.position" class="rounded-lg border-slate-300 text-sm">
                                <option value="hero">Hero</option>
                                <option value="promo">Promo</option>
                                <option value="category">Category</option>
                            </select>
                            <input v-model="bannerForm.sort_order" type="number" min="0" placeholder="Sort Order" class="rounded-lg border-slate-300 text-sm" />
                            <input v-model="bannerForm.image" type="text" placeholder="Or paste Image URL" :disabled="Boolean(bannerForm.image_file)" class="rounded-lg border-slate-300 text-sm disabled:bg-slate-100" />
                        </div>
                        <label v-if="editingBannerId" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                            <input v-model="bannerForm.is_active" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                            <span>Active (visible on storefront)</span>
                        </label>
                        <div class="flex items-center gap-3 pt-1">
                            <div class="w-24 h-12 rounded-lg border border-slate-200 bg-slate-50 flex items-center justify-center overflow-hidden shrink-0">
                                <img v-if="bannerPreview" :src="bannerPreview" alt="Preview" class="w-full h-full object-cover" />
                                <span v-else class="text-[10px] text-slate-400">No img</span>
                            </div>
                            <label class="cursor-pointer px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-indigo-50 text-xs font-semibold text-slate-700 border border-slate-200">
                                <span>Upload Image (WebP)</span>
                                <input type="file" accept="image/*" class="hidden" @change="handleBannerImage" />
                            </label>
                            <button v-if="bannerPreview" type="button" @click="removeBannerImage" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-xs font-semibold text-rose-600 hover:bg-rose-50">
                                Remove
                            </button>
                            <span v-if="bannerForm.errors.image_file || bannerForm.errors.image" class="text-[11px] text-rose-600">
                                {{ bannerForm.errors.image_file || bannerForm.errors.image }}
                            </span>
                        </div>
                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                            <button type="button" @click="cancelEditBanner" class="rounded-lg border border-slate-300 text-slate-600 text-xs font-bold px-4 py-2 hover:bg-slate-50">Cancel</button>
                            <button type="submit" :disabled="bannerForm.processing" class="rounded-lg bg-indigo-600 text-white text-xs font-bold px-5 py-2 hover:bg-indigo-700">{{ editingBannerId ? 'Update Banner' : 'Add Banner' }}</button>
                        </div>
                    </form>
                </Modal>

                <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-bold text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Title</th>
                                <th class="px-4 py-3 text-left">Position</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Image</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="b in banners" :key="b.id">
                                <td class="px-4 py-3 font-semibold">{{ b.title }}</td>
                                <td class="px-4 py-3 uppercase text-xs font-bold text-slate-500">{{ b.position }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold uppercase" :class="b.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'">
                                        {{ b.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <img
                                        :src="b.image?.startsWith('http') || b.image?.startsWith('/') ? b.image : `/storage/${b.image}`"
                                        :alt="b.title"
                                        class="w-20 h-10 object-cover rounded-lg border border-slate-200 bg-slate-50"
                                    />
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <ActionDropdown>
                                        <div class="p-1 space-y-0.5 text-left">
                                            <button type="button" @click="startEditBanner(b)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg">
                                                <span>Edit Banner</span>
                                            </button>
                                            <button type="button" @click="deleteBanner(b.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                                <span>Delete Banner</span>
                                            </button>
                                        </div>
                                    </ActionDropdown>
                                </td>
                            </tr>
                            <tr v-if="!banners.length"><td colspan="5" class="px-4 py-6 text-center text-slate-400">No banners yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Coupons Tab -->
            <div v-if="activeTab === 'coupons'" class="space-y-4">
                <div class="flex justify-end">
                    <button type="button" @click="openAddCoupon" class="rounded-xl bg-indigo-600 text-white text-xs font-bold px-4 py-2 hover:bg-indigo-700">+ Create Coupon</button>
                </div>

                <Modal :show="isCouponModalOpen" @close="cancelEditCoupon" max-width="xl">
                    <form @submit.prevent="submitCoupon" class="p-6 space-y-4">
                        <h2 class="text-base font-extrabold text-slate-900">{{ editingCouponId ? 'Edit Coupon' : 'Create Coupon' }}</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <input v-model="couponForm.code" type="text" placeholder="Code (e.g. SAVE10) *" required class="rounded-lg border-slate-300 text-sm uppercase" />
                            <select v-model="couponForm.type" class="rounded-lg border-slate-300 text-sm">
                                <option value="percent">Percent (%)</option>
                                <option value="fixed">Fixed Amount</option>
                            </select>
                            <input v-model="couponForm.value" type="number" step="0.01" placeholder="Value *" required class="rounded-lg border-slate-300 text-sm" />
                            <input v-model="couponForm.min_order_amount" type="number" step="0.01" placeholder="Min Order Amount" class="rounded-lg border-slate-300 text-sm" />
                            <input v-model="couponForm.max_uses" type="number" placeholder="Max Uses (optional)" class="rounded-lg border-slate-300 text-sm" />
                            <input v-model="couponForm.expires_at" type="date" class="rounded-lg border-slate-300 text-sm" />
                        </div>
                        <label v-if="editingCouponId" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                            <input v-model="couponForm.is_active" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                            <span>Active (usable at checkout)</span>
                        </label>
                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                            <button type="button" @click="cancelEditCoupon" class="rounded-lg border border-slate-300 text-slate-600 text-xs font-bold px-4 py-2 hover:bg-slate-50">Cancel</button>
                            <button type="submit" :disabled="couponForm.processing" class="rounded-lg bg-indigo-600 text-white text-xs font-bold px-4 py-2 hover:bg-indigo-700">{{ editingCouponId ? 'Update Coupon' : 'Create Coupon' }}</button>
                        </div>
                    </form>
                </Modal>

                <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-bold text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Code</th>
                                <th class="px-4 py-3 text-left">Discount</th>
                                <th class="px-4 py-3 text-left">Min Order</th>
                                <th class="px-4 py-3 text-left">Used</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="c in coupons" :key="c.id">
                                <td class="px-4 py-3 font-mono font-bold">{{ c.code }}</td>
                                <td class="px-4 py-3">{{ c.value }}{{ c.type === 'percent' ? '%' : ' BDT' }}</td>
                                <td class="px-4 py-3">{{ c.min_order_amount }}</td>
                                <td class="px-4 py-3">{{ c.used_count }} / {{ c.max_uses ?? '∞' }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold uppercase" :class="c.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'">
                                        {{ c.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <ActionDropdown>
                                        <div class="p-1 space-y-0.5 text-left">
                                            <button type="button" @click="startEditCoupon(c)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg">
                                                <span>Edit Coupon</span>
                                            </button>
                                            <button type="button" @click="deleteCoupon(c.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                                <span>Delete Coupon</span>
                                            </button>
                                        </div>
                                    </ActionDropdown>
                                </td>
                            </tr>
                            <tr v-if="!coupons.length"><td colspan="6" class="px-4 py-6 text-center text-slate-400">No coupons yet.</td></tr>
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

            <!-- Messages Tab -->
            <div v-if="activeTab === 'messages'" class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs font-bold text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Sender</th>
                            <th class="px-4 py-3 text-left">Subject &amp; Message</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="m in messages" :key="m.id">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ m.name }}</div>
                                <a :href="`mailto:${m.email}`" class="text-xs text-indigo-600 hover:underline">{{ m.email }}</a>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800">{{ m.subject }}</div>
                                <p v-if="m.message" class="text-xs text-slate-500 mt-0.5 whitespace-pre-line">{{ m.message }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="px-2 py-0.5 rounded-full text-[11px] font-bold uppercase"
                                    :class="m.status === 'new' ? 'bg-indigo-100 text-indigo-700' : (m.status === 'replied' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600')"
                                >
                                    {{ m.status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <ActionDropdown>
                                    <div class="p-1 space-y-0.5 text-left">
                                        <button type="button" @click="updateMessageStatus(m.id, 'read')" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg">
                                            <span>Mark as Read</span>
                                        </button>
                                        <button type="button" @click="updateMessageStatus(m.id, 'replied')" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 rounded-lg">
                                            <span>Mark as Replied</span>
                                        </button>
                                        <a :href="`mailto:${m.email}?subject=${encodeURIComponent('Re: ' + m.subject)}`" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-indigo-50 rounded-lg">
                                            <span>Reply via Email</span>
                                        </a>
                                        <button type="button" @click="deleteMessage(m.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                            <span>Delete</span>
                                        </button>
                                    </div>
                                </ActionDropdown>
                            </td>
                        </tr>
                        <tr v-if="!messages?.length"><td colspan="4" class="px-4 py-6 text-center text-slate-400">No contact messages yet.</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Reviews Tab -->
            <div v-if="activeTab === 'reviews'" class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs font-bold text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Product</th>
                            <th class="px-4 py-3 text-left">Reviewer</th>
                            <th class="px-4 py-3 text-left">Rating</th>
                            <th class="px-4 py-3 text-left">Comment</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="r in reviews" :key="r.id">
                            <td class="px-4 py-3 font-semibold text-slate-900">{{ r.product?.name || `#${r.product_id}` }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ r.reviewer_name }}</div>
                                <div v-if="r.reviewer_email" class="text-xs text-slate-500">{{ r.reviewer_email }}</div>
                            </td>
                            <td class="px-4 py-3 font-bold text-amber-600">{{ r.rating }} / 5</td>
                            <td class="px-4 py-3 text-xs text-slate-600 max-w-md whitespace-pre-line">{{ r.comment || '—' }}</td>
                            <td class="px-4 py-3">
                                <span
                                    class="px-2 py-0.5 rounded-full text-[11px] font-bold uppercase"
                                    :class="r.is_approved ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'"
                                >
                                    {{ r.is_approved ? 'Approved' : 'Pending' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <ActionDropdown>
                                    <div class="p-1 space-y-0.5 text-left">
                                        <button type="button" @click="toggleReview(r.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 rounded-lg">
                                            <span>{{ r.is_approved ? 'Hide Review' : 'Approve Review' }}</span>
                                        </button>
                                        <button type="button" @click="deleteReview(r.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                            <span>Delete Review</span>
                                        </button>
                                    </div>
                                </ActionDropdown>
                            </td>
                        </tr>
                        <tr v-if="!reviews?.length"><td colspan="6" class="px-4 py-6 text-center text-slate-400">No product reviews yet.</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Storefront Pages Tab -->
            <form v-if="activeTab === 'pages'" @submit.prevent="submitPages" class="bg-white rounded-xl border border-slate-200 p-6 space-y-5">
                <div>
                    <h2 class="text-sm font-extrabold uppercase text-slate-800 mb-3">Logo &amp; Favicon</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-5">
                        <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50/50">
                            <div class="w-16 h-12 rounded-lg border border-slate-200 bg-white flex items-center justify-center overflow-hidden shrink-0">
                                <img v-if="logoPreview" :src="logoPreview" alt="Logo" class="w-full h-full object-contain" />
                                <span v-else class="text-[10px] text-slate-400">No logo</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="cursor-pointer px-3 py-1.5 rounded-lg bg-white hover:bg-indigo-50 text-xs font-semibold text-slate-700 border border-slate-200">
                                    <span>Upload Logo</span>
                                    <input type="file" accept="image/*" class="hidden" @change="handleLogoChange" />
                                </label>
                                <button v-if="logoPreview" type="button" @click="removeLogo" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-xs font-semibold text-rose-600 hover:bg-rose-50">Remove</button>
                            </div>
                        </div>
                        <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50/50">
                            <div class="w-12 h-12 rounded-lg border border-slate-200 bg-white flex items-center justify-center overflow-hidden shrink-0">
                                <img v-if="faviconPreview" :src="faviconPreview" alt="Favicon" class="w-full h-full object-contain" />
                                <span v-else class="text-[10px] text-slate-400">Icon</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="cursor-pointer px-3 py-1.5 rounded-lg bg-white hover:bg-indigo-50 text-xs font-semibold text-slate-700 border border-slate-200">
                                    <span>Upload Favicon</span>
                                    <input type="file" accept="image/*" class="hidden" @change="handleFaviconChange" />
                                </label>
                                <button v-if="faviconPreview" type="button" @click="removeFavicon" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-xs font-semibold text-rose-600 hover:bg-rose-50">Remove</button>
                            </div>
                        </div>
                    </div>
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
