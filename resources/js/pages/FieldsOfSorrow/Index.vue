<script setup>
import { nextTick, onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import '@/../css/fields-of-sorrow.css';
import FosBackdrop from '@/components/fields-of-sorrow/FosBackdrop.vue';
import FosBar from '@/components/fields-of-sorrow/FosBar.vue';
import FosFront from '@/components/fields-of-sorrow/FosFront.vue';
import FosRegiment from '@/components/fields-of-sorrow/FosRegiment.vue';
import FosOrders from '@/components/fields-of-sorrow/FosOrders.vue';
import FosLine from '@/components/fields-of-sorrow/FosLine.vue';
import FosTimeline from '@/components/fields-of-sorrow/FosTimeline.vue';
import FosReel from '@/components/fields-of-sorrow/FosReel.vue';
import FosPlaytest from '@/components/fields-of-sorrow/FosPlaytest.vue';
import FosFund from '@/components/fields-of-sorrow/FosFund.vue';
import FosFooter from '@/components/fields-of-sorrow/FosFooter.vue';
import { ScrollTrigger } from '@/lib/motion';
import { jumpTo } from '@/lib/fieldsOfSorrow';

defineProps({ fund: Object, playtest: Object, film: Object });

/* Arriving on a section link (PayPal's "cancel" comes back to #fund): go there once the page has its final height. */
onMounted(async () => {
    const id = window.location.hash.slice(1);
    if (!id) return;

    await nextTick();
    requestAnimationFrame(() => requestAnimationFrame(() => {
        ScrollTrigger.refresh();
        jumpTo(id, { immediate: true });
    }));
});
</script>

<template>
    <Head title="Fields of Sorrow" />

    <div class="fos">
        <FosBackdrop />
        <a class="fos-skip" href="#regiment">Skip to content</a>
        <FosBar :playtest="playtest.open" />

        <main>
            <FosFront />
            <FosRegiment />
            <div class="fos-wire" aria-hidden="true"></div>
            <FosOrders />
            <FosLine />
            <FosTimeline />
            <FosReel :film="film" />
            <FosPlaytest v-if="playtest.open" :number="6" />
            <div class="fos-wire" aria-hidden="true"></div>
            <FosFund :fund="fund" :number="playtest.open ? 7 : 6" />
        </main>

        <FosFooter />
        <div class="fos-vignette" aria-hidden="true"></div>
        <div class="fos-grain" aria-hidden="true"></div>
    </div>
</template>
