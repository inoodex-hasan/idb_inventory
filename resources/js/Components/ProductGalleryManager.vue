<script setup>
import { computed } from 'vue';

const props = defineProps({
    existing: { type: Array, default: () => [] }, // [{ path, url }]
    newFiles: { type: Array, default: () => [] }, // [{ file, url }]
    defaultKey: { type: String, default: '' },    // existing path or 'new:<index>'
    error: { type: String, default: '' },
});

const emit = defineEmits(['update:existing', 'update:newFiles', 'update:defaultKey']);

const items = computed(() => [
    ...props.existing.map((item) => ({ key: item.path, url: item.url, isNew: false, path: item.path })),
    ...props.newFiles.map((item, idx) => ({ key: `new:${idx}`, url: item.url, isNew: true, idx })),
]);

function onFilesSelected(e) {
    const files = Array.from(e.target.files || []);
    if (!files.length) return;
    const added = files.map((file) => ({ file, url: URL.createObjectURL(file) }));
    const next = [...props.newFiles, ...added];
    emit('update:newFiles', next);

    if (!props.defaultKey) {
        emit('update:defaultKey', `new:${props.newFiles.length}`);
    }
    e.target.value = '';
}

function setDefault(key) {
    emit('update:defaultKey', key);
}

function removeItem(item) {
    if (item.isNew) {
        const nextNew = props.newFiles.filter((_, i) => i !== item.idx);
        emit('update:newFiles', nextNew);
        if (props.defaultKey === item.key) {
            if (props.existing.length > 0) {
                emit('update:defaultKey', props.existing[0].path);
            } else if (nextNew.length > 0) {
                emit('update:defaultKey', 'new:0');
            } else {
                emit('update:defaultKey', '');
            }
        } else if (props.defaultKey.startsWith('new:')) {
            const curIdx = Number(props.defaultKey.slice(4));
            if (curIdx > item.idx) {
                emit('update:defaultKey', `new:${curIdx - 1}`);
            }
        }
    } else {
        const nextExisting = props.existing.filter((e) => e.path !== item.path);
        emit('update:existing', nextExisting);
        if (props.defaultKey === item.key) {
            if (nextExisting.length > 0) {
                emit('update:defaultKey', nextExisting[0].path);
            } else if (props.newFiles.length > 0) {
                emit('update:defaultKey', 'new:0');
            } else {
                emit('update:defaultKey', '');
            }
        }
    }
}
</script>

<template>
    <div class="space-y-2.5">
        <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex cursor-pointer items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-indigo-50 text-xs font-semibold text-slate-700 hover:text-indigo-700 transition border border-slate-200">
                <span>+ Add Images (Multiple)</span>
                <input type="file" accept="image/*" multiple class="hidden" @change="onFilesSelected" />
            </label>
            <span class="text-[11px] text-slate-400">Auto-converted to WebP · Click a thumbnail to set Default</span>
        </div>

        <div v-if="items.length" class="flex flex-wrap gap-2.5">
            <div
                v-for="item in items"
                :key="item.key"
                class="relative w-20 h-20 rounded-xl overflow-hidden border-2 transition group"
                :class="defaultKey === item.key ? 'border-emerald-500 ring-2 ring-emerald-200' : 'border-slate-200 hover:border-indigo-400'"
            >
                <img :src="item.url" alt="" class="w-full h-full object-cover cursor-pointer" @click="setDefault(item.key)" />
                <span
                    v-if="defaultKey === item.key"
                    class="absolute bottom-0 inset-x-0 bg-emerald-600/90 text-white text-[9px] font-bold uppercase text-center py-0.5"
                >
                    Default
                </span>
                <button
                    v-else
                    type="button"
                    class="absolute bottom-0 inset-x-0 bg-slate-900/75 text-white text-[9px] font-semibold text-center py-0.5 opacity-0 group-hover:opacity-100 transition"
                    @click="setDefault(item.key)"
                >
                    Set Default
                </button>
                <button
                    type="button"
                    title="Remove image"
                    class="absolute top-1 right-1 w-5 h-5 rounded-full bg-rose-600 text-white text-[10px] font-bold flex items-center justify-center shadow hover:bg-rose-700"
                    @click="removeItem(item)"
                >
                    ×
                </button>
            </div>
        </div>

        <p v-if="error" class="text-[11px] text-rose-600">{{ error }}</p>
    </div>
</template>
