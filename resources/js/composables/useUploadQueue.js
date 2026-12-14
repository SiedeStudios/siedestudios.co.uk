import { computed, ref } from 'vue';
import { bytes } from '@/lib/format';
import { uploadInChunks } from '@/lib/upload';

/**
 * A list of files waiting to be sent in pieces. `finalize(item, uploadId)`
 * tells the server what the finished upload is for and returns its reply.
 */
export function useUploadQueue({ upload, finalize, maxFiles = () => Infinity }) {
    const queue = ref([]);
    const sending = ref(false);
    let nextKey = 0;

    const pending = computed(() => queue.value.filter((i) => !i.fatal && i.state !== 'done'));
    const totalBytes = computed(() => pending.value.reduce((sum, i) => sum + i.file.size, 0));

    const add = (list) => {
        for (const file of list ?? []) {
            let error = null;
            if (file.size === 0) error = 'This file is empty.';
            else if (file.size > upload.max_bytes) error = `Larger than the ${bytes(upload.max_bytes)} limit.`;
            else if (pending.value.length >= maxFiles()) error = 'This is more files than the link can take.';
            queue.value.push({ key: nextKey++, file, sent: 0, state: error ? 'error' : 'waiting', error, fatal: !!error });
        }
    };
    const remove = (item) => (queue.value = queue.value.filter((i) => i !== item));
    const clear = () => (queue.value = []);

    /** Sends everything that is waiting. Stops at the first failure, which is returned as `error`. */
    const send = async () => {
        if (sending.value || !pending.value.length) return { created: [], error: null };
        sending.value = true;
        const created = [];
        let failure = null;

        for (const item of pending.value) {
            item.state = 'sending';
            item.error = null;
            try {
                const uploadId = await uploadInChunks(item.file, {
                    url: upload.chunk_url,
                    chunkBytes: upload.chunk_bytes,
                    onProgress: (sent) => (item.sent = sent),
                });
                created.push(await finalize(item, uploadId));
                item.state = 'done';
            } catch (error) {
                const errors = error.errors ?? {};
                item.state = 'error';
                item.error = errors.file?.[0] ?? errors.file_name?.[0] ?? errors.upload_id?.[0] ?? error.message;
                failure = error;
                break;
            }
        }

        sending.value = false;
        return { created, error: failure };
    };

    return { queue, sending, pending, totalBytes, add, remove, clear, send };
}
