<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { useMotion } from '@/composables/useMotion';
import { gsap, prefersReducedMotion } from '@/lib/motion';
import ridgeFar from '@/../images/fields-of-sorrow/ridge-far.webp';
import ridgeNear from '@/../images/fields-of-sorrow/ridge-near.webp';
import poppies from '@/../images/fields-of-sorrow/poppies.webp';

/*
 * The ground the whole page stands on: night sky, drifting smoke and the
 * ridge with its wire, held behind everything while the page scrolls over
 * it. With `live`, shells burst on the horizon, flares go up and ash drifts.
 */
const props = defineProps({ live: { type: Boolean, default: true } });

const root = ref(null);
const ash = ref(null);
const flare = ref(null);

/* Ambient effects reschedule themselves, so they need switching off by hand when the page is left. */
let alive = true;
let raf = 0;
let onResize = null;

useMotion(root, (scene) => {
    const reduce = prefersReducedMotion();

    if (props.live) {
        /* Past the front, the scenery settles back so the paper on top of it is easy to read. */
        const settle = gsap.timeline({ scrollTrigger: { start: 0, end: () => window.innerHeight, scrub: true, invalidateOnRefresh: true } });
        settle.to('.fos-backdrop__veil', { opacity: 1, ease: 'none' }, 0);
        if (!reduce) {
            settle.to('.fos-ridge--far', { yPercent: 14, ease: 'none' }, 0)
                .to(['.fos-ridge--near', '.fos-ridge--poppies'], { yPercent: 26, ease: 'none' }, 0)
                .to('.fos-backdrop__smoke', { yPercent: 5, ease: 'none' }, 0);
        }
    }

    if (!props.live || reduce) return;

    const flashes = gsap.utils.toArray('[data-flash]', scene);
    const beyondFront = () => window.scrollY > window.innerHeight * 0.8;

    /* One shell burst on the horizon: hard attack, flicker, slow decay. The front title catches the light. */
    const shell = (el, power = 1) => {
        window.dispatchEvent(new CustomEvent('fos:shell', { detail: { power } }));
        return gsap.timeline()
            .to(el, { opacity: power, duration: 0.05, ease: 'none' })
            .to(el, { opacity: power * 0.45, duration: 0.07, ease: 'power1.out' })
            .to(el, { opacity: power * 0.85, duration: 0.05, ease: 'power1.out' })
            .to(el, { opacity: 0, duration: 1.3 + Math.random() * 0.8, ease: 'power2.out' });
    };
    const place = (el) => el.style.setProperty('--x', `${(8 + Math.random() * 84).toFixed(1)}%`);

    const barrage = () => {
        if (!alive) return;
        if (!document.hidden) {
            const el = flashes[Math.floor(Math.random() * flashes.length)];
            place(el);
            shell(el, el.classList.contains('fos-flash--far') ? 0.5 : 0.55 + Math.random() * 0.45);
            if (Math.random() < 0.3) {
                gsap.delayedCall(0.25 + Math.random() * 0.3, () => {
                    if (!alive) return;
                    const second = flashes[(flashes.indexOf(el) + 1) % flashes.length];
                    place(second);
                    shell(second, 0.4);
                });
            }
        }
        /* Further down the page the guns are heard less often. */
        gsap.delayedCall((2.2 + Math.random() * 4.5) * (beyondFront() ? 1.8 : 1), barrage);
    };

    /* A flare (Very light) goes up, hangs and sinks, and the ground shows for a few seconds. */
    const sendFlare = () => {
        if (!alive) return;
        if (!document.hidden) {
            const w = scene.clientWidth;
            const h = scene.clientHeight;
            const horizon = Math.max(w * 0.1135, 170);
            const x0 = w * (0.55 + Math.random() * 0.3);
            const dx = (Math.random() - 0.5) * w * 0.12;
            const top = h * (0.16 + Math.random() * 0.12);
            gsap.timeline()
                .set(flare.value, { x: x0, y: h - horizon, opacity: 0 })
                .to(flare.value, { opacity: 1, duration: 0.25, ease: 'power1.out' }, 0)
                .to(flare.value, { y: top, duration: 1.5, ease: 'power2.out' }, 0)
                .to(flare.value, { x: x0 + dx, duration: 7.5, ease: 'sine.inOut' }, 0)
                .to(flare.value, { y: top + h * 0.22, duration: 6, ease: 'sine.in' }, 1.5)
                .to(flare.value, { opacity: 0, duration: 1.6, ease: 'power1.in' }, 5.6)
                .to(scene.querySelector('.fos-ridge--poppies'), { filter: 'brightness(1.9)', duration: 1.2, ease: 'power1.inOut', yoyo: true, repeat: 1, repeatDelay: 3.2 }, 0.6);
        }
        gsap.delayedCall(15 + Math.random() * 12, sendFlare);
    };

    /* Opening: dark, then one shell lights the field. */
    gsap.set('.fos-backdrop__scene', { opacity: 0 });
    gsap.timeline({ delay: 0.15 })
        .to('.fos-backdrop__scene', { opacity: 1, duration: 1.1, ease: 'power1.out' })
        .add(() => {
            flashes[1].style.setProperty('--x', '30%');
            shell(flashes[1], 1);
        }, 0.9)
        .add(() => {
            gsap.delayedCall(2.5, barrage);
            gsap.delayedCall(6, sendFlare);
        }, 2.8);

    /* Ash and embers on the wind. */
    const canvas = ash.value;
    const paint = canvas.getContext('2d');
    let parts = [];
    let w = 0;
    let h = 0;
    let last = 0;

    const size = () => {
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        w = scene.clientWidth;
        h = scene.clientHeight;
        canvas.width = w * dpr;
        canvas.height = h * dpr;
        paint.setTransform(dpr, 0, 0, dpr, 0, 0);
        parts = Array.from({ length: Math.round(Math.min(90, w / 16)) }, () => ({
            x: Math.random() * w,
            y: Math.random() * h,
            vx: 8 + Math.random() * 26,
            vy: -(6 + Math.random() * 20),
            r: 0.6 + Math.random() * 1.5,
            a: 0.12 + Math.random() * 0.4,
            ph: Math.random() * 6.28,
            ember: Math.random() < 0.18,
        }));
    };
    const tick = (t) => {
        const dt = Math.min(0.05, (t - last) / 1000 || 0);
        last = t;
        paint.clearRect(0, 0, w, h);
        for (const p of parts) {
            p.x += (p.vx + Math.sin(t / 900 + p.ph) * 9) * dt;
            p.y += p.vy * dt;
            if (p.x > w + 10) p.x = -10;
            if (p.y < -10) {
                p.y = h + 10;
                p.x = Math.random() * w;
            }
            paint.globalAlpha = p.a * (0.6 + 0.4 * Math.sin(t / (p.ember ? 180 : 600) + p.ph));
            paint.fillStyle = p.ember ? '#ff9a4a' : '#c2bbae';
            paint.beginPath();
            paint.arc(p.x, p.y, p.r, 0, 6.2832);
            paint.fill();
        }
        raf = requestAnimationFrame(tick);
    };

    size();
    onResize = size;
    window.addEventListener('resize', onResize);
    raf = requestAnimationFrame(tick);
}, { reveal: false });

