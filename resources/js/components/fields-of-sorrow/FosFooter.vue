<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import steel from '@/../images/fields-of-sorrow/siede-steel.webp';

const site = computed(() => usePage().props.site ?? {});
const year = new Date().getFullYear();

const links = computed(() => [
    { label: 'Discord', href: site.value.discord_invite },
    { label: 'YouTube', href: site.value.youtube_url },
    { label: 'X', href: site.value.twitter_url },
    { label: 'Contact', href: site.value.contact_email ? `mailto:${site.value.contact_email}` : null },
].filter((link) => link.href));
</script>

<template>
    <footer class="fos-foot">
        <img class="fos-foot__logo" :src="steel" alt="SiedeStudios" width="164" height="195" loading="lazy" />
        <div>
            <p class="fos-foot__name">Fields of Sorrow</p>
            <p>In development at SiedeStudios. The East Pennine Regiment and the people in it are fictional.</p>
            <p v-if="links.length" class="fos-foot__links">
                <a v-for="link in links" :key="link.label" :href="link.href" rel="noopener">{{ link.label }}</a>
            </p>
            <p class="fos-foot__small">
                <span>© {{ year }} SiedeStudios</span>
                <Link href="/">Studio site</Link>
                <Link href="/privacy">Privacy</Link>
                <Link href="/cookies">Cookies</Link>
                <Link href="/terms">Terms</Link>
            </p>
        </div>
    </footer>
</template>
