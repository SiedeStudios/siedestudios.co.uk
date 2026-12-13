<script setup>
import { nextTick, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FosStamp from './FosStamp.vue';
import { useMotion } from '@/composables/useMotion';
import { gsap, prefersReducedMotion } from '@/lib/motion';

defineProps({ number: { type: Number, default: 6 } });

const root = ref(null);
const done = ref(false);
const TERMS = '/fields-of-sorrow/playtest-terms';

const form = useForm({ name: '', email: '', discord: '', terms: false, website: '' });

/* Once the sign-up is recorded the form is stamped, like an attestation paper passed by the recruiting officer. */
const stamp = async () => {
    done.value = true;
    if (prefersReducedMotion()) return;
    await nextTick();
    const mark = root.value?.querySelector('.fos-attest__stamp');
    if (mark) gsap.fromTo(mark, { scale: 2.4, opacity: 0, rotation: 26 }, { scale: 1, opacity: 0.85, rotation: 9, duration: 0.26, ease: 'power4.in' });
};

const submit = () => form.post('/fields-of-sorrow/playtest', { preserveScroll: true, preserveState: true, onSuccess: stamp });

useMotion(root, () => {
    if (prefersReducedMotion()) return;

    gsap.from('.fos-attest', { y: 80, rotation: -6, opacity: 0, duration: 1, ease: 'power3.out', scrollTrigger: { trigger: '.fos-attest', start: 'top 86%' } });
    gsap.from('.fos-playtest__copy > *', { y: 30, opacity: 0, duration: 0.8, stagger: 0.1, ease: 'power2.out', scrollTrigger: { trigger: '.fos-playtest__copy', start: 'top 78%' } });
}, { reveal: false });
</script>

<template>
    <section id="playtest" ref="root" class="fos-section fos-playtest" aria-labelledby="playtest-title">
        <form class="fos-paper fos-attest" novalidate @submit.prevent="submit">
            <div class="fos-attest__top">
                <p class="fos-attest__form">Fields of Sorrow · Playtest</p>
                <p class="fos-attest__no" aria-hidden="true">Form P. 1</p>
            </div>
            <p class="fos-attest__title">Playtest signup</p>

            <template v-if="!done">
                <p class="fos-attest__sub">Questions to be put to the recruit before enlistment.</p>

                <ol class="fos-attest__questions">
                    <li>
                        <label for="fos-pt-name">What is your name?</label>
                        <input id="fos-pt-name" v-model="form.name" class="fos-typed" maxlength="80" autocomplete="name" :aria-invalid="!!form.errors.name" />
                        <p v-if="form.errors.name" class="fos-chit__error" role="alert">{{ form.errors.name }}</p>
                    </li>
                    <li>
                        <label for="fos-pt-email">What is your email address?</label>
                        <input id="fos-pt-email" v-model="form.email" class="fos-typed" type="email" inputmode="email" maxlength="120" autocomplete="email" :aria-invalid="!!form.errors.email" />
                        <p v-if="form.errors.email" class="fos-chit__error" role="alert">{{ form.errors.email }}</p>
                    </li>
                    <li>
                        <label for="fos-pt-discord">What is your username on Discord?</label>
                        <input id="fos-pt-discord" v-model="form.discord" class="fos-typed" maxlength="40" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="e.g. fieldgrey_14" :aria-invalid="!!form.errors.discord" />
                        <p v-if="form.errors.discord" class="fos-chit__error" role="alert">{{ form.errors.discord }}</p>
                    </li>
                </ol>

                <!-- Left empty by people; filled in by bots. -->
                <div class="fos-attest__trap" aria-hidden="true">
                    <label for="fos-pt-website">Website</label>
                    <input id="fos-pt-website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
                </div>

                <label class="fos-chit__check fos-attest__oath">
                    <input v-model="form.terms" type="checkbox" :aria-invalid="!!form.errors.terms" />
                    <span>I have read the <a :href="TERMS" target="_blank" rel="noopener">playtest terms</a> and agree to them. I will not share anything from a playtest with anyone.</span>
                </label>
                <p v-if="form.errors.terms" class="fos-chit__error" role="alert">{{ form.errors.terms }}</p>
                <p v-if="form.errors.website" class="fos-chit__error" role="alert">{{ form.errors.website }}</p>

                <button class="fos-btn fos-btn--ink fos-attest__go" type="submit" :disabled="form.processing">{{ form.processing ? 'One moment…' : 'Put my name down' }}</button>
                <p class="fos-chit__small">We use these details only to choose playtesters and to contact you about playtests. Ask at any time and we will take you off the list.</p>
            </template>

            <div v-else class="fos-attest__done" role="status">
                <p class="fos-attest__done-title">Your name is down.</p>
                <p>If you are picked for a playtest we will send for you by email or on Discord. There is nothing more to do until then.</p>
                <p>Remember what you agreed to: nothing you are shown is shared with anyone.</p>
                <FosStamp class="fos-attest__stamp" top="Playtest roll" mid="Enrolled" bottom="E. Penn. R." :mid-size="34" />
            </div>
        </form>

        <div class="fos-playtest__copy">
            <p class="fos-kicker">No. {{ number }} · Playtest signup</p>
            <h2 id="playtest-title" class="fos-display">Volunteers wanted</h2>
            <p class="fos-body">Fields of Sorrow will be playtested before it is released. Put your name down and, if you are picked, we will send for you by email or on Discord.</p>
            <p class="fos-body">Playtest builds are unfinished and confidential. To sign up you agree to the playtest terms, and the main one is simple: nothing you see or play is shared with anyone.</p>
            <a class="fos-btn fos-btn--ghost" :href="TERMS" target="_blank" rel="noopener">Read the playtest terms</a>
        </div>
    </section>
</template>
