<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CurrencyDisplay from '@/Components/CurrencyDisplay.vue';
import Modal from '@/Components/Modal.vue';
import PerPageSelect from '@/Components/PerPageSelect.vue';

const props = defineProps({
    products: Object,
    filters: Object,
});

const search = ref(props.filters?.search || '');
const filter = ref(props.filters?.filter || '');
const perPage = ref(String(props.filters?.per_page || '15'));

const applyFilters = (f = filter.value) => {
    filter.value = f;
    router.get(route('ecommerce.catalog.index'), {
        filter: f || undefined,
        search: search.value || undefined,
        per_page: perPage.value !== '15' ? perPage.value : undefined,
    }, { preserveState: true, replace: true });
};

const togglePublish = (id) => router.post(route('ecommerce.catalog.toggle-publish', id), {}, { preserveScroll: true });
const toggleFeatured = (id) => router.post(route('ecommerce.catalog.toggle-featured', id), {}, { preserveScroll: true });

const editingProduct = ref(null);
const featuresText = ref('');
const galleryText = ref('');
const specsList = ref([]);

const detailsForm = useForm({
    short_description: '',
    offer_percent: 0,
    features: [],
    specifications: [],
    gallery_images: [],
});

const openStorefrontModal = (p) => {
    editingProduct.value = p;
    detailsForm.short_description = p.short_description || '';
    detailsForm.offer_percent = p.offer_percent || 0;
    featuresText.value = Array.isArray(p.features) ? p.features.join('\n') : '';
    galleryText.value = Array.isArray(p.gallery_images) ? p.gallery_images.join('\n') : '';
    specsList.value = Array.isArray(p.specifications) && p.specifications.length
        ? p.specifications.map((s) => ({ label: s.label || '', value: s.value || '' }))
        : [{ label: '', value: '' }];
};

const closeStorefrontModal = () => {
    editingProduct.value = null;
};

const addSpecRow = () => specsList.value.push({ label: '', value: '' });
const removeSpecRow = (idx) => specsList.value.splice(idx, 1);

const saveStorefrontDetails = () => {
    if (!editingProduct.value) return;
    detailsForm.features = featuresText.value.split('\n').map((s) => s.trim()).filter(Boolean);
    detailsForm.gallery_images = galleryText.value.split('\n').map((s) => s.trim()).filter(Boolean);
    detailsForm.specifications = specsList.value.filter((s) => s.label.trim() && s.value.trim());

    detailsForm.post(route('ecommerce.catalog.update-details', editingProduct.value.id), {
        preserveScroll: true,
        onSuccess: () => closeStorefrontModal(),
    });
};
</script>

