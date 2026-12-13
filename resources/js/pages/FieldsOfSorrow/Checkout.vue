<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import '@/../css/fields-of-sorrow.css';
import FosBackdrop from '@/components/fields-of-sorrow/FosBackdrop.vue';
import { fundMoney } from '@/lib/fieldsOfSorrow';

const props = defineProps({ amount: Number, currency: String, checkout: Object });

const form = ref(null);
const leaving = ref(false);
let timer;

/*
 * Hand the donor straight to PayPal, but only the first time this slip is
 * shown. Coming back with the browser's Back button must not bounce them
 * forward again.
 */
onMounted(() => {
    const key = `fos-handover:${props.checkout.fields.custom}`;
    let seen = false;
    try {
        seen = sessionStorage.getItem(key) === '1';
        sessionStorage.setItem(key, '1');
    } catch {
        /* storage blocked: fall back to the button */
        seen = true;
    }
    if (seen) return;

    leaving.value = true;
    timer = setTimeout(() => form.value?.submit(), 700);
});
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <Head title="To PayPal · Fields of Sorrow">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="fos fos-slip-page">
        <FosBackdrop :live="false" />
        <main class="fos-paper fos-receipt">
            <p class="fos-receipt__no">Production fund · {{ fundMoney(amount, currency) }}</p>
            <h1 class="fos-receipt__title">Passing you to PayPal</h1>
            <p>PayPal takes the payment. This site never sees your card or bank details.</p>

            <form ref="form" :action="checkout.action" method="post">
                <input v-for="(value, name) in checkout.fields" :key="name" type="hidden" :name="name" :value="value" />
                <div class="fos-receipt__actions">
                    <button class="fos-btn fos-btn--ink" type="submit"><span v-if="leaving" class="fos-receipt__wait" aria-hidden="true"></span>Continue to PayPal</button>
                    <Link class="fos-receipt__back" href="/fields-of-sorrow#fund">Back to the fund</Link>
                </div>
            </form>
            <p v-if="checkout.sandbox" class="fos-chit__sandbox">Sandbox mode: test payments only</p>
        </main>
        <div class="fos-vignette" aria-hidden="true"></div>
        <div class="fos-grain" aria-hidden="true"></div>
    </div>
</template>
