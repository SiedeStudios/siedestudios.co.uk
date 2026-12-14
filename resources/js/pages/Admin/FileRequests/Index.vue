<script setup>
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Plus, FolderDown, Lock, Pencil, Trash2, Link2, Check } from 'lucide-vue-next';
import PageHeader from '@/components/admin/PageHeader.vue';
import Pagination from '@/components/admin/Pagination.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import { confirmVisit } from '@/composables/useConfirm';
import { ago, bytes } from '@/lib/format';

defineProps({ requests: Object, stored_bytes: Number });
const labels = { open: 'Open', closed: 'Closed', expired: 'Expired', full: 'Full' };
const copied = ref(null);
const copy = async (r) => {
    await navigator.clipboard.writeText(r.url);
    copied.value = r.id;
    setTimeout(() => (copied.value = null), 1500);
};
</script>

<template>
    <Head title="File requests" />
    <PageHeader title="File requests" :description="`Private links that let someone send files to you.${stored_bytes ? ` Received files are using ${bytes(stored_bytes)}.` : ''}`" back="/admin/shares">
        <Link href="/admin/file-requests/create" class="btn btn-primary btn-sm"><Plus :size="15" /> New request</Link>
    </PageHeader>

    <div class="card-solid overflow-hidden">
        <ul v-if="requests.data.length" class="divide-y divide-line">
            <li v-for="r in requests.data" :key="r.id" class="flex flex-wrap items-center gap-4 p-4">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white/5 text-muted"><FolderDown :size="18" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <Link :href="`/admin/file-requests/${r.slug}/edit`" class="truncate font-medium hover:text-accent-hot">{{ r.title }}</Link>
                        <Lock v-if="r.protected" :size="13" class="text-amber-300" aria-label="Password protected" />
                    </div>
                    <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-muted">
                        <span class="font-mono">/r/{{ r.slug }}</span>
                        <span :class="r.files ? 'text-text-2' : ''">{{ r.files }} of {{ r.max_files }} files</span>
                        <span v-if="r.bytes">{{ bytes(r.bytes) }}</span>
                        <span :class="r.status === 'open' ? 'text-emerald-300' : 'text-amber-300'">{{ labels[r.status] }}</span>
                        <span>{{ r.status === 'open' && r.expires_at ? `Closes ${ago(r.expires_at)}` : `Created ${ago(r.created_at)}` }}</span>
                    </div>
                </div>
                <button type="button" class="btn btn-glass btn-sm h-8" @click="copy(r)"><component :is="copied === r.id ? Check : Link2" :size="14" /> {{ copied === r.id ? 'Copied' : 'Copy link' }}</button>
                <Link :href="`/admin/file-requests/${r.slug}/edit`" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-white/5 hover:text-text" aria-label="Open"><Pencil :size="16" /></Link>
                <button type="button" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-accent/10 hover:text-accent-hot" aria-label="Delete" @click="confirmVisit(r.files ? `Delete this request and the ${r.files} file${r.files === 1 ? '' : 's'} it received?` : 'Delete this request? The link will stop working.', `/admin/file-requests/${r.slug}`)"><Trash2 :size="16" /></button>
            </li>
        </ul>
        <EmptyState v-else :icon="FolderDown" title="No file requests yet" description="Create a link, send it to someone, and whatever they upload lands here.">
            <Link href="/admin/file-requests/create" class="btn btn-primary btn-sm"><Plus :size="15" /> New request</Link>
        </EmptyState>
    </div>
    <Pagination :paginator="requests" />
</template>
