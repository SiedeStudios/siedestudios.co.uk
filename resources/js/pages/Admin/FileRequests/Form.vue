<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Save, Loader2, Trash2, Lock, Download, FileArchive, AlertTriangle, ShieldAlert } from 'lucide-vue-next';
import PageHeader from '@/components/admin/PageHeader.vue';
import Field from '@/components/admin/Field.vue';
import Toggle from '@/components/admin/Toggle.vue';
import CopyField from '@/components/admin/CopyField.vue';
import { confirmVisit } from '@/composables/useConfirm';
import { ago, bytes } from '@/lib/format';

const props = defineProps({ request: Object, expiries: Object, max_total_mb: Number });
const editing = computed(() => !!props.request);

const form = useForm({
    title: props.request?.title ?? '',
    message: props.request?.message ?? '',
    password: '',
    remove_password: false,
    expiry: editing.value ? null : '1w',
    max_files: props.request?.max_files ?? 10,
    max_total_mb: props.request?.max_total_mb ?? 1024,
    closed: props.request?.closed ?? false,
});
const expiryLabels = { never: 'Never', '1h': '1 hour', '1d': '1 day', '1w': '1 week', '1m': '1 month' };
const uploads = computed(() => props.request?.uploads ?? []);
const receivedBytes = computed(() => uploads.value.reduce((sum, u) => sum + u.size, 0));
const notices = { closed: 'This request is closed, so the link no longer accepts files.', expired: 'This request has expired, so the link no longer accepts files. Set a new expiry to reopen it.', full: 'This request has received all the files it allows. Raise the limits to accept more.' };

const submit = () => (editing.value
    ? form.put(`/admin/file-requests/${props.request.slug}`, { preserveScroll: true, onSuccess: () => form.reset('password', 'remove_password') })
    : form.post('/admin/file-requests'));
</script>

<template>
    <Head :title="editing ? `File request — ${request.title}` : 'New file request'" />
    <PageHeader
        :title="editing ? request.title : 'New file request'"
        :description="editing ? `${uploads.length} of ${request.max_files} files received${receivedBytes ? ` · ${bytes(receivedBytes)}` : ''}` : 'Get a private link that lets someone send files to you.'"
        back="/admin/file-requests"
    >
        <button v-if="editing" type="button" class="btn btn-danger btn-sm" aria-label="Delete request" @click="confirmVisit('Delete this request and every file it received?', `/admin/file-requests/${request.slug}`)"><Trash2 :size="15" /></button>
    </PageHeader>

    <section v-if="editing" class="card-solid mb-4 grid gap-3 p-6">
        <div><div class="field-label">Upload link to send</div><CopyField :value="request.url" /></div>
        <p v-if="notices[request.status]" class="flex items-center gap-2 text-sm text-amber-300"><AlertTriangle :size="15" class="shrink-0" /> {{ notices[request.status] }}</p>
    </section>

    <form class="grid gap-4 xl:grid-cols-[1fr_20rem]" @submit.prevent="submit">
        <div class="space-y-4">
            <section class="card-solid space-y-5 p-6">
                <Field label="What are you asking for?" for="title" :error="form.errors.title" help="Shown as the heading on the upload page.">
                    <input id="title" v-model="form.title" class="field" maxlength="120" placeholder="e.g. Logo files and brand guidelines" required />
                </Field>
                <Field label="Instructions" for="message" :error="form.errors.message" help="Shown under the heading." optional>
                    <textarea id="message" v-model="form.message" class="field min-h-28 resize-y" maxlength="2000" placeholder="Anything they should know: formats, deadlines, what to include…"></textarea>
                </Field>
            </section>

            <section v-if="editing" class="card-solid overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-4">
                    <h2 class="font-display font-medium tracking-tight">Received files</h2>
                    <p class="flex items-center gap-2 text-xs text-muted"><ShieldAlert :size="14" class="shrink-0 text-amber-300" /> These come from whoever has the link. Treat them like attachments from a stranger.</p>
                </div>
                <ul v-if="uploads.length" class="divide-y divide-line">
                    <li v-for="u in uploads" :key="u.id" class="flex flex-wrap items-center gap-4 p-4">
                        <img v-if="u.photo" :src="`${u.url}?inline=1`" alt="" loading="lazy" class="size-12 shrink-0 rounded-xl bg-white/5 object-cover" />
                        <span v-else class="grid size-12 shrink-0 place-items-center rounded-xl bg-white/5 text-muted"><FileArchive :size="20" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium">{{ u.name }}</div>
                            <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-muted">
                                <span>{{ bytes(u.size) }}</span>
                                <span v-if="u.uploader_name">from {{ u.uploader_name }}</span>
                                <span>{{ ago(u.created_at) }}</span>
                            </div>
                            <p v-if="u.note" class="mt-1 whitespace-pre-line break-words text-sm text-text-2">{{ u.note }}</p>
                        </div>
                        <a :href="u.url" class="btn btn-glass btn-sm h-8"><Download :size="14" /> Download</a>
                        <button type="button" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-accent/10 hover:text-accent-hot" :aria-label="`Delete ${u.name}`" @click="confirmVisit(`Delete ${u.name}? This can't be undone.`, `${u.url}`)"><Trash2 :size="16" /></button>
                    </li>
                </ul>
                <p v-else class="p-6 text-sm text-muted">Nothing yet. Files appear here as soon as someone sends them.</p>
            </section>
        </div>

        <aside class="card-solid h-fit space-y-5 p-6">
            <Field label="Accept files for" for="expiry" :error="form.errors.expiry" :help="editing && request.expires_at ? `Currently closes ${ago(request.expires_at)}` : null">
                <select id="expiry" v-model="form.expiry" class="field">
                    <option v-if="editing" :value="null">Keep current</option>
                    <option v-for="(v, k) in expiries" :key="k" :value="k">{{ k === 'never' ? 'No time limit' : expiryLabels[k] }}</option>
                </select>
            </Field>
            <Field label="Most files" for="max_files" :error="form.errors.max_files" help="The link stops accepting files after this many.">
                <input id="max_files" v-model.number="form.max_files" type="number" inputmode="numeric" min="1" max="100" step="1" class="field" required />
            </Field>
            <Field label="Most space, in MB" for="max_total_mb" :error="form.errors.max_total_mb" :help="`For all files together: ${bytes((form.max_total_mb || 0) * 1048576)}. Up to ${max_total_mb} MB.`">
                <input id="max_total_mb" v-model.number="form.max_total_mb" type="number" inputmode="numeric" min="1" :max="max_total_mb" step="1" class="field" required />
            </Field>
            <Field :label="editing && request.protected ? 'New password' : 'Password'" for="password" :error="form.errors.password" optional>
                <div class="relative">
                    <Lock :size="15" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted" />
                    <input id="password" v-model="form.password" type="password" class="field pl-10" autocomplete="new-password" :placeholder="editing && request.protected ? '•••••• (unchanged)' : 'No password'" />
                </div>
            </Field>
            <Toggle v-if="editing && request.protected" v-model="form.remove_password" label="Remove password" />
            <Toggle v-if="editing" v-model="form.closed" label="Closed" description="Stop accepting files. Received files are kept." />
            <button type="submit" class="btn btn-primary w-full" :disabled="form.processing">
                <Loader2 v-if="form.processing" :size="16" class="animate-spin" /><Save v-else :size="16" /> {{ editing ? 'Save changes' : 'Create request' }}
            </button>
            <p class="text-xs text-muted">Received files are kept until you delete them or the request.</p>
        </aside>
    </form>
</template>
