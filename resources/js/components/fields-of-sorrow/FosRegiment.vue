<script setup>
import { ref } from 'vue';
import FosStamp from './FosStamp.vue';
import { useMotion } from '@/composables/useMotion';
import { gsap, prefersReducedMotion } from '@/lib/motion';
import { splitChars } from '@/lib/fieldsOfSorrow';

const root = ref(null);

const entries = [
    { place: 'In the field', summary: 'Fields of Sorrow is a First World War shooter for one player, built around a story.', remark: 'Single-player' },
    { place: 'do.', summary: 'You serve with the East Pennine Regiment against the German army. The regiment is fictional.', remark: 'British and German forces' },
    { place: 'do.', summary: 'You make decisions on the way. They change what happens next and how the story ends.', remark: 'The ending changes' },
    { place: 'do.', summary: 'In development at SiedeStudios. No release date is set.', remark: '' },
];

useMotion(root, (section) => {
    if (prefersReducedMotion()) return;

    gsap.from('.fos-regiment__desk', { y: 90, rotation: -5, opacity: 0, duration: 1, ease: 'power3.out', scrollTrigger: { trigger: '.fos-regiment__desk', start: 'top 88%' } });
    gsap.utils.toArray('[data-type]', section).forEach((cell) => {
        const chars = splitChars(cell);
        gsap.set(chars, { opacity: 0 });
        gsap.to(chars, { opacity: 1, duration: 0.01, stagger: 0.018, ease: 'none', scrollTrigger: { trigger: cell, start: 'top 82%' } });
    });
    gsap.from('.fos-diary__pencil', { opacity: 0, x: -20, duration: 0.5, ease: 'power1.out', scrollTrigger: { trigger: '.fos-diary__pencil', start: 'top 92%' } });
    gsap.from('.fos-diary__stamp', { opacity: 0, scale: 2.2, rotation: 30, duration: 0.24, ease: 'power4.in', scrollTrigger: { trigger: '.fos-diary__pencil', start: 'top 86%' } });
    gsap.from('.fos-regiment__head > *', { y: 30, opacity: 0, duration: 0.8, stagger: 0.12, ease: 'power2.out', scrollTrigger: { trigger: '.fos-regiment__head', start: 'top 78%' } });
}, { reveal: false });
</script>

<template>
    <section id="regiment" ref="root" class="fos-section fos-regiment" aria-labelledby="regiment-title">
        <div class="fos-regiment__head">
            <p class="fos-kicker">No. 1 · The campaign</p>
            <h2 id="regiment-title" class="fos-display">The East Pennine Regiment</h2>
            <p class="fos-body">You will not find it in the Army List. We wrote the regiment and the men in it. The war they are sent to is the one that began in the summer of 1914.</p>
        </div>

        <div class="fos-regiment__desk">
            <div class="fos-diary__under" aria-hidden="true"></div>
            <article id="diary" class="fos-paper fos-diary" aria-label="War diary entry describing the game">
                <header class="fos-diary__head">
                    <p class="fos-diary__form">Army Form C. 2118.</p>
                    <p class="fos-diary__title">WAR DIARY <span>or</span> <s>INTELLIGENCE SUMMARY</s></p>
                    <p class="fos-diary__note">(Erase heading not required.)</p>
                    <p class="fos-diary__unit">Unit <b class="fos-typed">East Pennine Regiment</b></p>
                </header>
                <div class="fos-diary__table" role="table">
                    <div class="fos-diary__row fos-diary__row--head" role="row">
                        <span role="columnheader">Place</span><span role="columnheader">Summary of Events and Information</span><span role="columnheader">Remarks</span>
                    </div>
                    <div v-for="(entry, i) in entries" :key="i" class="fos-diary__row" role="row">
                        <span role="cell" class="fos-typed">{{ entry.place }}</span>
                        <span role="cell" class="fos-typed" data-type>{{ entry.summary }}</span>
                        <span role="cell" class="fos-typed">{{ entry.remark || '\u00a0' }}</span>
                    </div>
                </div>
                <p class="fos-diary__pencil" aria-hidden="true">E. Penn. R.</p>
                <FosStamp class="fos-diary__stamp" top="Orderly Room" mid="E. Penn. R." bottom="In the field" />
            </article>
        </div>
    </section>
</template>
