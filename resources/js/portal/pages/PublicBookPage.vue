<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import FormField from '@/components/FormField.vue';
import { normaliseCode } from '@/lib/security';
import PracticeMark from '@/portal/components/PracticeMark.vue';
import ServiceChoice from '@/portal/components/ServiceChoice.vue';
import SlotPicker from '@/portal/components/SlotPicker.vue';
import http, { validationErrors } from '@/portal/http';
import {
    bookingProblem,
    dayLabel,
    dayOf,
    findSlot,
    practiceWhen,
    priceText,
    publicBookingPayload,
    slotRange,
} from '@/portal/lib/booking';
import { zoneLabel } from '@/portal/lib/portal';
import { useSessionStore } from '@/portal/stores/session';
import { useToastStore } from '@/stores/toast';

/**
 * The practice's public booking page (docs/spec/12, "Javna stranica za zakazivanje"):
 * portal.astrolabepractice.com/book/<practice>, for people who are not its clients yet.
 * Choose a service, a free time on this device's clock, then give a name, an email
 * address and a message. Nothing is booked yet: the address gets a link and a code,
 * and once either comes back the person is the practice's client, signed in to the
 * portal, and the time is a request the practice confirms. The code can be typed
 * right here; if the time went meanwhile, the fresh free times come back to pick again.
 */
const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const session = useSessionStore();
const toast = useToastStore();

const STEPS = ['service', 'time', 'details'];

const deviceZone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
const page = ref(null);
const state = ref('loading');
const service = ref(null);
const slots = ref(null);
const slotsFailed = ref(false);
const selected = ref(null);
const step = ref('service');
const form = ref({ first_name: '', last_name: '', email: '', message: '', location: null });
const errors = ref({});
const notice = ref(null);
const busy = ref(false);
const sentTo = ref(null);
const code = ref('');

const slug = computed(() => String(route.params.slug ?? ''));
const zone = computed(() => deviceZone || page.value?.practice_timezone || 'UTC');
const chosen = computed(() => (slots.value ? findSlot(slots.value, selected.value) : null));
const chosenWhen = computed(() => (chosen.value ? when(chosen.value) : null));
const practiceChosenWhen = computed(() =>
    practiceWhen(chosen.value, locale.value, zone.value, page.value?.practice_timezone),
);
const practiceName = computed(() => page.value?.practice?.name ?? '');

onMounted(load);

onBeforeUnmount(() => {
    session.shownPractice = null;
});

async function load() {
    try {
        const response = await http.get(`/book/${encodeURIComponent(slug.value)}`, { skipAuthRedirect: true });
        page.value = response.data.data;
        session.shownPractice = page.value.practice;
        state.value = page.value.services.length ? 'open' : 'empty';
    } catch (error) {
        state.value = error?.response?.status === 404 ? 'closed' : 'failed';
    }
}

async function loadSlots() {
    slotsFailed.value = false;
    const id = service.value.id;

    try {
        const response = await http.get(`/book/${encodeURIComponent(slug.value)}/slots`, {
            params: { service_id: id },
            skipAuthRedirect: true,
        });
        if (service.value?.id === id) slots.value = response.data.data.slots;
    } catch (error) {
        handle(bookingProblem(error));
        if (slots.value === null) slotsFailed.value = true;
    }
}

function choose(item) {
    notice.value = null;
    service.value = item;
    slots.value = null;
    selected.value = null;
    form.value.location = null;
    step.value = 'time';
    loadSlots();
}

function goTo(name) {
    notice.value = null;
    if (name === 'service') service.value = null;
    step.value = name;
}

function place(value) {
    form.value.location = value;
    errors.value = { ...errors.value, location_type: undefined };
}

async function ask() {
    if (service.value.location_type === 'either' && !form.value.location) {
        errors.value = { location_type: t('portal.booking.whereRequired') };

        return;
    }

    busy.value = true;
    errors.value = {};
    notice.value = null;

    try {
        const response = await http.post(
            `/book/${encodeURIComponent(slug.value)}/requests`,
            publicBookingPayload({
                service: service.value,
                startsAt: chosen.value.starts_at,
                timezone: zone.value,
                ...form.value,
            }),
            { skipAuthRedirect: true },
        );
        sentTo.value = response.data.data.email;
        code.value = '';
        step.value = 'sent';
    } catch (error) {
        const problem = bookingProblem(error);

        if (problem.code === 'invalid') {
            errors.value = validationErrors(error) ?? {};
            const other = Object.entries(errors.value).find(
                ([field]) => !['first_name', 'last_name', 'email', 'message', 'location_type'].includes(field),
            );
            if (other) notice.value = { tone: 'n-warn', text: other[1] };
        } else {
            handle(problem);
        }
    } finally {
        busy.value = false;
    }
}

