<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { HandCoins, ExternalLink, UserX } from 'lucide-vue-next';
import PageHeader from '@/components/admin/PageHeader.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import Pagination from '@/components/admin/Pagination.vue';
import EmptyState from '@/components/admin/EmptyState.vue';
import { confirmVisit } from '@/composables/useConfirm';
import { money, date } from '@/lib/format';

defineProps({ donations: Object, fund: Object, page_url: String });

const removeName = (donation) => confirmVisit(
    `Remove "${donation.display_name}" from the supporters list? The donation still counts towards the fund.`,
    `/admin/donations/${donation.id}/name`,
);
</script>

<template>
    <Head title="Donations" />
    <PageHeader title="Donations" description="Gifts to the Fields of Sorrow production fund. A donation is counted once PayPal reports it as completed.">
        <span class="chip" :class="fund.open ? 'text-emerald-300' : 'text-amber-300'">{{ fund.open ? 'Fund open' : 'Fund closed' }}</span>
        <a :href="page_url" target="_blank" rel="noopener" class="btn btn-glass btn-sm">View page <ExternalLink :size="14" /></a>
    </PageHeader>

    <section class="mb-4 grid gap-4 sm:grid-cols-3">
        <div class="card-solid p-6">
            <div class="text-sm text-muted">Raised</div>
            <div class="display mt-2 text-4xl tabular-nums">{{ money(fund.raised, fund.currency) }}</div>
            <div v-if="fund.goal" class="mt-1 text-sm text-text-2">of {{ money(fund.goal, fund.currency) }} target</div>
        </div>
        <div class="card-solid p-6">
            <div class="text-sm text-muted">Supporters</div>
            <div class="display mt-2 text-4xl tabular-nums">{{ fund.count }}</div>
        </div>
        <div class="card-solid p-6">
            <div class="text-sm text-muted">Started, not yet paid</div>
            <div class="display mt-2 text-4xl tabular-nums">{{ fund.pending }}</div>
            <div class="mt-1 text-sm text-text-2">Removed automatically after two weeks.</div>
        </div>
    </section>

    <p v-if="!fund.open" class="mb-4 rounded-2xl bg-amber-400/10 p-4 text-sm text-amber-200">The fund is closed, so the donation form is disabled. It opens once a PayPal email is set under <Link href="/admin/settings/payments" class="underline">Payments</Link> and the fund is switched on under <Link href="/admin/settings/fields_of_sorrow" class="underline">Fields of Sorrow</Link>.</p>

    <div class="card-solid overflow-hidden">
        <ul v-if="donations.data.length" class="divide-y divide-line">
            <li v-for="d in donations.data" :key="d.id" class="px-5 py-4 text-sm">
                <div class="flex flex-wrap items-center gap-3">
                    <StatusBadge :status="d.status" />
                    <span class="font-medium tabular-nums">{{ money(d.amount, d.currency) }}</span>
                    <span v-if="d.display_name" class="text-text-2">{{ d.display_name }}</span>
                    <span v-else class="text-muted">Not listed</span>
                    <span class="flex-1"></span>
                    <span class="font-mono text-xs text-muted">{{ d.paypal_txn_id }}</span>
                    <span class="text-xs text-muted">{{ date(d.date) }}</span>
                    <button v-if="d.display_name" type="button" class="btn btn-glass btn-sm" @click="removeName(d)"><UserX :size="14" /> Remove name</button>
                </div>
                <p v-if="d.note" class="mt-3 rounded-xl bg-amber-400/10 p-3 text-amber-200">{{ d.note }}</p>
            </li>
        </ul>
        <EmptyState v-else :icon="HandCoins" title="No donations yet" description="When someone gives to the production fund, the donation appears here: counted once PayPal completes it, or with the reason if PayPal is holding it." />
    </div>
    <Pagination :paginator="donations" />
</template>
