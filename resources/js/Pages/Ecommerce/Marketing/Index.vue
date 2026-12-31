<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Image as ImageIcon, Tag, Zap, Mail, MessageSquare, Star, FileText } from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import ActionDropdown from '@/Components/ActionDropdown.vue';
import Modal from '@/Components/Modal.vue';

const props = defineProps({
    banners: Array,
    coupons: Array,
    subscribers: Array,
    messages: Array,
    reviews: Array,
    flashSales: Array,
    couponOptions: Object,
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
    per_customer_limit: '',
    first_order_only: false,
    free_shipping: false,
    applicable_product_ids: [],
    applicable_category_ids: [],
    applicable_brand_ids: [],
    starts_at: '',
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
    couponForm.per_customer_limit = c.per_customer_limit ?? '';
    couponForm.first_order_only = Boolean(c.first_order_only);
    couponForm.free_shipping = Boolean(c.free_shipping);
    couponForm.applicable_product_ids = Array.isArray(c.applicable_product_ids) ? c.applicable_product_ids.map(Number) : [];
    couponForm.applicable_category_ids = Array.isArray(c.applicable_category_ids) ? c.applicable_category_ids.map(Number) : [];
    couponForm.applicable_brand_ids = Array.isArray(c.applicable_brand_ids) ? c.applicable_brand_ids.map(Number) : [];
    couponForm.starts_at = c.starts_at ? String(c.starts_at).slice(0, 10) : '';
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

// Flash Sales
const isFlashModalOpen = ref(false);
const editingFlashId = ref(null);
const flashBannerPreview = ref(null);
const flashForm = useForm({
    title: '',
    slug: '',
    starts_at: '',
    ends_at: '',
    priority: 0,
    is_active: true,
    banner_file: null,
    remove_banner: false,
    items: [],
});

const toLocalDatetimeInput = (val) => (val ? String(val).slice(0, 16) : '');

const flashStatus = (fs) => {
    if (!fs.is_active) return { label: 'Inactive', cls: 'bg-slate-100 text-slate-500' };
    const now = Date.now();
    const start = new Date(fs.starts_at).getTime();
    const end = new Date(fs.ends_at).getTime();
    if (now < start) return { label: 'Scheduled', cls: 'bg-amber-100 text-amber-700' };
    if (now > end) return { label: 'Ended', cls: 'bg-rose-100 text-rose-700' };
    return { label: 'Live', cls: 'bg-emerald-100 text-emerald-700' };
};

const addFlashItemRow = () => {
    flashForm.items.push({ product_id: '', discount_type: 'percent', discount_value: 10, max_qty: '', sold_qty: 0 });
};
const removeFlashItemRow = (idx) => {
    flashForm.items.splice(idx, 1);
};
const handleFlashBannerChange = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    flashForm.banner_file = file;
    flashForm.remove_banner = false;
    flashBannerPreview.value = URL.createObjectURL(file);
    e.target.value = '';
};
const removeFlashBanner = () => {
    flashForm.banner_file = null;
    flashForm.remove_banner = true;
    flashBannerPreview.value = null;
};
const openAddFlash = () => {
    cancelEditFlash();
    addFlashItemRow();
    isFlashModalOpen.value = true;
};
const startEditFlash = (fs) => {
    editingFlashId.value = fs.id;
    flashForm.title = fs.title || '';
    flashForm.slug = fs.slug || '';
    flashForm.starts_at = toLocalDatetimeInput(fs.starts_at);
    flashForm.ends_at = toLocalDatetimeInput(fs.ends_at);
    flashForm.priority = fs.priority ?? 0;
    flashForm.is_active = fs.is_active !== false;
    flashForm.banner_file = null;
    flashForm.remove_banner = false;
    flashForm.items = (fs.items || []).map((i) => ({
        product_id: i.product_id,
        discount_type: i.discount_type || 'percent',
        discount_value: Number(i.discount_value ?? 0),
        max_qty: i.max_qty ?? '',
        sold_qty: Number(i.sold_qty ?? 0),
    }));
    flashBannerPreview.value = fs.banner_image_url || null;
    isFlashModalOpen.value = true;
};
const cancelEditFlash = () => {
    editingFlashId.value = null;
    isFlashModalOpen.value = false;
    flashForm.reset();
    flashForm.items = [];
    flashBannerPreview.value = null;
};
const submitFlash = () => {
    const url = editingFlashId.value
        ? route('ecommerce.marketing.flash-sales.update', editingFlashId.value)
        : route('ecommerce.marketing.flash-sales.store');
    flashForm.transform((data) => ({ ...data, items: JSON.stringify(data.items) }))
        .post(url, {
            preserveScroll: true,
            onSuccess: () => cancelEditFlash(),
        });
};
const deleteFlash = (id) => router.delete(route('ecommerce.marketing.flash-sales.destroy', id), { preserveScroll: true });
</script>

<template>
    <AppLayout>
        <Head title="Storefront Marketing" />
        <template #header>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Storefront Marketing</h1>
        </template>

        <div class="space-y-6">
            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2">
                <button @click="activeTab = 'banners'" class="px-4 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5" :class="activeTab === 'banners' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'"><ImageIcon class="w-3.5 h-3.5" /><span>Banners</span></button>
                <button @click="activeTab = 'coupons'" class="px-4 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5" :class="activeTab === 'coupons' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'"><Tag class="w-3.5 h-3.5" /><span>Coupons</span></button>
                <button @click="activeTab = 'flash_sales'" class="px-4 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5" :class="activeTab === 'flash_sales' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'"><Zap class="w-3.5 h-3.5" /><span>Flash Sales ({{ flashSales?.length || 0 }})</span></button>
                <button @click="activeTab = 'subscribers'" class="px-4 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5" :class="activeTab === 'subscribers' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'"><Mail class="w-3.5 h-3.5" /><span>Newsletter ({{ subscribers.length }})</span></button>
                <button @click="activeTab = 'messages'" class="px-4 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5" :class="activeTab === 'messages' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'"><MessageSquare class="w-3.5 h-3.5" /><span>Messages ({{ messages?.length || 0 }})</span></button>
                <button @click="activeTab = 'reviews'" class="px-4 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5" :class="activeTab === 'reviews' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'"><Star class="w-3.5 h-3.5" /><span>Reviews ({{ reviews?.length || 0 }})</span></button>
                <button @click="activeTab = 'pages'" class="px-4 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5" :class="activeTab === 'pages' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600'"><FileText class="w-3.5 h-3.5" /><span>Storefront Pages</span></button>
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
                            <input v-model="bannerForm.title" type="text" placeholder="Banner Title (optional)" class="rounded-lg border-slate-300 text-sm" />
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
                                <td class="px-4 py-3 font-semibold" :class="{ 'text-slate-400 italic font-normal': !b.title }">{{ b.title || 'Untitled' }}</td>
                                <td class="px-4 py-3 uppercase text-xs font-bold text-slate-500">{{ b.position }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold uppercase" :class="b.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'">
                                        {{ b.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <img
                                        :src="b.image?.startsWith('http') || b.image?.startsWith('/') ? b.image : `/storage/${b.image}`"
                                        :alt="b.title || 'Banner'"
                                        class="w-20 h-10 object-cover rounded-lg border border-slate-200 bg-slate-50"
                                    />
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <ActionDropdown>
                                        <div class="p-1 space-y-0.5 text-left">
                                            <button type="button" @click="startEditBanner(b)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg">
                                                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                                <span>Edit Banner</span>
                                            </button>
                                            <button type="button" @click="deleteBanner(b.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                                <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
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

                <Modal :show="isCouponModalOpen" @close="cancelEditCoupon" max-width="2xl">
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
                            <input v-model="couponForm.max_uses" type="number" min="1" placeholder="Max Total Uses (optional)" class="rounded-lg border-slate-300 text-sm" />
                            <input v-model="couponForm.per_customer_limit" type="number" min="1" placeholder="Per-Customer Limit (optional)" class="rounded-lg border-slate-300 text-sm" />
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Starts At (optional)</label>
                                <input v-model="couponForm.starts_at" type="date" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Expires At (optional)</label>
                                <input v-model="couponForm.expires_at" type="date" class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-4 pt-1">
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                                <input v-model="couponForm.first_order_only" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                                <span>First order only</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                                <input v-model="couponForm.free_shipping" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                                <span>Free shipping</span>
                            </label>
                            <label v-if="editingCouponId" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                                <input v-model="couponForm.is_active" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                                <span>Active</span>
                            </label>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-1">
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Restrict Categories</label>
                                <select v-model="couponForm.applicable_category_ids" multiple size="3" class="w-full rounded-lg border-slate-300 text-xs">
                                    <option v-for="cat in (couponOptions?.categories || [])" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Restrict Brands</label>
                                <select v-model="couponForm.applicable_brand_ids" multiple size="3" class="w-full rounded-lg border-slate-300 text-xs">
                                    <option v-for="b in (couponOptions?.brands || [])" :key="b.id" :value="b.id">{{ b.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Restrict Products</label>
                                <select v-model="couponForm.applicable_product_ids" multiple size="3" class="w-full rounded-lg border-slate-300 text-xs">
                                    <option v-for="p in (couponOptions?.products || [])" :key="p.id" :value="p.id">{{ p.name }}</option>
                                </select>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400">Hold Ctrl/Cmd to select multiple restrictions, or leave empty to apply to the whole store.</p>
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
                                <td class="px-4 py-3">
                                    <div class="font-mono font-bold">{{ c.code }}</div>
                                    <div class="flex flex-wrap gap-1 mt-0.5">
                                        <span v-if="c.free_shipping" class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 text-[9px] font-bold uppercase">Free Ship</span>
                                        <span v-if="c.first_order_only" class="px-1.5 py-0.5 rounded bg-violet-50 text-violet-700 text-[9px] font-bold uppercase">1st Order</span>
                                        <span v-if="c.per_customer_limit" class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[9px] font-bold">Max {{ c.per_customer_limit }}/cust</span>
                                    </div>
                                </td>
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
                                                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                                <span>Edit Coupon</span>
                                            </button>
                                            <button type="button" @click="deleteCoupon(c.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                                <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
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

            <!-- Flash Sales Tab -->
            <div v-if="activeTab === 'flash_sales'" class="space-y-4">
                <div class="flex justify-end">
                    <button type="button" @click="openAddFlash" class="rounded-xl bg-indigo-600 text-white text-xs font-bold px-4 py-2 hover:bg-indigo-700">+ Create Flash Sale</button>
                </div>

                <Modal :show="isFlashModalOpen" @close="cancelEditFlash" max-width="3xl">
                    <form @submit.prevent="submitFlash" class="p-6 space-y-4">
                        <h2 class="text-base font-extrabold text-slate-900">{{ editingFlashId ? 'Edit Flash Sale' : 'Create Flash Sale' }}</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <input v-model="flashForm.title" type="text" placeholder="Campaign Title (e.g. Eid Flash Deal) *" required class="rounded-lg border-slate-300 text-sm" />
                            <input v-model="flashForm.slug" type="text" placeholder="URL Slug (auto-generated if empty)" class="rounded-lg border-slate-300 text-sm font-mono" />
                            <input v-model="flashForm.priority" type="number" min="0" placeholder="Priority (higher wins)" class="rounded-lg border-slate-300 text-sm" />
                            <div class="hidden sm:block"></div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Starts At *</label>
                                <input v-model="flashForm.starts_at" type="datetime-local" required class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Ends At *</label>
                                <input v-model="flashForm.ends_at" type="datetime-local" required class="w-full rounded-lg border-slate-300 text-sm" />
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-4">
                            <div class="flex items-center gap-3">
                                <div class="w-24 h-12 rounded-lg border border-slate-200 bg-slate-50 flex items-center justify-center overflow-hidden shrink-0">
                                    <img v-if="flashBannerPreview" :src="flashBannerPreview" alt="Preview" class="w-full h-full object-cover" />
                                    <span v-else class="text-[10px] text-slate-400">No banner</span>
                                </div>
                                <label class="cursor-pointer px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-indigo-50 text-xs font-semibold text-slate-700 border border-slate-200">
                                    <span>Upload Banner (WebP)</span>
                                    <input type="file" accept="image/*" class="hidden" @change="handleFlashBannerChange" />
                                </label>
                                <button v-if="flashBannerPreview" type="button" @click="removeFlashBanner" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-xs font-semibold text-rose-600 hover:bg-rose-50">Remove</button>
                            </div>
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer ml-auto">
                                <input v-model="flashForm.is_active" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                                <span>Active</span>
                            </label>
                        </div>

                        <div class="border-t border-slate-100 pt-3 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold uppercase text-slate-600">Products in Campaign</span>
                                <button type="button" @click="addFlashItemRow" class="text-xs font-bold text-indigo-600 hover:text-indigo-800">+ Add Product</button>
                            </div>
                            <div v-for="(item, idx) in flashForm.items" :key="idx" class="space-y-1">
                                <div class="grid grid-cols-12 gap-2 items-center">
                                    <select v-model="item.product_id" required class="col-span-5 rounded-lg border-slate-300 text-xs">
                                        <option value="">Select Product...</option>
                                        <option v-for="p in (couponOptions?.products || [])" :key="p.id" :value="p.id">{{ p.name }}</option>
                                    </select>
                                    <select v-model="item.discount_type" class="col-span-2 rounded-lg border-slate-300 text-xs">
                                        <option value="percent">%</option>
                                        <option value="fixed">৳ Off</option>
                                    </select>
                                    <input v-model="item.discount_value" type="number" step="0.01" min="0.01" placeholder="Value" required class="col-span-2 rounded-lg border-slate-300 text-xs" />
                                    <input v-model="item.max_qty" type="number" min="1" placeholder="Max qty" class="col-span-2 rounded-lg border-slate-300 text-xs" />
                                    <button type="button" @click="removeFlashItemRow(idx)" class="col-span-1 text-rose-500 hover:text-rose-700 font-bold text-sm">&times;</button>
                                </div>
                                <div v-if="editingFlashId" class="text-[10px] text-slate-500 pl-1">
                                    Sold: <span class="font-bold text-slate-700">{{ item.sold_qty || 0 }}</span> / {{ item.max_qty ? item.max_qty : '∞' }}
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                            <button type="button" @click="cancelEditFlash" class="rounded-lg border border-slate-300 text-slate-600 text-xs font-bold px-4 py-2 hover:bg-slate-50">Cancel</button>
                            <button type="submit" :disabled="flashForm.processing" class="rounded-lg bg-indigo-600 text-white text-xs font-bold px-5 py-2 hover:bg-indigo-700">{{ editingFlashId ? 'Update Flash Sale' : 'Create Flash Sale' }}</button>
                        </div>
                    </form>
                </Modal>

                <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-xs font-bold text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Campaign</th>
                                <th class="px-4 py-3 text-left">Window</th>
                                <th class="px-4 py-3 text-left">Products</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="fs in (flashSales || [])" :key="fs.id">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2.5">
                                        <img v-if="fs.banner_image_url" :src="fs.banner_image_url" :alt="fs.title" class="w-12 h-8 object-cover rounded border border-slate-200 shrink-0" />
                                        <div>
                                            <div class="font-semibold text-slate-900">{{ fs.title }}</div>
                                            <div class="text-[10px] text-slate-400 font-mono">{{ fs.slug }} &bull; Priority: {{ fs.priority }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    <div>{{ String(fs.starts_at).slice(0, 16).replace('T', ' ') }}</div>
                                    <div class="text-slate-400">to {{ String(fs.ends_at).slice(0, 16).replace('T', ' ') }}</div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <div class="font-semibold text-slate-700">{{ fs.items?.length || 0 }} items</div>
                                    <div class="text-[10px] text-slate-500">
                                        Sold {{ (fs.items || []).reduce((acc, i) => acc + Number(i.sold_qty || 0), 0) }} / {{ (fs.items || []).some(i => !i.max_qty) ? '∞' : (fs.items || []).reduce((acc, i) => acc + Number(i.max_qty || 0), 0) }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold uppercase" :class="flashStatus(fs).cls">
                                        {{ flashStatus(fs).label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <ActionDropdown>
                                        <div class="p-1 space-y-0.5 text-left">
                                            <button type="button" @click="startEditFlash(fs)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 rounded-lg">
                                                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                                <span>Edit Flash Sale</span>
                                            </button>
                                            <button type="button" @click="deleteFlash(fs.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                                <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                <span>Delete Flash Sale</span>
                                            </button>
                                        </div>
                                    </ActionDropdown>
                                </td>
                            </tr>
                            <tr v-if="!flashSales?.length"><td colspan="5" class="px-4 py-6 text-center text-slate-400">No flash sales yet.</td></tr>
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
                                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 19v-8.93a2 2 0 01.89-1.664l7-4.666a2 2 0 012.22 0l7 4.666A2 2 0 0121 10.07V19M3 19a2 2 0 002 2h14a2 2 0 002-2M3 19l6.75-4.5M21 19l-6.75-4.5M3 10l6.75 4.5M21 10l-6.75 4.5" /></svg>
                                            <span>Mark as Read</span>
                                        </button>
                                        <button type="button" @click="updateMessageStatus(m.id, 'replied')" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 rounded-lg">
                                            <svg class="w-4 h-4 text-emerald-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                            <span>Mark as Replied</span>
                                        </button>
                                        <a :href="`mailto:${m.email}?subject=${encodeURIComponent('Re: ' + m.subject)}`" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-indigo-50 rounded-lg">
                                            <svg class="w-4 h-4 text-indigo-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" /></svg>
                                            <span>Reply via Email</span>
                                        </a>
                                        <button type="button" @click="deleteMessage(m.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                            <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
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
                                            <svg class="w-4 h-4 text-emerald-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                            <span>{{ r.is_approved ? 'Hide Review' : 'Approve Review' }}</span>
                                        </button>
                                        <button type="button" @click="deleteReview(r.id)" class="w-full flex items-center gap-2 px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 rounded-lg">
                                            <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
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
