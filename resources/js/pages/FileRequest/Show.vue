<script setup>
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { FolderUp, Loader2, Send, CircleCheck } from 'lucide-vue-next';
import UploadQueue from '@/components/UploadQueue.vue';
import { useUploadQueue } from '@/composables/useUploadQueue';
import { ago, bytes } from '@/lib/format';
import { postJson } from '@/lib/upload';

const props = defineProps({ request: Object, upload: Object });

const name = ref('');
const note = ref('');
const filesLeft = ref(props.request.files_left);
const sent = ref([]);
const problem = ref(null);

const { queue, sending, pending, totalBytes, add, remove, clear, send } = useUploadQueue({
    upload: props.upload,
    maxFiles: () => filesLeft.value,
    finalize: async (item, uploadId) => {
        const reply = await postJson(props.request.store_url, {
            upload_id: uploadId,
            file_name: item.file.name,
            file_size: item.file.size,
            uploader_name: name.value,
            note: note.value,
        });
        filesLeft.value = reply.files_left;
        return reply;
    },
});

const done = computed(() => sent.value.length > 0 && !queue.value.length);
const submit = async () => {
    problem.value = null;
    const { created, error } = await send();
    sent.value.push(...created.map((c) => c.name));

    if (error) {
        problem.value = error.errors?.uploader_name?.[0] ?? error.errors?.note?.[0] ?? null;
        return;
    }
    // Everything went: swap the form for the thank-you.
    if (created.length && !pending.value.length) clear();
};
</script>

<template>
    <Head :title="request.title">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="flex flex-1 items-center justify-center px-5 py-12">
        <!-- Sent -->
        <div v-if="done" class="card w-full max-w-md p-8 text-center" role="status">
            <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-emerald-400/10 text-emerald-300"><CircleCheck :size="26" /></span>
            <h1 class="heading mt-6 text-2xl">Sent. Thank you!</h1>
            <p class="mt-2 text-sm text-text-2">{{ sent.length === 1 ? 'Your file has' : `Your ${sent.length} files have` }} been received.</p>
            <ul class="mt-5 space-y-1 text-left font-mono text-sm text-text-2">
                <li v-for="(file, i) in sent" :key="i" class="truncate rounded-lg bg-white/[0.03] px-3 py-2">{{ file }}</li>
            </ul>
            <button v-if="filesLeft > 0" type="button" class="btn btn-glass mt-6 w-full" @click="sent = []">Send more files</button>
        </div>

        <!-- Upload -->
        <form v-else class="card w-full max-w-xl p-6 sm:p-8" @submit.prevent="submit">
            <div class="text-center">
                <span class="mx-auto grid size-14 place-items-center rounded-2xl text-white shadow-[0_14px_40px_-12px_var(--accent)]" style="background: var(--gradient)"><FolderUp :size="22" /></span>
                <h1 class="heading mt-6 break-words text-2xl">{{ request.title }}</h1>
                <p v-if="request.message" class="mt-3 whitespace-pre-line break-words text-sm text-text-2">{{ request.message }}</p>
            </div>

            <UploadQueue
                class="mt-7"
                :queue="queue"
                :sending="sending"
                :multiple="filesLeft > 1"
                :hint="`Up to ${filesLeft} file${filesLeft === 1 ? '' : 's'}, ${bytes(upload.max_bytes)} in total${request.expires_at ? `. Closes ${ago(request.expires_at)}` : ''}.`"
                @add="add"
                @remove="remove"
            />

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="uploader_name" class="field-label">Your name <span class="text-faint">(optional)</span></label>
                    <input id="uploader_name" v-model="name" class="field" maxlength="80" autocomplete="name" :disabled="sending" />
                </div>
                <div>
                    <label for="note" class="field-label">Note <span class="text-faint">(optional)</span></label>
                    <input id="note" v-model="note" class="field" maxlength="500" :disabled="sending" />
                </div>
            </div>
            <p v-if="problem" class="field-error" role="alert">{{ problem }}</p>

            <button type="submit" class="btn btn-primary mt-6 w-full" :disabled="sending || !pending.length">
                <Loader2 v-if="sending" :size="16" class="animate-spin" /><Send v-else :size="16" />
                {{ sending ? 'Sending…' : pending.length > 1 ? `Send ${pending.length} files · ${bytes(totalBytes)}` : 'Send' }}
            </button>
            <p class="mt-4 text-center text-xs text-faint">
                Your files go privately to SiedeStudios and nobody else can see them. <Link href="/privacy" class="underline hover:text-text-2">Privacy</Link>
            </p>
        </form>
    </div>
</template>
