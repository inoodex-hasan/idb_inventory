<script setup>
const props = defineProps({
    shortDescription: { type: String, default: '' },
    description: { type: String, default: '' },
    offerPercent: { type: [Number, String], default: 0 },
    features: { type: Array, default: () => [] },
    specifications: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
});

const emit = defineEmits([
    'update:shortDescription',
    'update:description',
    'update:offerPercent',
    'update:features',
    'update:specifications',
]);

const addFeature = () => emit('update:features', [...props.features, '']);
const updateFeature = (idx, val) => {
    const next = [...props.features];
    next[idx] = val;
    emit('update:features', next);
};
const removeFeature = (idx) => emit('update:features', props.features.filter((_, i) => i !== idx));

const addSpec = () => emit('update:specifications', [...props.specifications, { label: '', value: '' }]);
const updateSpec = (idx, key, val) => {
    const next = props.specifications.map((s, i) => (i === idx ? { ...s, [key]: val } : s));
    emit('update:specifications', next);
};
const removeSpec = (idx) => emit('update:specifications', props.specifications.filter((_, i) => i !== idx));
</script>

<template>
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 space-y-4">
        <div class="border-b border-slate-100 pb-2.5">
            <h2 class="text-sm font-bold text-slate-900">Description &amp; Storefront Details</h2>
            <p class="text-[11px] text-slate-500">Shown on the e-commerce product page (`gozenith.com.bd`).</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div class="md:col-span-3">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Short Description</label>
                <input
                    :value="shortDescription"
                    type="text"
                    maxlength="1000"
                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                    @input="emit('update:shortDescription', $event.target.value)"
                />
                <p v-if="errors.short_description" class="text-[11px] text-rose-600 mt-0.5">{{ errors.short_description }}</p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Offer / Discount (%)</label>
                <input
                    :value="offerPercent"
                    type="number"
                    min="0"
                    max="100"
                    step="0.01"
                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                    @input="emit('update:offerPercent', $event.target.value)"
                />
                <p v-if="errors.offer_percent" class="text-[11px] text-rose-600 mt-0.5">{{ errors.offer_percent }}</p>
            </div>
        </div>

        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Full Description</label>
            <textarea
                :value="description"
                rows="4"
                class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500"
                @input="emit('update:description', $event.target.value)"
            ></textarea>
            <p v-if="errors.description" class="text-[11px] text-rose-600 mt-0.5">{{ errors.description }}</p>
        </div>

        <!-- Key Features -->
        <div class="space-y-2">
            <div class="flex items-center justify-between">
                <label class="text-xs font-semibold text-slate-700">Key Features</label>
                <button type="button" class="text-xs font-semibold text-indigo-600 hover:text-indigo-700" @click="addFeature">+ Add Feature</button>
            </div>
            <div v-for="(feat, idx) in features" :key="idx" class="flex items-center gap-2">
                <input
                    :value="feat"
                    type="text"
                    class="flex-1 px-3 py-1.5 rounded-xl border border-slate-200 text-xs"
                    @input="updateFeature(idx, $event.target.value)"
                />
                <button type="button" class="px-2.5 py-1.5 rounded-lg text-xs text-rose-600 hover:bg-rose-50" @click="removeFeature(idx)">Remove</button>
            </div>
        </div>

        <!-- Specifications -->
        <div class="space-y-2">
            <div class="flex items-center justify-between">
                <label class="text-xs font-semibold text-slate-700">Specifications</label>
                <button type="button" class="text-xs font-semibold text-indigo-600 hover:text-indigo-700" @click="addSpec">+ Add Spec</button>
            </div>
            <div v-for="(spec, idx) in specifications" :key="idx" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                <input
                    :value="spec.label"
                    type="text"
                    aria-label="Specification label"
                    class="sm:col-span-4 px-3 py-1.5 rounded-xl border border-slate-200 text-xs"
                    @input="updateSpec(idx, 'label', $event.target.value)"
                />
                <input
                    :value="spec.value"
                    type="text"
                    aria-label="Specification value"
                    class="sm:col-span-6 px-3 py-1.5 rounded-xl border border-slate-200 text-xs"
                    @input="updateSpec(idx, 'value', $event.target.value)"
                />
                <button type="button" class="sm:col-span-2 px-2.5 py-1.5 rounded-lg text-xs text-rose-600 hover:bg-rose-50 text-left sm:text-center" @click="removeSpec(idx)">Remove</button>
            </div>
        </div>
    </div>
</template>