/** The code from the email, typed here: the request goes to the practice and the portal opens. */
async function verify(startsAt = null) {
    busy.value = true;
    errors.value = {};
    notice.value = null;

    try {
        const response = await http.post(
            '/booking-requests/confirm',
            { email: sentTo.value, code: code.value, ...(startsAt ? { starts_at: startsAt } : {}) },
            { skipAuthRedirect: true },
        );
        session.shownPractice = null;
        session.apply(response.data.data);
        toast.success(t('portal.publicBooking.confirmed', { practice: practiceName.value }));
        router.replace({ name: 'appointments' });
    } catch (error) {
        const problem = bookingProblem(error);

        if (problem.code === 'invalid') {
            errors.value = validationErrors(error) ?? {};
        } else {
            handle(problem);
        }
    } finally {
        busy.value = false;
    }
}

/** After a time went while the address was confirmed: the same code, another time. */
function confirmAnother() {
    verify(chosen.value.starts_at);
}

function handle(problem) {
    switch (problem.code) {
        case 'slot_taken':
            notice.value = { tone: 'n-warn', text: t('portal.booking.slotTaken') };
            if (problem.slots) slots.value = problem.slots;
            else if (service.value) loadSlots();
            selected.value = null;
            // Before the email went: choose again. After it: choose again and confirm with the same code.
            step.value = step.value === 'sent' || step.value === 'repick' ? 'repick' : 'time';
            break;
        case 'booking_disabled':
        case 'not_found':
            state.value = 'closed';
            break;
        case 'too_many':
            notice.value = { tone: 'n-warn', text: t('portal.publicBooking.tooMany') };
            break;
        default:
            toast.error(t('portal.errors.generic'));
    }
}

function when(item) {
    return {
        day: dayLabel(dayOf(item.starts_at, zone.value), locale.value).full,
        time: slotRange(item, locale.value, zone.value),
        zone: zoneLabel(zone.value, item.starts_at, locale.value),
    };
}
</script>