<template>
    <AppLayout>
        <Head title="Storefront Catalog" />
        <template #header>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Storefront Catalog</h1>
        </template>

        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="(label, key) in { '': 'All Products', published: 'Published', unpublished: 'Hidden', featured: 'Featured' }"
                        :key="key"
                        @click="applyFilters(key)"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition"
                        :class="filter === key ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'"
                    >
                        {{ label }}
                    </button>
                </div>
                <form @submit.prevent="applyFilters(filter)" class="flex gap-2">
                    <input v-model="search" type="text" placeholder="Search product / SKU..." class="rounded-xl border-slate-300 text-xs sm:text-sm" />
                    <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">Search</button>
                </form>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-x-auto">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Price</th>
                            <th class="px-4 py-3">Storefront</th>
                            <th class="px-4 py-3">Featured</th>
                            <th class="px-4 py-3 text-right">Edit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="p in products.data" :key="p.id" class="hover:bg-slate-50/50">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ p.name }}</div>
                                <div class="text-xs font-mono text-slate-400">{{ p.sku }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ p.category?.name || '—' }}</td>
                            <td class="px-4 py-3 font-bold"><CurrencyDisplay :amount="p.selling_price ?? p.unit_price" /></td>
                            <td class="px-4 py-3">
                                <button
                                    @click="togglePublish(p.id)"
                                    class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                                    :class="p.is_published ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'"
                                >
                                    {{ p.is_published ? 'Published' : 'Hidden' }}
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <button
                                    @click="toggleFeatured(p.id)"
                                    class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                                    :class="p.featured ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-500'"
                                >
                                    {{ p.featured ? 'Featured' : 'Standard' }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-right space-x-3">
                                <button @click="openStorefrontModal(p)" class="text-xs font-bold text-emerald-600 hover:underline">Storefront</button>
                                <Link :href="route('products.edit', p.id)" class="text-xs font-bold text-indigo-600 hover:underline">Edit &amp; Images</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="products.total > 0" class="px-4 py-3 bg-white border border-slate-200/80 rounded-2xl flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
                <div class="flex items-center gap-3">
                    <PerPageSelect v-model="perPage" @change="applyFilters(filter)" />
                    <span>Showing {{ products.from || 0 }} to {{ products.to || 0 }} of {{ products.total }} products</span>
                </div>
                <div v-if="products.links && products.links.length > 3" class="flex items-center gap-1">
                    <Link
                        v-for="(link, i) in products.links"
                        :key="i"
                        :href="link.url || '#'"
                        v-html="link.label"
                        class="px-2.5 py-1 rounded-lg font-semibold transition"
                        :class="link.active ? 'bg-indigo-600 text-white' : (link.url ? 'text-slate-600 hover:bg-slate-200' : 'text-slate-300 cursor-not-allowed')"
                    />
                </div>
            </div>
        </div>

        <Modal :show="!!editingProduct" @close="closeStorefrontModal" max-width="2xl">
            <form @submit.prevent="saveStorefrontDetails" class="p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                    <h2 class="text-lg font-bold text-slate-900">
                        Storefront Details — {{ editingProduct?.name }}
                    </h2>
                    <button type="button" @click="closeStorefrontModal" class="text-slate-400 hover:text-slate-600 text-sm font-bold">✕</button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1">Short Description</label>
                        <input v-model="detailsForm.short_description" type="text" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Brief summary shown on product cards" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Offer / Discount (%)</label>
                        <input v-model="detailsForm.offer_percent" type="number" min="0" max="100" step="0.01" class="w-full rounded-lg border-slate-300 text-sm" />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Key Features (one per line)</label>
                    <textarea v-model="featuresText" rows="3" class="w-full rounded-lg border-slate-300 text-sm" placeholder="UHD 4K video at 30 fps&#10;USB-C plug-and-play"></textarea>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-bold text-slate-700">Specifications</label>
                        <button type="button" @click="addSpecRow" class="text-xs font-bold text-indigo-600 hover:underline">+ Add Row</button>
                    </div>
                    <div class="space-y-2 max-h-40 overflow-y-auto pr-1">
                        <div v-for="(spec, idx) in specsList" :key="idx" class="flex items-center gap-2">
                            <input v-model="spec.label" type="text" placeholder="Label (e.g. Sensor)" class="w-1/2 rounded-lg border-slate-300 text-sm" />
                            <input v-model="spec.value" type="text" placeholder="Value (e.g. Sony 4K)" class="w-1/2 rounded-lg border-slate-300 text-sm" />
                            <button type="button" @click="removeSpecRow(idx)" class="text-rose-500 hover:text-rose-700 text-xs font-bold px-1">✕</button>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Gallery Image URLs (one per line)</label>
                    <textarea v-model="galleryText" rows="2" class="w-full rounded-lg border-slate-300 text-sm font-mono" placeholder="/storage/products/img-1.webp"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                    <button type="button" @click="closeStorefrontModal" class="px-4 py-2 rounded-lg text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200">Cancel</button>
                    <button type="submit" :disabled="detailsForm.processing" class="px-4 py-2 rounded-lg text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50">
                        {{ detailsForm.processing ? 'Saving...' : 'Save Storefront Details' }}
                    </button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
