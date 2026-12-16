<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Save, Loader2, Trash2, Lock, UploadCloud, FileText, FileArchive, Image as ImageIcon, AlertTriangle } from 'lucide-vue-next';
import PageHeader from '@/components/admin/PageHeader.vue';
import Field from '@/components/admin/Field.vue';
import Toggle from '@/components/admin/Toggle.vue';
import CopyField from '@/components/admin/CopyField.vue';
import { confirmVisit } from '@/composables/useConfirm';
import { ago, bytes } from '@/lib/format';
import UploadQueue from '@/components/UploadQueue.vue';
import { useUploadQueue } from '@/composables/useUploadQueue';
import { postJson } from '@/lib/upload';

const props = defineProps({ share: Object, languages: Array, expiries: Object, upload: Object, delete_used_after_days: Number });
const editing = computed(() => !!props.share);
const mode = ref(props.share ? (props.share.type === 'text' ? 'text' : 'file') : new URLSearchParams(window.location.search).get('type') === 'file' ? 'file' : 'text');
const isFile = computed(() => mode.value === 'file');
const isPhoto = computed(() => props.share?.type === 'image');

const form = useForm({
    title: props.share?.title ?? '',
    content: props.share?.content ?? '',
    language: props.share?.language ?? 'plaintext',
    password: '',
    remove_password: false,
    burn_after_read: props.share?.burn_after_read ?? false,
    keep: props.share?.keep ?? false,
    max_downloads: props.share?.max_downloads ?? null,
    expiry: editing.value ? null : 'never',
});
const expiryLabels = { never: 'Never', '1h': '1 hour', '1d': '1 day', '1w': '1 week', '1m': '1 month' };

// Guess the language from a filename-like title.
const guess = () => {
    const ext = form.title.split('.').pop()?.toLowerCase();
    const map = { lua: 'lua', php: 'php', js: 'javascript', ts: 'typescript', json: 'json', html: 'html', css: 'css', scss: 'scss', sql: 'sql', sh: 'bash', py: 'python', yml: 'yaml', yaml: 'yaml', ini: 'ini', cfg: 'ini', md: 'markdown', cs: 'csharp', cpp: 'cpp', xml: 'xml', diff: 'diff' };
    if (map[ext] && form.language === 'plaintext') form.language = map[ext];
};
const tab = (e) => {
    const el = e.target;
    const start = el.selectionStart;
    form.content = `${form.content.slice(0, start)}    ${form.content.slice(el.selectionEnd)}`;
    requestAnimationFrame(() => (el.selectionStart = el.selectionEnd = start + 4));
};

// Files waiting to go up. Each one becomes its own share with its own link.
const { queue, sending, pending, totalBytes, add, remove, send } = useUploadQueue({
    upload: props.upload,
    finalize: (item, uploadId) => postJson('/admin/shares', {
        type: 'file',
        upload_id: uploadId,
        file_name: item.file.name,
        file_size: item.file.size,
        title: queue.value.length === 1 ? form.title : '',
        password: form.password,
        expiry: form.expiry,
        keep: form.keep,
        max_downloads: form.max_downloads || null,
    }),
});

const sendFiles = async () => {
    form.clearErrors();
    const single = queue.value.length === 1;
    const { created, error } = await send();

    for (const field of ['title', 'password', 'expiry', 'max_downloads']) {
        if (error?.errors?.[field]) form.setError(field, error.errors[field][0]);
    }
    if (created.length && !pending.value.length) {
        router.visit(created.length === 1 && single ? created[0].edit_url : '/admin/shares');
    }
};

const submit = () => {
    if (editing.value) {
        return form.put(`/admin/shares/${props.share.slug}`, { preserveScroll: true, onSuccess: () => form.reset('password', 'remove_password') });
    }
    return isFile.value ? sendFiles() : form.post('/admin/shares');
};

const heading = computed(() => {
    if (!editing.value) return isFile.value ? 'Share files' : 'New share';
    return props.share.title || props.share.file?.name || 'Untitled share';
});
const summary = computed(() => {
    if (!editing.value) return isFile.value ? 'Zips, documents, photos — every file gets its own private link.' : 'Paste anything — it gets a private, unlisted link.';
    if (props.share.type === 'text') return `${props.share.views} views`;
    return `${props.share.downloads} download${props.share.downloads === 1 ? '' : 's'}${props.share.max_downloads ? ` of ${props.share.max_downloads}` : ''} · ${props.share.views} views`;
});
</script>

