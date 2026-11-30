<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import LogoMark from '@/components/LogoMark.vue';
import { gsap, prefersReducedMotion } from '@/lib/motion';
import { jumpTo } from '@/lib/fieldsOfSorrow';

const bar = ref(null);
const solid = ref(false);
const props = defineProps({ playtest: { type: Boolean, default: false } });

const sections = computed(() => [
    { id: 'regiment', label: 'The Regiment' },
    { id: 'orders', label: 'Decisions' },
    { id: 'line', label: 'The Line' },
    { id: 'y1914', label: '1914' },
    ...(props.playtest ? [{ id: 'playtest', label: 'Playtest' }] : []),
]);

/* The bar only takes on a backing once you have left the front scene. */
const onScroll = () => (solid.value = window.scrollY > window.innerHeight * 0.6);
let intro;

onMounted(() => {
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
    if (!prefersReducedMotion()) intro = gsap.from(bar.value, { opacity: 0, y: -14, duration: 0.6, delay: 2.1, ease: 'power1.out', clearProps: 'transform' });
});
onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    intro?.kill();
});
</script>

<template>
    <header ref="bar" class="fos-bar" :class="{ 'is-solid': solid }">
        <Link class="fos-bar__studio" href="/" aria-label="SiedeStudios home">
            <LogoMark :size="26" color="#eeebe8" />
            <span>SiedeStudios</span>
        </Link>
        <nav class="fos-bar__nav" aria-label="Sections">
            <a v-for="s in sections" :key="s.id" class="fos-bar__link" :href="`#${s.id}`" @click.prevent="jumpTo(s.id)">{{ s.label }}</a>
            <a class="fos-btn fos-btn--poppy" href="#fund" @click.prevent="jumpTo('fund')">Support production</a>
        </nav>
    </header>
</template>
