<script setup>
defineProps({
    modelValue: {
        type: [Number, String],
        default: 15,
    },
    options: {
        type: Array,
        default: () => [
            { value: '15', label: '15' },
            { value: '50', label: '50' },
            { value: '100', label: '100' },
            { value: '200', label: '200' },
            { value: '500', label: '500' },
            { value: 'all', label: 'All' },
        ],
    },
});

const emit = defineEmits(['update:modelValue', 'change']);

function onChange(event) {
    const val = event.target.value;
    emit('update:modelValue', val);
    emit('change', val);
}
</script>

<template>
    <div class="inline-flex items-center gap-1.5 text-xs text-slate-600 shrink-0">
        <span class="font-medium text-slate-500">Show</span>
        <select
            :value="String(modelValue || 15)"
            @change="onChange"
            class="py-1.5 pl-2.5 pr-7 rounded-xl border border-slate-200 text-xs font-semibold bg-white text-slate-700 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-200 cursor-pointer"
        >
            <option v-for="opt in options" :key="opt.value" :value="opt.value">
                {{ opt.label }}
            </option>
        </select>
    </div>
</template>
