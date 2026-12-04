<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import PracticeMark from '@/portal/components/PracticeMark.vue';
import SlotPicker from '@/portal/components/SlotPicker.vue';
import http from '@/portal/http';
import { bookingProblem, dayLabel, dayOf, findSlot, slotRange } from '@/portal/lib/booking';
import { readToken, zoneLabel } from '@/portal/lib/portal';
import { useSessionStore } from '@/portal/stores/session';
import { useToastStore } from '@/stores/toast';

/**
 * The page the email from the public booking page opens (docs/spec/12, "Javna stranica
 * za zakazivanje"): what was asked for — the practice, the service, the time — and
 * "Confirm my request". Looking uses nothing up (mail scanners open links on their own);
 * the button does: the person becomes the practice's client, is signed in to the portal,
 * and the time goes to the practice as a request. A time taken meanwhile offers the
 * fresh free times, and the same link confirms another one.
 */
const { t, locale } = useI18n();
const router = useRouter();
const session = useSessionStore();
const toast = useToastStore();

const deviceZone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
const token = ref(null);
const request = ref(null);
const state = ref('loading');
const busy = ref(false);
const slots = ref(null);
const selected = ref(null);
const notice = ref(null);

const zone = computed(() => deviceZone || request.value?.timezone || 'UTC');
const asked = computed(() => (request.value ? when(request.value) : null));
const chosen = computed(() => (slots.value ? findSlot(slots.value, selected.value) : null));

onMounted(async () => {
    token.value = readToken(window.location.hash);
    history.replaceState(history.state, '', window.location.pathname);

    if (!token.value) {
        state.value = 'invalid';

        return;
    }

    try {
        const response = await http.post(
            '/booking-requests/preview',
            { token: token.value },
            { skipAuthRedirect: true },
        );
        request.value = response.data.data;
        session.shownPractice = request.value.practice;
        state.value = 'valid';
    } catch {
        state.value = 'invalid';
    }
});

onBeforeUnmount(() => {
    session.shownPractice = null;
});

async function confirm() {
    busy.value = true;
    notice.value = null;

    try {
        const response = await http.post(
            '/booking-requests/confirm',
            { token: token.value, ...(chosen.value ? { starts_at: chosen.value.starts_at } : {}) },
            { skipAuthRedirect: true },
        );
        const practice = request.value.practice.name;
        session.shownPractice = null;
        session.apply(response.data.data);
        toast.success(t('portal.publicBooking.confirmed', { practice }));
        router.replace({ name: 'appointments' });
    } catch (error) {
        const problem = bookingProblem(error);

        if (problem.code === 'slot_taken') {
            notice.value = t('portal.booking.slotTaken');
            slots.value = problem.slots ?? [];
            selected.value = null;
            state.value = 'repick';
        } else if (problem.code === 'invalid') {
            state.value = 'invalid';
        } else if (problem.code === 'booking_disabled' || problem.code === 'not_found') {
            state.value = 'closed';
        } else if (problem.code === 'too_many') {
            notice.value = t('portal.publicBooking.tooMany');
        } else {
            toast.error(t('portal.errors.generic'));
        }
    } finally {
        busy.value = false;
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

    <template v-else-if="request?.practice && state !== 'invalid'">
        <div class="mb-5 flex items-center gap-3">
            <PracticeMark :practice="request.practice" size="lg" />
            <div class="min-w-0">
                <div class="eyebrow">{{ t('portal.publicBooking.eyebrow') }}</div>
                <div class="font-serif text-xl break-words">{{ request.practice.name }}</div>
            </div>
        </div>

        <template v-if="state === 'closed'">
            <h1>{{ t('portal.publicBooking.closed.title') }}</h1>
            <p class="sub">{{ t('portal.publicBooking.closed.body') }}</p>
        </template>

        <template v-else>
            <h1>{{ t('portal.publicBooking.landing.title') }}</h1>
            <p class="sub">{{ t('portal.publicBooking.landing.sub', { practice: request.practice.name }) }}</p>
            <div v-if="notice" class="notice n-warn mb-4" role="alert">{{ notice }}</div>

            <dl v-if="state === 'valid'" class="book-summary mb-4">
                <dt>{{ t('portal.booking.summary.service') }}</dt>
                <dd>{{ request.service }}</dd>
                <dt>{{ t('portal.booking.summary.day') }}</dt>
                <dd>{{ asked.day }}</dd>
                <dt>{{ t('portal.booking.summary.time') }}</dt>
                <dd>
                    {{ asked.time }} <span class="text-xs text-ink-3">· {{ asked.zone }}</span>
                </dd>
            </dl>

            <div v-else class="mb-4">
                <SlotPicker v-model="selected" :slots="slots" :time-zone="zone" :days="request.max_days_ahead" />
            </div>

            <button
                type="button"
                class="btn btn-primary w-full justify-center"
                :disabled="busy || (state === 'repick' && !chosen)"
                @click="confirm"
                v-tip="t('tips.portal.publicBooking.confirm')"
            >
                <AppIcon name="send" />
                {{ t('portal.publicBooking.confirm') }}
            </button>
            <p class="mt-4 text-xs text-ink-3">
                {{ t('portal.publicBooking.landing.hint', { practice: request.practice.name }) }}
            </p>
        </template>
    </template>

    <template v-else>
        <h1>{{ t('portal.publicBooking.invalid.title') }}</h1>
        <p class="sub">{{ t('portal.publicBooking.invalid.body') }}</p>
        <RouterLink
            v-if="request?.practice?.slug"
            :to="{ name: 'public-book', params: { slug: request.practice.slug } }"
            class="btn w-full justify-center"
            v-tip="t('tips.portal.publicBooking.again')"
            ><AppIcon name="calendar" />{{ t('portal.publicBooking.again') }}</RouterLink
        >
    </template>
</template>
