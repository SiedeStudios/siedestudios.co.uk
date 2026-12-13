<script setup>
import { ref } from 'vue';
import FosStamp from './FosStamp.vue';
import { useMotion } from '@/composables/useMotion';
import { gsap, prefersReducedMotion } from '@/lib/motion';

const root = ref(null);

const strike = (button, on) => {
    button.classList.toggle('is-struck', on);
    button.setAttribute('aria-pressed', on ? 'true' : 'false');
};

/* Strike a line out by hand: click or tap it. */
const onStrike = (event) => {
    const button = event.target.closest('.fos-strike');
    if (button) strike(button, !button.classList.contains('is-struck'));
};

useMotion(root, (section) => {
    const lines = gsap.utils.toArray('.fos-strike:not([data-keep])', section);

    if (prefersReducedMotion()) {
        lines.forEach((button) => strike(button, true));
        return;
    }

    gsap.from('.fos-card', { y: 80, rotation: 6, opacity: 0, duration: 1, ease: 'power3.out', scrollTrigger: { trigger: '.fos-card', start: 'top 85%' } });
    gsap.from('.fos-orders__copy > *', { y: 30, opacity: 0, duration: 0.8, stagger: 0.1, ease: 'power2.out', scrollTrigger: { trigger: '.fos-orders__copy', start: 'top 75%' } });

    /* The card fills itself in as it comes into view: lines struck, then signed, then cancelled. */
    const done = 0.35 + lines.length * 0.16;
    const fill = gsap.timeline({ scrollTrigger: { trigger: '.fos-card', start: 'top 55%', once: true } });
    lines.forEach((button, i) => fill.call(() => !button.classList.contains('is-struck') && strike(button, true), null, 0.35 + i * 0.16));
    fill.fromTo('.fos-card__hand', { opacity: 0, clipPath: 'inset(0 100% 0 0)' }, { opacity: 1, clipPath: 'inset(0 0% 0 0)', duration: 0.9, ease: 'power1.inOut' }, done)
        .fromTo('.fos-card__censor', { opacity: 0, scale: 1.9 }, { opacity: 0.8, scale: 1, duration: 0.2, ease: 'power4.in' }, done + 0.9)
        .fromTo('.fos-card__post', { opacity: 0, scale: 1.9 }, { opacity: 0.7, scale: 1, duration: 0.2, ease: 'power4.in' }, done + 1.35);
}, { reveal: false });
</script>

<template>
    <section id="orders" ref="root" class="fos-section fos-orders" aria-labelledby="orders-title">
        <div class="fos-orders__copy">
            <p class="fos-kicker">No. 2 · Decisions</p>
            <h2 id="orders-title" class="fos-display">Sentences not required may be erased.</h2>
            <p class="fos-body">The Army issued this card to its soldiers. You could not write on it. You struck out the lines that were not true, signed it, and it went home.</p>
            <p class="fos-body">Fields of Sorrow asks you for the same kind of answer. You decide, and the campaign and its ending follow from what you decided.</p>
            <p id="card-hint" class="fos-hint">Strike a line out yourself: click or tap it.</p>
        </div>

        <div class="fos-paper fos-card" aria-describedby="card-hint" @click="onStrike">
            <p class="fos-card__rule">NOTHING is to be written on this side except the date and signature of the sender. Sentences not required may be erased. <u>If anything else is added the post card will be destroyed.</u></p>
            <ul class="fos-card__lines">
                <li><button type="button" class="fos-strike" aria-pressed="false" data-keep>I am quite well.</button></li>
                <li>
                    <button type="button" class="fos-strike" aria-pressed="false">I have been admitted into hospital</button>
                    <span class="fos-card__brace"><button type="button" class="fos-strike" aria-pressed="false">sick</button><button type="button" class="fos-strike" aria-pressed="false">wounded</button></span>
                    <span class="fos-card__brace fos-card__brace--r"><button type="button" class="fos-strike" aria-pressed="false">and am going on well.</button><button type="button" class="fos-strike" aria-pressed="false">and hope to be discharged soon.</button></span>
                </li>
                <li><button type="button" class="fos-strike" aria-pressed="false">I am being sent down to the base.</button></li>
                <li>
                    <button type="button" class="fos-strike" aria-pressed="false">I have received your</button>
                    <span class="fos-card__brace"><button type="button" class="fos-strike" aria-pressed="false">letter dated ..........</button><button type="button" class="fos-strike" aria-pressed="false">telegram „ ..........</button><button type="button" class="fos-strike" aria-pressed="false">parcel „ ..........</button></span>
                </li>
                <li><button type="button" class="fos-strike" aria-pressed="false" data-keep>Letter follows at first opportunity.</button></li>
                <li>
                    <button type="button" class="fos-strike" aria-pressed="false">I have received no letter from you</button>
                    <span class="fos-card__brace"><button type="button" class="fos-strike" aria-pressed="false">lately</button><button type="button" class="fos-strike" aria-pressed="false">for a long time.</button></span>
                </li>
            </ul>
            <p class="fos-card__sign">Signature only <span class="fos-card__dots"><i class="fos-card__hand">E. Penn. R.</i></span></p>
            <p class="fos-card__sign">Date <span class="fos-card__dots"></span></p>
            <p class="fos-card__foot">[Postage must be prepaid on any letter or post card addressed to the sender of this card.]</p>
            <p class="fos-card__src">Field Service Post Card, Army Form A. 2042</p>

            <FosStamp class="fos-card__post" top="Field Post Office" mid="4 AU 14" bottom="No. 37" :mid-size="34" />
            <div class="fos-card__censor" aria-hidden="true">
                <svg viewBox="0 0 120 108">
                    <path d="M31 3h58l28 51-28 51H31L3 54Z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round" />
                    <text x="60" y="38" text-anchor="middle" font-size="15" letter-spacing="2.4" fill="currentColor" style="font-family: var(--fos-typed)">PASSED</text>
                    <text x="60" y="62" text-anchor="middle" font-size="17" letter-spacing="2" fill="currentColor" style="font-family: var(--fos-display)">FIELD CENSOR</text>
                    <text x="60" y="86" text-anchor="middle" font-size="19" letter-spacing="3" fill="currentColor" style="font-family: var(--fos-typed)">1247</text>
                </svg>
            </div>
        </div>
    </section>
</template>