onBeforeUnmount(() => {
    alive = false;
    cancelAnimationFrame(raf);
    if (onResize) window.removeEventListener('resize', onResize);
});
</script>

<template>
    <div ref="root" class="fos-backdrop" :class="{ 'fos-backdrop--still': !live }" aria-hidden="true">
        <div class="fos-backdrop__scene">
            <div class="fos-sky"></div>
            <div class="fos-backdrop__smoke">
                <div class="fos-smoke fos-smoke--a"></div>
                <div class="fos-smoke fos-smoke--b"></div>
            </div>
            <div class="fos-glow"></div>
            <div class="fos-flash" data-flash style="--x: 22%"><i></i></div>
            <div class="fos-flash" data-flash style="--x: 71%"><i></i></div>
            <div class="fos-flash fos-flash--far" data-flash style="--x: 48%"><i></i></div>
            <div ref="flare" class="fos-flare"><b></b></div>
            <img class="fos-ridge fos-ridge--far" :src="ridgeFar" alt="" width="1920" height="320" />
            <img class="fos-ridge fos-ridge--near" :src="ridgeNear" alt="" width="1920" height="440" />
            <img class="fos-ridge fos-ridge--poppies" :src="poppies" alt="" width="1920" height="320" />
            <canvas ref="ash" class="fos-ash"></canvas>
        </div>
        <div class="fos-backdrop__veil"></div>
    </div>
</template>
