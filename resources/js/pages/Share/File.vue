<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Download, FileArchive, Image as ImageIcon, Loader2, AlertTriangle } from 'lucide-vue-next';
import { ago, bytes } from '@/lib/format';

const props = defineProps({ share: Object });

const heading = computed(() => props.share.title || props.share.name);
const left = ref(props.share.downloads_left);
const leftLabel = computed(() => (left.value === null ? null : left.value === 0 ? 'No downloads left' : `${left.value} download${left.value === 1 ? '' : 's'} left`));

// A photo is fetched once and reused for the preview and the save button, so one visit uses one download.
const photoUrl = ref(null);
const loaded = ref(0);
const failed = ref(null);

const loadPhoto = async () => {
    try {
        const response = await fetch(props.share.file_url, { credentials: 'same-origin' });
        if (!response.ok) {
            failed.value = response.status === 410 ? 'This link has reached its download limit or expired.' : 'The photo could not be loaded. Refresh to try again.';
            return;
        }
        if (left.value !== null) left.value = Math.max(0, left.value - 1);

        const type = response.headers.get('Content-Type') ?? 'application/octet-stream';
        const reader = response.body.getReader();
        const parts = [];
        for (;;) {
            const { done, value } = await reader.read();
            if (done) break;
            parts.push(value);
            loaded.value += value.length;
        }
        photoUrl.value = URL.createObjectURL(new Blob(parts, { type }));
    } catch {
        failed.value = 'The photo could not be loaded. Check your connection and refresh.';
    }
};

onMounted(() => props.share.photo && loadPhoto());
onBeforeUnmount(() => photoUrl.value && URL.revokeObjectURL(photoUrl.value));

const used = () => {
    if (left.value !== null) left.value = Math.max(0, left.value - 1);
};
</script>

<template>
    <Head :title="heading">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <!-- Photo -->
    <div v-if="share.photo" class="wrap flex flex-1 flex-col py-6">
        <div class="flex flex-1 flex-col overflow-hidden rounded-[1.5rem] bg-surface shadow-[inset_0_0_0_1px_var(--line-2)]">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line px-5 py-4">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-white/5"><ImageIcon :size="16" /></span>
                    <div class="min-w-0">
                        <h1 class="truncate font-display font-medium tracking-tight">{{ heading }}</h1>
                        <p class="mono">{{ bytes(share.size) }} · {{ ago(share.created_at) }}<template v-if="share.expires_at"> · expires {{ ago(share.expires_at) }}</template></p>
                    </div>
                </div>
                <a v-if="photoUrl" :href="photoUrl" :download="share.name" class="btn btn-primary btn-sm"><Download :size="15" /> Download</a>
            </div>
            <div class="grid flex-1 place-items-center bg-bg-2 p-4" aria-live="polite">
                <img v-if="photoUrl" :src="photoUrl" :alt="heading" class="max-h-[78svh] w-auto max-w-full rounded-xl object-contain" />
                <p v-else-if="failed" class="flex max-w-sm items-center gap-3 text-sm text-text-2"><AlertTriangle :size="18" class="shrink-0 text-amber-300" /> {{ failed }}</p>
                <p v-else class="flex items-center gap-3 py-24 text-sm text-muted"><Loader2 :size="18" class="animate-spin text-accent-hot" /> Loading photo… {{ Math.min(100, Math.round((loaded / share.size) * 100)) }}%</p>
            </div>
        </div>
        <p class="mt-4 text-center text-xs text-faint"><template v-if="leftLabel">{{ leftLabel }} · </template>Shared privately via SiedeStudios</p>
    </div>

    <!-- Any other file -->
    <div v-else class="flex flex-1 items-center justify-center px-5 py-16">
        <div class="card w-full max-w-md p-8 text-center">
            <span class="mx-auto grid size-14 place-items-center rounded-2xl text-white shadow-[0_14px_40px_-12px_var(--accent)]" style="background: var(--gradient)"><FileArchive :size="22" /></span>
            <h1 class="heading mt-6 break-words text-2xl">{{ heading }}</h1>
            <p v-if="share.title" class="mt-1 break-all font-mono text-sm text-text-2">{{ share.name }}</p>
            <p class="mono mt-3">{{ bytes(share.size) }} · {{ ago(share.created_at) }}<template v-if="share.expires_at"> · expires {{ ago(share.expires_at) }}</template></p>
            <a v-if="left !== 0" :href="`${share.file_url}?download=1`" class="btn btn-primary mt-7 w-full" @click="used"><Download :size="16" /> Download</a>
            <p v-else class="mt-7 flex items-center justify-center gap-2 text-sm text-text-2"><AlertTriangle :size="16" class="text-amber-300" /> This link has no downloads left.</p>
            <p class="mt-4 text-xs text-faint"><template v-if="leftLabel && left !== 0">{{ leftLabel }} · </template>Shared privately via SiedeStudios</p>
        </div>
    </div>
</template>
