<script setup>
import { ref } from 'vue';
import { useMotion } from '@/composables/useMotion';
import { gsap, prefersReducedMotion } from '@/lib/motion';
import trenchMap from '@/../images/fields-of-sorrow/trench-map.svg?raw';

const root = ref(null);

const notes = [
    { key: 'a', title: 'British and German forces', text: 'The East Pennines hold one side of the wire. The German army holds the other.' },
    { key: 'b', title: 'Lethal gunplay', text: 'Rifle fire kills fast. That holds for you as much as for the man you are aiming at.' },
    { key: 'c', title: 'A minimal HUD', text: 'The screen stays clear, so you read the ground and the noise instead of a display.' },
];

useMotion(root, (section) => {
    if (prefersReducedMotion()) return;

    /* The trenches are inked in as the map comes up the screen. */
    gsap.set('.tmap-draw', { strokeDashoffset: 1 });
    gsap.set(['.tmap-fade', '.tmap-wire', '.tmap-lab'], { opacity: 0 });
    gsap.timeline({ scrollTrigger: { trigger: '.fos-map', start: 'top 75%', end: 'center 45%', scrub: 0.6 } })
        .to('.tmap-br.tmap-draw', { strokeDashoffset: 0, ease: 'none', stagger: 0.12, duration: 1 }, 0)
        .to('.tmap-de.tmap-draw', { strokeDashoffset: 0, ease: 'none', stagger: 0.12, duration: 1 }, 0.15)
        .to('.tmap-fade', { opacity: 1, duration: 0.4, ease: 'none' }, 0.9)
        .to('.tmap-wire', { opacity: 0.75, duration: 0.4, ease: 'none' }, 1.0)
        .to('.tmap-lab', { opacity: 1, duration: 0.3, stagger: 0.04, ease: 'none' }, 1.1);

    gsap.utils.toArray('.fos-note', section).forEach((note, i) => {
        gsap.from(note, { y: -26, opacity: 0, rotation: i % 2 ? 7 : -7, duration: 0.45, ease: 'back.out(1.6)', scrollTrigger: { trigger: note, start: 'top 82%' } });
    });
    gsap.from('.fos-line__head > *', { y: 30, opacity: 0, duration: 0.8, stagger: 0.12, ease: 'power2.out', scrollTrigger: { trigger: '.fos-line__head', start: 'top 80%' } });
}, { reveal: false });
</script>

<template>
    <section id="line" ref="root" class="fos-section fos-line" aria-labelledby="line-title">
        <div class="fos-line__head">
            <p class="fos-kicker">No. 3 · In the line</p>
            <h2 id="line-title" class="fos-display">Two armies, and the ground between</h2>
        </div>

        <div class="fos-paper fos-map">
            <div class="fos-map__sheet">
                <!-- Our own static drawing, inlined so its paths can be animated. -->
                <div v-html="trenchMap"></div>
                <div v-for="note in notes" :key="note.key" class="fos-paper fos-note" :class="`fos-note--${note.key}`">
                    <span class="fos-note__pin" aria-hidden="true"></span>
                    <h3>{{ note.title }}</h3>
                    <p>{{ note.text }}</p>
                </div>
            </div>
            <p class="fos-map__legend">
                <span><i class="fos-key fos-key--br"></i>British trenches</span>
                <span><i class="fos-key fos-key--de"></i>German trenches</span>
                <span><i class="fos-key fos-key--wire">x x x</i> Wire</span>
                <em>Illustration only. Not a real sector.</em>
            </p>
        </div>
    </section>
</template>
