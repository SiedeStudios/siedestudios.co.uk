<script setup>
import { ref } from 'vue';
import { useMotion } from '@/composables/useMotion';
import { gsap, prefersReducedMotion } from '@/lib/motion';

defineProps({ film: { type: Object, required: true } });

const root = ref(null);
const video = ref(null);
const started = ref(false);

/* The reel waits behind its poster; the player's own controls take over once it runs. */
const run = () => {
    started.value = true;
    video.value?.play().catch(() => {});
};

useMotion(root, () => {
    if (prefersReducedMotion()) return;

    gsap.from('.fos-reel__frame', { scale: 0.94, opacity: 0, duration: 0.9, ease: 'power2.out', scrollTrigger: { trigger: '.fos-reel__frame', start: 'top 85%' } });
    gsap.from('.fos-reel__copy > *', { y: 30, opacity: 0, duration: 0.8, stagger: 0.1, ease: 'power2.out', scrollTrigger: { trigger: '.fos-reel__copy', start: 'top 80%' } });
}, { reveal: false });
</script>

<template>
    <section id="reel" ref="root" class="fos-section fos-reel" aria-labelledby="reel-title">
        <div class="fos-reel__copy">
            <p class="fos-kicker">No. 5 · From the studio</p>
            <h2 id="reel-title" class="fos-display">{{ film.intro ? 'The opening film' : 'SiedeStudios' }}</h2>
            <p class="fos-body">{{ film.intro ? 'The film that opens Fields of Sorrow, from Sarajevo to the Channel.' : 'We are the studio making Fields of Sorrow. This is the ident that plays before the game.' }}</p>
        </div>

        <figure class="fos-reel__frame">
            <div class="fos-reel__gate">
                <video ref="video" :controls="started" preload="none" playsinline :poster="film.poster" :src="film.src"></video>
                <button v-if="!started" type="button" class="fos-reel__play" @click="run"><i aria-hidden="true"></i><span>Run the reel</span></button>
            </div>
            <figcaption class="fos-reel__caption">{{ film.intro ? 'Reel 1 · Thirty-seven days' : 'Studio ident · SiedeStudios' }}</figcaption>
        </figure>
    </section>
</template>
