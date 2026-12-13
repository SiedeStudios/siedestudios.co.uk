<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { useMotion } from '@/composables/useMotion';
import { gsap, ScrollTrigger, prefersReducedMotion } from '@/lib/motion';

const root = ref(null);
const out = ref(0);
let media;

const days = [
    { iso: '1914-06-28', day: '28', month: 'June', place: 'Sarajevo', text: 'Archduke Franz Ferdinand of Austria and his wife Sophie are shot dead in their car.' },
    { iso: '1914-07-28', day: '28', month: 'July', place: 'Vienna', text: 'Austria-Hungary declares war on Serbia.' },
    { iso: '1914-07-30', day: '30', month: 'July', place: 'St Petersburg', text: 'Russia orders general mobilisation.' },
    { iso: '1914-08-01', day: '1', month: 'August', place: 'Berlin', text: 'Germany declares war on Russia.' },
    { iso: '1914-08-03', day: '3', month: 'August', place: 'Berlin', text: 'Germany declares war on France.' },
    { iso: '1914-08-04', day: '4', month: 'August', place: 'Belgium', text: 'German troops cross the Belgian frontier. Britain declares war on Germany that night.' },
    { iso: '1914-08', day: 'Aug.', month: '1914', place: 'The Channel', text: 'The British Expeditionary Force crosses to France.' },
];
const LAMPS = 8;

useMotion(root, (section) => {
    if (prefersReducedMotion()) return;

    const track = section.querySelector('.fos-track');
    const lampsAt = (progress) => (out.value = Math.round(progress * LAMPS));

    media = gsap.matchMedia();

    /* Wide screens: the section holds still and the dates run past sideways. */
    media.add('(min-width: 900px)', () => {
        const distance = () => Math.max(0, track.scrollWidth - window.innerWidth);
        gsap.to(track, {
            x: () => -distance(),
            ease: 'none',
            scrollTrigger: {
                trigger: '.fos-y1914__pin',
                start: 'top top',
                end: () => `+=${distance()}`,
                pin: true,
                scrub: 0.5,
                invalidateOnRefresh: true,
                anticipatePin: 1,
                onUpdate: (self) => lampsAt(self.progress),
            },
        });
        return () => lampsAt(0);
    });

    media.add('(max-width: 899px)', () => {
        gsap.utils.toArray('.fos-slip', section).forEach((slip) => {
            gsap.from(slip, { x: 40, opacity: 0, duration: 0.6, ease: 'power2.out', scrollTrigger: { trigger: slip, start: 'top 85%' } });
        });
        ScrollTrigger.create({ trigger: track, start: 'top 70%', end: 'bottom 60%', onUpdate: (self) => lampsAt(self.progress) });
        return () => lampsAt(0);
    });
}, { reveal: false });

onBeforeUnmount(() => media?.revert());
</script>

<template>
    <section id="y1914" ref="root" class="fos-y1914" aria-labelledby="y1914-title">
        <div class="fos-y1914__pin">
            <div class="fos-y1914__head">
                <p class="fos-kicker">No. 4 · The opening film</p>
                <h2 id="y1914-title" class="fos-display">Thirty-seven days</h2>
                <p class="fos-body">The game opens on a map of Europe in June 1914 and follows it to the British landing in France. These are its dates.</p>
                <div class="fos-lamps" aria-hidden="true"><i v-for="n in LAMPS" :key="n" :class="{ 'is-out': n <= out }"></i></div>
            </div>
            <ol class="fos-track">
                <li v-for="d in days" :key="d.iso" class="fos-slip">
                    <time :datetime="d.iso"><b>{{ d.day }}</b> {{ d.month }}</time>
                    <span class="fos-slip__knot" aria-hidden="true"></span>
                    <div class="fos-paper fos-tape">
                        <h3>{{ d.place }}</h3>
                        <p>{{ d.text }}</p>
                    </div>
                </li>
                <li class="fos-slip fos-slip--last">
                    <blockquote>“The lamps are going out all over Europe.”</blockquote>
                    <p>Sir Edward Grey, Foreign Secretary, 3 August 1914</p>
                </li>
            </ol>
        </div>
    </section>
</template>
