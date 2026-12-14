<script setup>
import { ref } from 'vue';
import { UploadCloud, FileArchive, Image as ImageIcon, X, Check, Loader2 } from 'lucide-vue-next';
import { bytes } from '@/lib/format';

defineProps({ queue: Array, sending: Boolean, hint: String, multiple: { type: Boolean, default: true } });
const emit = defineEmits(['add', 'remove']);

const over = ref(false);
const picker = ref(null);
const looksLikePhoto = (file) => /^image\/(jpeg|png|gif|webp|avif)$/.test(file.type);
const add = (files) => {
    emit('add', files);
    if (picker.value) picker.value.value = '';
};
</script>

<template>
    <div class="flex flex-col gap-4">
        <label
            class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border border-dashed px-6 py-12 text-center text-sm transition-colors focus-within:border-accent"
            :class="over ? 'border-accent bg-accent/5' : 'border-line-2 hover:border-white/25 hover:bg-white/[0.02]'"
            @dragover.prevent="over = true"
            @dragleave.prevent="over = false"
            @drop.prevent="over = false; !sending && add($event.dataTransfer.files)"
        >
            <UploadCloud :size="26" class="text-muted" />
            <span class="text-base"><span class="font-medium text-text">Choose {{ multiple ? 'files' : 'a file' }}</span> <span class="text-muted">or drop {{ multiple ? 'them' : 'it' }} here</span></span>
            <span v-if="hint" class="text-xs text-faint">{{ hint }}</span>
            <input ref="picker" type="file" :multiple="multiple" class="sr-only" :disabled="sending" @change="add($event.target.files)" />
        </label>

        <ul v-if="queue.length" class="divide-y divide-line rounded-2xl bg-white/[0.02] shadow-[inset_0_0_0_1px_var(--line-2)]">
            <li v-for="item in queue" :key="item.key" class="flex items-center gap-3 p-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white/5 text-muted"><component :is="looksLikePhoto(item.file) ? ImageIcon : FileArchive" :size="18" /></span>
                <div class="min-w-0 flex-1 text-left">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="truncate font-medium">{{ item.file.name }}</span>
                        <span class="mono shrink-0">{{ item.state === 'sending' ? `${bytes(item.sent)} of ${bytes(item.file.size)}` : bytes(item.file.size) }}</span>
                    </div>
                    <div v-if="item.state === 'sending' || item.state === 'done'" class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/10" role="progressbar" :aria-label="`Uploading ${item.file.name}`" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="Math.round((item.sent / item.file.size) * 100)">
                        <div class="h-full rounded-full transition-[width] duration-200" :style="{ width: `${(item.sent / item.file.size) * 100}%`, background: 'var(--gradient)' }"></div>
                    </div>
                    <p v-if="item.error" class="field-error mt-1" role="alert">{{ item.error }}</p>
                </div>
                <Check v-if="item.state === 'done'" :size="18" class="shrink-0 text-emerald-300" aria-label="Uploaded" />
                <Loader2 v-else-if="item.state === 'sending'" :size="18" class="shrink-0 animate-spin text-accent-hot" />
                <button v-else type="button" class="grid size-9 shrink-0 place-items-center rounded-lg text-muted hover:bg-white/5 hover:text-text" :aria-label="`Remove ${item.file.name}`" :disabled="sending" @click="emit('remove', item)"><X :size="16" /></button>
            </li>
        </ul>
    </div>
</template>