<template>
    <Head :title="editing ? `Share — ${heading}` : heading" />
    <PageHeader :title="heading" :description="summary" back="/admin/shares">
        <button v-if="editing" type="button" class="btn btn-danger btn-sm" aria-label="Delete share" @click="confirmVisit(isFile ? 'Delete this share? The file is removed and the link stops working.' : 'Delete this share?', `/admin/shares/${share.slug}`)"><Trash2 :size="15" /></button>
    </PageHeader>

    <div v-if="!editing" class="mb-4 inline-flex gap-1 rounded-2xl bg-white/[0.03] p-1 shadow-[inset_0_0_0_1px_var(--line-2)]" role="tablist" aria-label="What to share">
        <button type="button" role="tab" :aria-selected="!isFile" class="btn btn-sm" :class="!isFile ? 'btn-light' : 'text-muted hover:text-text'" :disabled="sending" @click="mode = 'text'"><FileText :size="15" /> Text or code</button>
        <button type="button" role="tab" :aria-selected="isFile" class="btn btn-sm" :class="isFile ? 'btn-light' : 'text-muted hover:text-text'" @click="mode = 'file'"><UploadCloud :size="15" /> Files &amp; photos</button>
    </div>

    <section v-if="editing" class="card-solid mb-4 grid gap-3 p-6" :class="share.raw_url ? 'md:grid-cols-2' : ''">
        <div><div class="field-label">Share link</div><CopyField :value="share.url" /></div>
        <div v-if="share.raw_url"><div class="field-label">Raw text</div><CopyField :value="share.raw_url" /></div>
        <p v-if="share.exhausted" class="flex items-center gap-2 text-sm text-amber-300 md:col-span-2"><AlertTriangle :size="15" /> The download limit has been reached, so this link no longer works. Raise the limit to switch it back on.</p>
        <p v-if="share.file?.missing" class="flex items-center gap-2 text-sm text-accent-hot md:col-span-2"><AlertTriangle :size="15" /> The stored file is missing from the server. Delete this share and upload it again.</p>
    </section>

    <form class="grid gap-4 xl:grid-cols-[1fr_20rem]" @submit.prevent="submit">
        <!-- Text snippet -->
        <section v-if="!isFile" class="card-solid flex flex-col p-4">
            <input v-model="form.title" class="field border-transparent bg-transparent text-lg focus:bg-white/[0.03]" placeholder="Title or filename, e.g. sh_config.lua" aria-label="Title" @blur="guess" />
            <textarea
                v-model="form.content"
                class="field mt-2 min-h-[28rem] flex-1 resize-y bg-bg-2 font-mono text-[0.8125rem] leading-6"
                placeholder="Paste your code or text here…"
                spellcheck="false"
                aria-label="Content"
                data-lenis-prevent
                required
                @keydown.tab.prevent="tab"
            ></textarea>
            <p v-if="form.errors.content" class="field-error">{{ form.errors.content }}</p>
        </section>

        <!-- An existing file or photo -->
        <section v-else-if="editing" class="card-solid flex flex-col gap-4 p-4">
            <input v-model="form.title" class="field border-transparent bg-transparent text-lg focus:bg-white/[0.03]" :placeholder="`Title (shown instead of ${share.file.name})`" aria-label="Title" />
            <p v-if="form.errors.title" class="field-error">{{ form.errors.title }}</p>
            <div v-if="isPhoto && !share.file.missing" class="grid place-items-center overflow-hidden rounded-2xl bg-bg-2 p-3">
                <img :src="share.file.url" :alt="share.title || share.file.name" class="max-h-[32rem] w-auto max-w-full rounded-xl object-contain" />
            </div>
            <div class="flex flex-wrap items-center gap-4 rounded-2xl bg-white/[0.03] p-4 shadow-[inset_0_0_0_1px_var(--line-2)]">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-white/5 text-muted"><component :is="isPhoto ? ImageIcon : FileArchive" :size="20" /></span>
                <div class="min-w-0 flex-1">
                    <div class="truncate font-medium">{{ share.file.name }}</div>
                    <div class="mono">{{ bytes(share.file.size) }} · {{ share.file.mime }}</div>
                </div>
                <a v-if="!share.file.missing" :href="`${share.file.url}?download=1`" class="btn btn-glass btn-sm">Download</a>
            </div>
            <p class="text-sm text-muted">The file can't be swapped. To share a different one, upload it as a new share.</p>
        </section>

        <!-- New files -->
        <section v-else class="card-solid flex flex-col gap-4 p-4">
            <UploadQueue :queue="queue" :sending="sending" :hint="`Any type, up to ${bytes(upload.max_bytes)} each. Photos get a viewer; everything else is a download.`" @add="add" @remove="remove" />

            <Field v-if="queue.length === 1" label="Title" for="file-title" :error="form.errors.title" help="Shown on the share page instead of the filename." optional>
                <input id="file-title" v-model="form.title" class="field" maxlength="120" :disabled="sending" />
            </Field>
        </section>

        <aside class="card-solid h-fit space-y-5 p-6">
            <Field v-if="!isFile" label="Syntax" for="language" :error="form.errors.language">
                <select id="language" v-model="form.language" class="field"><option v-for="l in languages" :key="l" :value="l">{{ l }}</option></select>
            </Field>
            <Field label="Expires" for="expiry" :error="form.errors.expiry" :help="editing && share.expires_at ? `Currently expires ${ago(share.expires_at)}` : null">
                <select id="expiry" v-model="form.expiry" class="field">
                    <option v-if="editing" :value="null">Keep current</option>
                    <option v-for="(v, k) in expiries" :key="k" :value="k">{{ expiryLabels[k] }}</option>
                </select>
            </Field>
            <Field
                v-if="isFile"
                label="Download limit"
                for="max_downloads"
                :error="form.errors.max_downloads"
                :help="editing ? `Downloaded ${share.downloads} time${share.downloads === 1 ? '' : 's'} so far. Your own downloads while signed in aren't counted.` : `The link stops working after this many downloads${queue.length > 1 ? ', counted separately for each file' : ''}. Opening a photo counts as one.`"
                optional
            >
                <input id="max_downloads" v-model.number="form.max_downloads" type="number" inputmode="numeric" min="1" max="1000000" step="1" class="field" placeholder="Unlimited" />
            </Field>
            <Field :label="editing && share.protected ? 'New password' : 'Password'" for="password" :error="form.errors.password" optional>
                <div class="relative">
                    <Lock :size="15" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted" />
                    <input id="password" v-model="form.password" type="password" class="field pl-10" autocomplete="new-password" :placeholder="editing && share.protected ? '•••••• (unchanged)' : 'No password'" />
                </div>
            </Field>
            <Toggle v-if="editing && share.protected" v-model="form.remove_password" label="Remove password" />
            <Toggle v-if="!isFile" v-model="form.burn_after_read" label="Burn after reading" description="Deleted the first time someone opens it." />
            <Toggle
                v-if="!form.burn_after_read"
                v-model="form.keep"
                label="Do not auto-delete"
                :description="form.keep ? 'Kept until you delete it yourself, even after the link stops working.' : isFile ? `Deleted a day after it expires, or ${delete_used_after_days} days after its download limit is reached.` : 'Deleted a day after it expires.'"
            />
            <p v-if="editing && share.deletes_at && !form.keep" class="flex items-center gap-2 text-sm text-amber-300"><AlertTriangle :size="15" class="shrink-0" /> Will be deleted {{ ago(share.deletes_at) }}.</p>
            <button type="submit" class="btn btn-primary w-full" :disabled="form.processing || sending || (isFile && !editing && !pending.length)">
                <Loader2 v-if="form.processing || sending" :size="16" class="animate-spin" /><component :is="isFile && !editing ? UploadCloud : Save" v-else :size="16" />
                <template v-if="editing">Save changes</template>
                <template v-else-if="!isFile">Create share</template>
                <template v-else-if="sending">Uploading…</template>
                <template v-else>{{ queue.length > 1 ? `Upload ${queue.length} files · ${bytes(totalBytes)}` : 'Upload and share' }}</template>
            </button>
        </aside>
    </form>
</template>
