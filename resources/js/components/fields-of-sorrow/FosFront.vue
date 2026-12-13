<script setup>
import { onBeforeUnmount, ref } from 'vue';
import FosStamp from './FosStamp.vue';
import { useMotion } from '@/composables/useMotion';
import { gsap, prefersReducedMotion } from '@/lib/motion';
import { jumpTo, splitChars } from '@/lib/fieldsOfSorrow';

const root = ref(null);
let onShell = null;

useMotion(root, (front) => {
    if (prefersReducedMotion()) return;

    const title = front.querySelector('.fos-front__title');
    const titleChars = gsap.utils.toArray('.fos-front__line', front).flatMap((line) => splitChars(line));

    /* Each shell that bursts on the horizon (FosBackdrop) throws its light on the title. */
    onShell = ({ detail }) => {
        if (window.scrollY > window.innerHeight) return;
        gsap.fromTo(title, { filter: `brightness(${1 + 0.5 * detail.power}) sepia(${0.35 * detail.power})` }, { filter: 'brightness(1) sepia(0)', duration: 1.2, ease: 'power2.out', overwrite: true });
    };
    window.addEventListener('fos:shell', onShell);

    /* Opening: dark, one shell, and the title is there. */
    gsap.set(titleChars, { opacity: 0 });
    gsap.set(['.fos-front__presents', '.fos-front__lede', '.fos-front__actions'], { opacity: 0, y: 14 });
    gsap.set('.fos-front__stamp', { opacity: 0, scale: 2.6, rotation: -30 });
    gsap.timeline({ delay: 0.15 })
        .to(titleChars, { opacity: 1, duration: 0.05, stagger: { each: 0.035, from: 'random' }, ease: 'none' }, 0.93)
        .to('.fos-front__presents', { opacity: 1, y: 0, duration: 0.6, ease: 'power1.out' }, 1.5)
        .to('.fos-front__lede', { opacity: 1, y: 0, duration: 0.7, ease: 'power1.out' }, 1.75)
        .to('.fos-front__actions', { opacity: 1, y: 0, duration: 0.6, ease: 'power1.out' }, 2.0)
        .to('.fos-front__stamp', { opacity: 0.92, scale: 1, rotation: -11, duration: 0.22, ease: 'power4.in' }, 2.5)
        .to('.fos-front__copy', { x: 3, duration: 0.04, ease: 'none', yoyo: true, repeat: 3 }, 2.72);

    /* Leaving the front: the words lift away and the field stays. */
    gsap.timeline({ scrollTrigger: { trigger: front, start: 'top top', end: 'bottom top', scrub: true } })
        .to('.fos-front__inner', { yPercent: -22, opacity: 0, ease: 'none' }, 0)
        .to('.fos-front__stamp-wrap', { yPercent: -120, opacity: 0, ease: 'none' }, 0);
}, { reveal: false });

onBeforeUnmount(() => onShell && window.removeEventListener('fos:shell', onShell));
</script>

<template>
    <section id="front" ref="root" class="fos-front" aria-labelledby="front-title">
        <div class="fos-front__copy">
            <div class="fos-front__inner">
                <p class="fos-front__presents"><span>SiedeStudios</span> presents</p>
                <h1 id="front-title" class="fos-front__title">
                    <span class="fos-front__line">Fields of</span>
                    <span class="fos-front__line fos-front__line--2">Sorrow</span>
                </h1>
                <p class="fos-front__lede">A story-driven First World War shooter. You serve with the East Pennine Regiment, and your decisions change how its war plays out and how it ends.</p>
                <div class="fos-front__actions">
                    <a class="fos-btn fos-btn--poppy" href="#fund" @click.prevent="jumpTo('fund')">Support production</a>
                    <a class="fos-btn fos-btn--ghost" href="#regiment" @click.prevent="jumpTo('regiment')">Read the war diary</a>
                </div>
            </div>
        </div>

        <div class="fos-front__stamp-wrap">
            <div class="fos-front__stamp" role="img" aria-label="Status: in development">
                <FosStamp top="SiedeStudios" mid="In development" bottom="No date set" :mid-size="27" />
            </div>
        </div>
    </section>
</template>
