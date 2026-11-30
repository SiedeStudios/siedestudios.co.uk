<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { Download, ExternalLink, Swords, Trash2 } from 'lucide-vue-next';
import PageHeader from '@/components/admin/PageHeader.vue';
import Pagination from '@/components/admin/Pagination.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import { confirmVisit } from '@/composables/useConfirm';
import { date } from '@/lib/format';

defineProps({ signups: Object, total: Number, open: Boolean, terms_version: String, terms_url: String, page_url: String });

const remove = (signup) => confirmVisit(`Remove ${signup.name} from the playtest list? Their details are deleted.`, `/admin/playtest/${signup.id}`);
</script>

<template>
    <Head title="Playtest sign-ups" />
    <PageHeader title="Playtest sign-ups" description="People who asked to playtest Fields of Sorrow and agreed to the playtest terms.">
        <span class="chip" :class="open ? 'text-emerald-300' : 'text-amber-300'">{{ open ? 'Sign-ups open' : 'Sign-ups closed' }}</span>
        <a :href="terms_url" target="_blank" rel="noopener" class="btn btn-glass btn-sm">Terms <ExternalLink :size="14" /></a>
        <a v-if="total" href="/admin/playtest/export" class="btn btn-light btn-sm"><Download :size="14" /> Download CSV</a>
    </PageHeader>

    <section class="mb-4 grid gap-4 sm:grid-cols-3">
        <div class="card-solid p-6">
            <div class="text-sm text-muted">Signed up</div>
            <div class="display mt-2 text-4xl tabular-nums">{{ total }}</div>
        </div>
        <div class="card-solid p-6 sm:col-span-2">
            <div class="text-sm text-muted">Terms in force</div>
            <div class="mt-2 font-mono text-lg">{{ terms_version }}</div>
            <div class="mt-1 text-sm text-text-2">Each sign-up records the version of the terms it agreed to. Sign-ups are switched on and off under <Link href="/admin/settings/fields_of_sorrow" class="underline">Settings → Fields of Sorrow</Link>.</div>
        </div>
    </section>

    <div class="card-solid overflow-hidden">
        <ul v-if="signups.data.length" class="divide-y divide-line">
            <li v-for="s in signups.data" :key="s.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4 text-sm">
                <span class="min-w-40 font-medium">{{ s.name }}</span>
                <a :href="`mailto:${s.email}`" class="text-text-2 hover:text-text">{{ s.email }}</a>
                <span class="chip font-mono">{{ s.discord }}</span>
                <span class="flex-1"></span>
                <span v-if="s.terms_version !== terms_version" class="chip text-amber-300" title="Agreed to an earlier version of the terms">terms {{ s.terms_version }}</span>
                <span class="text-xs text-muted">{{ date(s.signed_up_at) }}</span>
                <button type="button" class="btn btn-glass btn-icon h-9 w-9" :aria-label="`Remove ${s.name}`" @click="remove(s)"><Trash2 :size="15" /></button>
            </li>
        </ul>
        <EmptyState v-else :icon="Swords" title="No sign-ups yet" description="When someone fills in the playtest form on the Fields of Sorrow page, they appear here." />
    </div>
    <Pagination :paginator="signups" />
</template>
