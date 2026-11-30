<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useMotion } from '@/composables/useMotion';
import { gsap, prefersReducedMotion } from '@/lib/motion';
import { fundMoney } from '@/lib/fieldsOfSorrow';

const props = defineProps({ fund: { type: Object, required: true }, number: { type: Number, default: 6 } });

const root = ref(null);
const otherInput = ref(null);
const money = (amount) => fundMoney(amount, props.fund.currency);

/* The second preset starts selected, as a gentle default. */
const choice = ref(props.fund.presets[1] ?? props.fund.presets[0] ?? 'other');
const other = ref('');
const form = useForm({ amount: '', name: '', list_me: false });

const shown = ref(prefersReducedMotion() ? props.fund.raised : 0);
const percent = computed(() => (props.fund.goal ? Math.min(100, (props.fund.raised / props.fund.goal) * 100) : 0));
const chitNo = computed(() => String(props.fund.count + 1).padStart(5, '0'));

const pickOther = () => {
    choice.value = 'other';
    otherInput.value?.focus();
};

const submit = () => {
    form.clearErrors();
    form
        .transform((data) => ({ ...data, amount: choice.value === 'other' ? other.value : String(choice.value) }))
        .post('/fields-of-sorrow/donate', { preserveScroll: true });
};

useMotion(root, () => {
    if (prefersReducedMotion()) return;

    gsap.from('.fos-chit', { y: 70, rotation: 4, opacity: 0, duration: 0.9, ease: 'power3.out', scrollTrigger: { trigger: '.fos-chit', start: 'top 88%' } });
    gsap.from('.fos-fund__copy > *', { y: 30, opacity: 0, duration: 0.8, stagger: 0.1, ease: 'power2.out', scrollTrigger: { trigger: '.fos-fund__copy', start: 'top 78%' } });

    if (props.fund.count > 0) {
        const counter = { value: 0 };
        gsap.to(counter, {
            value: props.fund.raised,
            duration: 1.6,
            ease: 'power2.out',
            scrollTrigger: { trigger: '.fos-tally', start: 'top 85%' },
            onUpdate: () => (shown.value = Math.round(counter.value)),
            onComplete: () => (shown.value = props.fund.raised),
        });
        gsap.from('.fos-tally__bar i', { scaleX: 0, transformOrigin: 'left center', duration: 1.6, ease: 'power2.out', scrollTrigger: { trigger: '.fos-tally', start: 'top 85%' } });
    }
}, { reveal: false });
</script>

<template>
    <section id="fund" ref="root" class="fos-section fos-fund" aria-labelledby="fund-title">
        <div class="fos-fund__copy">
            <p class="fos-kicker">No. {{ number }} · Production fund</p>
            <h2 id="fund-title" class="fos-display">Help us finish it</h2>
            <p class="fos-body">Fields of Sorrow is in development and has no store page yet. If you want to see it finished, you can put money towards making it.</p>
            <p class="fos-body">A donation is a gift to the studio. It is not a pre-order and it does not buy a copy of the game.</p>

            <div class="fos-tally">
                <template v-if="fund.count > 0">
                    <p class="fos-tally__sum">{{ money(shown) }}</p>
                    <p class="fos-tally__by">given by {{ fund.count }} {{ fund.count === 1 ? 'supporter' : 'supporters' }}<template v-if="fund.goal"> towards {{ money(fund.goal) }}</template></p>
                    <div v-if="fund.goal" class="fos-tally__bar" role="img" :aria-label="`${Math.round(percent)} per cent of the target`"><i :style="{ width: `${percent}%` }"></i></div>
                </template>
                <p v-else class="fos-tally__by">No donations yet. Yours would be the first.</p>
            </div>

            <div v-if="fund.supporters.length" class="fos-roll">
                <h3 class="fos-roll__title">Supporters</h3>
                <ul class="fos-roll__list">
                    <li v-for="(name, i) in fund.supporters" :key="i">{{ name }}</li>
                </ul>
            </div>
        </div>

        <form class="fos-paper fos-chit" novalidate @submit.prevent="submit">
            <div class="fos-chit__top">
                <p class="fos-chit__form">Fields of Sorrow · Production Fund</p>
                <p class="fos-chit__no" aria-hidden="true">No. {{ chitNo }}</p>
            </div>
            <p class="fos-chit__title">Donation</p>

            <p v-if="!fund.open" class="fos-chit__error" role="status">The fund is not open yet. Please come back soon.</p>
            <p v-else-if="form.errors.amount" class="fos-chit__error" role="alert">{{ form.errors.amount }}</p>

            <fieldset class="fos-chit__amounts">
                <legend>Amount</legend>
                <label v-for="preset in fund.presets" :key="preset" class="fos-amt">
                    <input v-model="choice" type="radio" name="amount" :value="preset" />
                    <span>{{ money(preset) }}</span>
                    <svg class="fos-amt__ring" viewBox="0 0 120 60" preserveAspectRatio="none" aria-hidden="true"><path pathLength="1" d="M17 38C8 20 34 7 66 7c30 0 49 11 46 27-3 15-32 21-58 20C30 53 9 45 13 29c3-10 17-17 33-19" /></svg>
                </label>
                <label class="fos-amt fos-amt--other">
                    <input v-model="choice" type="radio" name="amount" value="other" @change="pickOther" />
                    <span>Other</span>
                    <svg class="fos-amt__ring" viewBox="0 0 120 60" preserveAspectRatio="none" aria-hidden="true"><path pathLength="1" d="M15 33C10 17 38 6 68 8c28 2 46 13 43 28-3 14-31 19-57 18C31 53 11 47 12 31c1-11 16-19 34-21" /></svg>
                </label>
                <label v-show="choice === 'other'" class="fos-chit__other" for="fos-amount-other">Other amount
                    <input id="fos-amount-other" ref="otherInput" v-model="other" class="fos-typed" inputmode="decimal" autocomplete="off" placeholder="e.g. 15" @input="choice = 'other'" />
                </label>
            </fieldset>

            <label class="fos-chit__field" for="fos-donor-name">Name for the supporters’ list <small>(optional)</small>
                <input id="fos-donor-name" v-model="form.name" class="fos-typed" maxlength="40" autocomplete="name" />
            </label>
            <p v-if="form.errors.name" class="fos-chit__error" role="alert" style="margin: 0.6rem 0 0">{{ form.errors.name }}</p>
            <label class="fos-chit__check"><input v-model="form.list_me" type="checkbox" /> <span>Show this name on the site</span></label>

            <button class="fos-btn fos-btn--ink fos-chit__go" type="submit" :disabled="!fund.open || form.processing">{{ form.processing ? 'One moment…' : 'Donate with PayPal' }}</button>
            <p class="fos-chit__small">PayPal takes the payment. We store the amount, the PayPal transaction number and the name above if you gave one. We do not store your email address or card details.</p>
        </form>
    </section>
</template>
