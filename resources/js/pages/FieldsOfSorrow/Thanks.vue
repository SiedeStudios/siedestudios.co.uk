<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import '@/../css/fields-of-sorrow.css';
import FosStamp from '@/components/fields-of-sorrow/FosStamp.vue';
import { gsap, prefersReducedMotion } from '@/lib/motion';
import FosBackdrop from '@/components/fields-of-sorrow/FosBackdrop.vue';
import { fundMoney } from '@/lib/fieldsOfSorrow';

const props = defineProps({ donation: Object });

const slip = ref(null);
const completed = computed(() => props.donation.status === 'completed');
const pending = computed(() => props.donation.status === 'pending');

/* The receipt is stamped the moment PayPal's confirmation has been recorded. */
const stamp = async () => {
    if (prefersReducedMotion()) return;
    await nextTick();
    const mark = slip.value?.querySelector('.fos-receipt__stamp');
    if (!mark) return;
    gsap.fromTo(mark, { scale: 2.4, opacity: 0, rotation: -24 }, { scale: 1, opacity: 0.9, rotation: -12, duration: 0.28, ease: 'power4.in' });
    gsap.fromTo(slip.value, { y: 0 }, { y: 5, duration: 0.06, delay: 0.28, ease: 'none', yoyo: true, repeat: 3 });
};

/* Nothing is counted from the browser: poll briefly until the IPN has arrived. */
let timer;
let tries = 0;
onMounted(() => {
    if (completed.value) stamp();
    if (!pending.value) return;

    timer = setInterval(() => {
        tries += 1;
        router.reload({
            only: ['donation'],
            onFinish: () => {
                if (!pending.value || tries >= 30) clearInterval(timer);
            },
        });
    }, 4000);
});
onBeforeUnmount(() => clearInterval(timer));
watch(completed, (now) => now && stamp());
</script>

<template>
    <Head title="Thank you · Fields of Sorrow">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="fos fos-slip-page">
        <FosBackdrop :live="false" />
        <main ref="slip" class="fos-paper fos-receipt">
            <p class="fos-receipt__no">Production fund · Receipt</p>
            <h1 class="fos-receipt__title">Thank you</h1>

            <p v-if="completed">We have your donation of <strong>{{ fundMoney(donation.amount, donation.currency) }}</strong>. It goes into making Fields of Sorrow.</p>
            <p v-else-if="pending" role="status"><span class="fos-receipt__wait" aria-hidden="true"></span>PayPal is confirming your payment. This page updates when the confirmation reaches us, most often within a minute.</p>
            <p v-else>If you finished paying at PayPal, your donation will show in the fund once PayPal confirms it. PayPal has emailed you a receipt.</p>

            <FosStamp v-if="completed" class="fos-receipt__stamp" top="Production Fund" mid="Received" bottom="With thanks" :mid-size="34" />

            <div class="fos-receipt__actions">
                <Link class="fos-btn fos-btn--ink" href="/fields-of-sorrow">Back to the front page</Link>
            </div>
        </main>
        <div class="fos-vignette" aria-hidden="true"></div>
        <div class="fos-grain" aria-hidden="true"></div>
    </div>
</template>
