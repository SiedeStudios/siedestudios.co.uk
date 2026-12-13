<script setup>
import { Head, Link } from '@inertiajs/vue3';
import '@/../css/fields-of-sorrow.css';
import FosBackdrop from '@/components/fields-of-sorrow/FosBackdrop.vue';
import FosStamp from '@/components/fields-of-sorrow/FosStamp.vue';

defineProps({ version: String, studio: String, clauses: Array, contact_email: String });
</script>

<template>
    <Head title="Playtest terms · Fields of Sorrow" />

    <div class="fos fos-terms-page">
        <FosBackdrop :live="false" />

        <main class="fos-paper fos-terms">
            <p class="fos-receipt__no">Fields of Sorrow · Playtest</p>
            <h1 class="fos-receipt__title">Playtest terms</h1>
            <p class="fos-terms__lede">Read these before you sign up. The short version: a playtest is early and unfinished, it is for you alone, and nothing from it is shared with anyone.</p>

            <ol class="fos-terms__clauses">
                <li v-for="clause in clauses" :key="clause.title">
                    <h2>{{ clause.title }}</h2>
                    <p v-for="(paragraph, i) in clause.body" :key="i">{{ paragraph }}</p>
                </li>
            </ol>

            <p class="fos-terms__foot">
                Version {{ version }} · {{ studio }}<template v-if="contact_email"> · Questions: <a :href="`mailto:${contact_email}`">{{ contact_email }}</a></template>
                · <Link href="/privacy">Privacy policy</Link>
            </p>

            <FosStamp class="fos-terms__stamp" top="Playtest" mid="Confidential" bottom="Not for release" :mid-size="26" />

            <div class="fos-receipt__actions">
                <Link class="fos-btn fos-btn--ink" href="/fields-of-sorrow#playtest">Back to the signup</Link>
            </div>
        </main>

        <div class="fos-vignette" aria-hidden="true"></div>
        <div class="fos-grain" aria-hidden="true"></div>
    </div>
</template>
