<script setup>
import { onMounted, onBeforeUnmount } from 'vue';
import PageTransition from '@/components/PageTransition.vue';
import FlashToast from '@/components/FlashToast.vue';
import CookieConsent from '@/components/legal/CookieConsent.vue';
import { startSmoothScroll, stopSmoothScroll } from '@/lib/motion';

/* The game has its own look, so its pages drop the studio header, footer and aurora. */
onMounted(() => startSmoothScroll());
onBeforeUnmount(() => stopSmoothScroll());
</script>

<template>
    <div class="relative">
        <slot />
        <PageTransition />
        <FlashToast />
        <CookieConsent />
    </div>
</template>
