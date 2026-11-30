<script setup>
import { useId } from 'vue';

/* A round hand-stamp: lettering around the rim and a bar across the middle, like a field post office cancel. */
defineProps({
    top: { type: String, default: '' },
    bottom: { type: String, default: '' },
    mid: { type: String, required: true },
    midSize: { type: Number, default: 30 },
});

const id = useId();
</script>

<template>
    <div class="fos-stamp" aria-hidden="true">
        <svg viewBox="0 0 200 200">
            <defs>
                <path :id="`${id}-top`" d="M24 100a76 76 0 1 1 152 0" />
                <path :id="`${id}-bottom`" d="M14 100a86 86 0 1 0 172 0" />
                <mask :id="`${id}-bar`" maskUnits="userSpaceOnUse" x="-20" y="-20" width="240" height="240">
                    <rect x="-20" y="-20" width="240" height="240" fill="#fff" />
                    <rect x="-20" y="80" width="240" height="41" fill="#000" />
                </mask>
            </defs>
            <g :mask="`url(#${id}-bar)`">
                <circle class="fos-stamp__ring" cx="100" cy="100" r="96" stroke-width="3.4" />
                <circle class="fos-stamp__ring" cx="100" cy="100" r="60" stroke-width="1.5" />
                <text class="fos-stamp__arc"><textPath :href="`#${id}-top`" startOffset="50%" text-anchor="middle">{{ top }}</textPath></text>
                <text class="fos-stamp__arc"><textPath :href="`#${id}-bottom`" startOffset="50%" text-anchor="middle">{{ bottom }}</textPath></text>
            </g>
            <path class="fos-stamp__ring" d="M-10 81.5h220M-10 119.5h220" stroke-width="2.2" />
            <text class="fos-stamp__mid" x="100" y="111.5" text-anchor="middle" :style="{ fontSize: `${midSize}px` }">{{ mid }}</text>
        </svg>
    </div>
</template>