<template>
    <p v-if="state === 'loading'" class="text-ink-3">{{ t('common.loading') }}</p>

    <template v-else-if="state === 'closed' || state === 'failed'">
        <div v-if="page?.practice" class="mb-5 flex items-center gap-3">
            <PracticeMark :practice="page.practice" size="lg" />
            <div class="font-serif text-xl break-words">{{ page.practice.name }}</div>
        </div>
        <h1>{{ t(`portal.publicBooking.${state}.title`) }}</h1>
        <p class="sub">{{ t(`portal.publicBooking.${state}.body`) }}</p>
    </template>

    <template v-else>
        <div class="mb-5 flex items-center gap-3">
            <PracticeMark :practice="page.practice" size="lg" />
            <div class="min-w-0">
                <div class="eyebrow">{{ t('portal.publicBooking.eyebrow') }}</div>
                <div class="font-serif text-xl break-words">{{ page.practice.name }}</div>
            </div>
        </div>

        <p v-if="state === 'empty'" class="sub">{{ t('portal.publicBooking.empty') }}</p>

        <template v-else>
            <ol v-if="STEPS.includes(step)" class="book-steps mb-4" :aria-label="t('portal.booking.steps.label')">
                <li
                    v-for="(name, index) in STEPS"
                    :key="name"
                    :class="{ 'is-done': STEPS.indexOf(step) > index }"
                    :aria-current="step === name ? 'step' : undefined"
                >
                    <button
                        v-if="STEPS.indexOf(step) > index"
                        type="button"
                        class="step-back"
                        @click="goTo(name)"
                        v-tip="t(`tips.portal.booking.steps.${name}`)"
                    >
                        <span class="n" aria-hidden="true">{{ index + 1 }}</span>
                        {{ t(`portal.publicBooking.steps.${name}`) }}
                    </button>
                    <template v-else>
                        <span class="n" aria-hidden="true">{{ index + 1 }}</span>
                        {{ t(`portal.publicBooking.steps.${name}`) }}
                    </template>
                </li>
            </ol>

            <div v-if="notice" class="notice mb-4" :class="notice.tone" role="alert">{{ notice.text }}</div>

            <!-- Step 1: the service. -->
            <template v-if="step === 'service'">
                <h1>{{ t('portal.publicBooking.title') }}</h1>
                <p class="sub">{{ t('portal.publicBooking.sub') }}</p>
                <ServiceChoice :services="page.services" @choose="choose" />
                <p class="mt-3 text-xs text-ink-3">{{ t('portal.booking.priceNote') }}</p>
                <div v-if="page.client_note" class="notice n-neutral mt-4">
                    <div class="min-w-0">
                        <strong>{{ t('portal.booking.fromPractice') }}</strong>
                        <p class="break-words whitespace-pre-line">{{ page.client_note }}</p>
                    </div>
                </div>
            </template>

            <!-- Step 2: the time (and again, if it went while the address was confirmed). -->
            <template v-else-if="step === 'time' || step === 'repick'">
                <h1 class="min-w-0 break-words">{{ service.name }}</h1>
                <p class="sub">{{ t('portal.booking.sub.time') }}</p>
                <div v-if="slots === null && slotsFailed" class="flex flex-wrap items-center gap-3">
                    <span class="text-sm text-ink-3">{{ t('portal.errors.generic') }}</span>
                    <button type="button" class="btn btn-sm" @click="loadSlots" v-tip="t('tips.portal.booking.retry')">
                        <AppIcon name="retry" />
                        {{ t('portal.booking.retry') }}
                    </button>
                </div>
                <p v-else-if="slots === null" class="text-ink-3">{{ t('common.loading') }}</p>
                <SlotPicker v-else v-model="selected" :slots="slots" :time-zone="zone" :days="page.max_days_ahead" />
                <div v-if="slots?.length" class="mt-4 flex flex-wrap items-center gap-3">
                    <button
                        v-if="step === 'time'"
                        type="button"
                        class="btn btn-primary"
                        :disabled="!chosen"
                        @click="step = 'details'"
                        v-tip="t('tips.portal.booking.continue')"
                    >
                        {{ t('portal.booking.continue') }}<AppIcon name="continue" />
                    </button>
                    <button
                        v-else
                        type="button"
                        class="btn btn-primary"
                        :disabled="!chosen || busy"
                        @click="confirmAnother"
                        v-tip="t('tips.portal.publicBooking.confirm')"
                    >
                        <AppIcon name="send" />{{ t('portal.publicBooking.confirm') }}
                    </button>
                    <span v-if="chosenWhen" class="text-sm text-ink-2"
                        >{{ chosenWhen.day }} · {{ chosenWhen.time }}
                        <span class="text-xs text-ink-3">· {{ chosenWhen.zone }}</span></span
                    >
                </div>
            </template>

            <!-- Step 3: who is asking. -->
            <form v-else-if="step === 'details'" class="space-y-4" novalidate @submit.prevent="ask">
                <dl class="book-summary">
                    <dt>{{ t('portal.booking.summary.service') }}</dt>
                    <dd>{{ service.name }}</dd>
                    <dt>{{ t('portal.booking.summary.day') }}</dt>
                    <dd>{{ chosenWhen.day }}</dd>
                    <dt>{{ t('portal.booking.summary.time') }}</dt>
                    <dd>
                        {{ chosenWhen.time }} <span class="text-xs text-ink-3">· {{ chosenWhen.zone }}</span>
                    </dd>
                    <template v-if="practiceChosenWhen">
                        <dt>{{ t('portal.booking.summary.practiceTime') }}</dt>
                        <dd>
                            <template v-if="practiceChosenWhen.day">{{ practiceChosenWhen.day }}<br /></template>
                            {{ practiceChosenWhen.time }}
                            <span class="text-xs text-ink-3">· {{ practiceChosenWhen.zone }}</span>
                        </dd>
                    </template>
                    <template v-if="service.location_type !== 'either'">
                        <dt>{{ t('portal.booking.summary.where') }}</dt>
                        <dd>{{ t(`portal.appointments.location.${service.location_type}`) }}</dd>
                    </template>
                    <template v-if="service.price">
                        <dt>{{ t('portal.booking.summary.price') }}</dt>
                        <dd>{{ t('portal.booking.price', { price: priceText(service.price, locale) }) }}</dd>
                    </template>
                </dl>

                <div v-if="service.location_type === 'either'" class="field">
                    <span id="public-book-where" class="label">{{ t('portal.booking.where') }}</span>
                    <div class="seg" role="group" aria-labelledby="public-book-where">
                        <button
                            v-for="value in ['online', 'in_person']"
                            :key="value"
                            type="button"
                            :aria-pressed="form.location === value ? 'true' : 'false'"
                            @click="place(value)"
                        >
                            {{ t(`portal.appointments.location.${value}`) }}
                        </button>
                    </div>
                    <div v-if="errors.location_type" class="error" role="alert">{{ errors.location_type }}</div>
                </div>

                <div class="row">
                    <FormField
                        v-slot="{ id, aria }"
                        :label="t('portal.publicBooking.firstName')"
                        :error="errors.first_name"
                    >
                        <input
                            :id="id"
                            v-model="form.first_name"
                            v-bind="aria"
                            class="input"
                            autocomplete="given-name"
                            maxlength="100"
                            required
                        />
                    </FormField>
                    <FormField
                        v-slot="{ id, aria }"
                        :label="t('portal.publicBooking.lastName')"
                        :error="errors.last_name"
                    >
                        <input
                            :id="id"
                            v-model="form.last_name"
                            v-bind="aria"
                            class="input"
                            autocomplete="family-name"
                            maxlength="100"
                        />
                    </FormField>
                </div>
                <FormField
                    v-slot="{ id, aria }"
                    :label="t('portal.fields.email')"
                    :hint="t('portal.publicBooking.emailHint')"
                    :error="errors.email"
                >
                    <input
                        :id="id"
                        v-model="form.email"
                        v-bind="aria"
                        class="input"
                        type="email"
                        autocomplete="email"
                        inputmode="email"
                        maxlength="255"
                        required
                    />
                </FormField>
                <FormField
                    v-slot="{ id, aria }"
                    :label="t('portal.booking.message')"
                    :hint="t('portal.booking.messageHint')"
                    :error="errors.message"
                >
                    <textarea
                        :id="id"
                        v-model="form.message"
                        v-bind="aria"
                        class="input block"
                        rows="3"
                        maxlength="1000"
                    />
                </FormField>

                <div v-if="page.client_note" class="notice n-neutral">
                    <div class="min-w-0">
                        <strong>{{ t('portal.booking.fromPractice') }}</strong>
                        <p class="break-words whitespace-pre-line">{{ page.client_note }}</p>
                    </div>
                </div>

                <ul class="space-y-1 text-xs text-ink-3">
                    <li>{{ t('portal.publicBooking.requestHint', { practice: practiceName }) }}</li>
                    <li>{{ t('portal.publicBooking.privacy', { practice: practiceName }) }}</li>
                </ul>

                <button
                    type="submit"
                    class="btn btn-primary"
                    :disabled="busy || !form.first_name.trim() || !form.email.trim()"
                    v-tip="t('tips.portal.publicBooking.send')"
                >
                    <AppIcon name="mail" />
                    {{ t('portal.publicBooking.send') }}
                </button>
            </form>

            <!-- Step 4: the email went; the code may be typed here. -->
            <template v-else-if="step === 'sent'">
                <h1>{{ t('portal.publicBooking.checkTitle') }}</h1>
                <p class="sub">
                    {{ t('portal.publicBooking.checkSub', { email: sentTo, minutes: page.confirm_minutes }) }}
                </p>
                <form novalidate @submit.prevent="verify()">
                    <FormField v-slot="{ id, aria }" :label="t('portal.fields.code')" :error="errors.code">
                        <input
                            :id="id"
                            :value="code"
                            v-bind="aria"
                            class="input code-input"
                            autocomplete="one-time-code"
                            inputmode="numeric"
                            maxlength="7"
                            @input="code = normaliseCode($event.target.value)"
                        />
                    </FormField>
                    <button
                        class="btn btn-primary w-full justify-center"
                        type="submit"
                        :disabled="busy || code.length !== 6"
                        v-tip="t('tips.portal.publicBooking.confirm')"
                    >
                        <AppIcon name="send" />
                        {{ t('portal.publicBooking.confirm') }}
                    </button>
                </form>
                <div class="mt-5 text-sm">
                    <button type="button" class="link" @click="goTo('details')">
                        {{ t('portal.publicBooking.otherAddress') }}
                    </button>
                </div>
            </template>
        </template>
    </template>
</template>
