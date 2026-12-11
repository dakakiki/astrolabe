<script setup>
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import ChartPdfButton from '@/components/ChartPdfButton.vue';
import ChartWheel from '@/components/ChartWheel.vue';
import ChartZoomDialog from '@/components/ChartZoomDialog.vue';
import PositionsTable from '@/components/PositionsTable.vue';
import TransitContactsTable from '@/components/TransitContactsTable.vue';
import { useLabels } from '@/composables/useLabels';
import { ASPECT_ORDER } from '@/lib/chart';
import { formatDateTime } from '@/lib/datetime';
import http from '@/lib/http';
import { contactLines, momentInput, transitQuery } from '@/lib/transits';
import { useAuthStore } from '@/stores/auth';

/**
 * Transits to a natal chart (docs/spec/11, Phase 7a): the planets at a chosen
 * moment on an outer ring around the natal wheel, the contacts they make to
 * natal points within the transit orbs — with the dates the slow ones are
 * exact — and where each planet falls in the natal houses. Calculated on the
 * server for every request, never stored.
 *
 * The moment is wall-clock time on the viewer's own clock ("" = now). The
 * parent keeps it (in the URL), so a link can open transits for a date. The
 * PDF is drawn for the moment shown, also when that was "now".
 *
 * `split` (the client profile): from 1024px the wheel card is the left column and the contacts,
 * the planets and what produced them stand on the right; once the card's head has scrolled away
 * the wheel and its legend stay under the top bar, sized to the window height, so the line of
 * the contact pointed at is always in view. The "enlarge" button in the wheel's corner shows it
 * as large as the window allows, with the contacts and the planets beside it (ChartZoomDialog).
 */
const props = defineProps({
    /** The transits endpoint: /clients/{id}/transits or /related-people/{id}/transits. */
    endpoint: { type: String, required: true },
    name: { type: String, default: '' },
    /** Local wall-clock time ("2026-10-05T15:00"); empty for now. */
    at: { type: String, default: '' },
    /** Where the birth data is completed when a chart cannot be drawn. */
    editTo: { type: [Object, String], required: true },
    /** The wheel beside the tables on a laptop (the client profile). */
    split: { type: Boolean, default: false },
});

const emit = defineEmits(['update:at']);

const { t, locale } = useI18n();
const labels = useLabels();
const auth = useAuthStore();
const id = useId();

const zone = computed(() => auth.user?.timezone ?? 'UTC');

const report = ref(null);
const state = ref('loading');
const missing = ref([]);
const momentError = ref(null);
const busy = ref(false);

// What the wheel shows: a point from the wheel or the positions table, or a contact's line from
// the contacts table (transit on the outer ring, natal point inside). Mouse only, as everywhere.
const pointed = ref(null);

const zoom = ref(null);

// A later request wins: a slow answer for an earlier moment must not replace it.
let latest = 0;

async function load() {
    const request = ++latest;
    busy.value = true;
    momentError.value = null;

    try {
        const { data } = await http.get(props.endpoint, { params: transitQuery(props.at, zone.value) });
        if (request !== latest) return;

        if (data.data.status === 'ready') {
            report.value = data.data;
            state.value = 'ready';
        } else {
            report.value = null;
            missing.value = data.data.missing ?? [];
            state.value = 'incomplete';
        }
    } catch (error) {
        if (request !== latest) return;

        if (error.response?.status === 422) {
            momentError.value = error.response.data.errors?.at?.[0] ?? error.response.data.message;
            if (!report.value) state.value = 'invalid';
        } else {
            report.value = null;
            state.value = 'failed';
        }
    } finally {
        if (request === latest) busy.value = false;
    }
}

watch(() => [props.endpoint, props.at], load, { immediate: true });

const shownMoment = computed(() => momentInput(props.at, report.value?.moment, zone.value));
const pdfParams = computed(() => ({ at: shownMoment.value, timezone: zone.value }));

function pick(value) {
    emit('update:at', value);
}

// Already on "now": calculate it again, the sky has moved on.
function now() {
    if (props.at) emit('update:at', '');
    else load();
}

const natal = computed(() => report.value?.natal ?? null);
const lines = computed(() =>
    report.value ? contactLines(report.value.contacts, report.value.positions, report.value.natal) : [],
);
const retrograde = computed(() =>
    Object.fromEntries((report.value?.positions ?? []).map((position) => [position.body, position.retrograde])),
);
const positionsChart = computed(() => ({
    positions: report.value.positions,
    houses: natal.value.houses ?? null,
    angles: null,
    moon_range: null,
}));

const legend = computed(() => {
    const present = new Set((report.value?.contacts ?? []).map((contact) => contact.type));

    return ASPECT_ORDER.filter((type) => present.has(type));
});

const notices = computed(() => {
    const accuracy = natal.value?.time_accuracy;
    if (accuracy === 'unknown') return [['n-info', t('transits.noTimeNote')]];
    if (accuracy === 'approximate') return [['n-warn', t('transits.approximateNote')]];

    return [];
});

const zodiac = computed(() =>
    report.value?.zodiac_mode === 'sidereal'
        ? t('chart.sidereal', { ayanamsa: labels.ayanamsa(report.value.ayanamsa) })
        : t('chart.tropical'),
);

const momentShown = computed(() =>
    report.value ? formatDateTime(report.value.moment, locale.value, report.value.timezone) : '',
);
const zoomTitle = computed(() => (props.name ? t('transits.zoomTitle', { name: props.name }) : t('transits.title')));
const sideBySide = computed(() => props.split && report.value !== null);
</script>

<template>
    <div
        class="@container"
        :class="sideBySide ? 'grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,36rem)]' : 'space-y-4'"
    >
        <section class="card" :class="{ 'transits-side': sideBySide }">
            <div class="card-head flex-wrap gap-y-2">
                <h2>{{ t('transits.title') }}</h2>
                <span class="right flex flex-wrap items-center gap-2">
                    <span v-if="busy && report" class="text-xs text-ink-3" role="status">{{
                        t('transits.loading')
                    }}</span>
                    <label :for="`${id}-at`" class="text-xs text-ink-3">{{ t('transits.at') }}</label>
                    <input
                        :id="`${id}-at`"
                        type="datetime-local"
                        class="input h-8! w-auto! py-0! text-xs!"
                        :value="shownMoment"
                        min="1801-01-01T00:00"
                        max="2398-12-31T23:59"
                        :aria-invalid="momentError ? 'true' : undefined"
                        :aria-describedby="`${id}-zone`"
                        @change="pick($event.target.value)"
                    />
                    <button
                        type="button"
                        class="btn btn-sm"
                        :disabled="busy"
                        @click="now"
                        v-tip="t('tips.transits.now')"
                    >
                        <AppIcon name="now" />
                        {{ t('transits.now') }}
                    </button>
                    <ChartPdfButton
                        v-if="report"
                        :endpoint="`${endpoint}/pdf`"
                        :params="pdfParams"
                        kind="transits"
                        :disabled="busy"
                    />
                </span>
            </div>

            <div class="card-body space-y-4">
                <p :id="`${id}-zone`" class="text-right text-xs text-ink-3">
                    <span v-if="momentError" class="error mr-2">{{ momentError }}</span>
                    {{ t('transits.inZone', { zone }) }}
                </p>

                <p v-if="state === 'loading'" class="text-ink-3" role="status">{{ t('transits.loading') }}</p>

                <div v-else-if="state === 'failed'" class="notice n-warn" role="alert">
                    {{ t('chart.unavailable') }}
                </div>

                <div v-else-if="state === 'incomplete'" class="notice n-warn" role="status">
                    <div>
                        <strong class="block">{{ t('transits.incomplete') }}</strong>
                        {{ t('clients.missing.title') }}
                        {{ missing.map((key) => t(`clients.missing.${key}`)).join(', ') }}
                        <div class="mt-1.5">
                            <RouterLink :to="editTo" class="btn btn-sm" v-tip="t('tips.transits.complete')"
                                ><AppIcon name="addBirthData" />{{ t('transits.complete') }}</RouterLink
                            >
                        </div>
                    </div>
                </div>

                <template v-else-if="report">
                    <div v-for="([tone, text], i) in notices" :key="i" class="notice" :class="tone" role="note">
                        {{ text }}
                    </div>

                    <p v-if="split" class="text-xs text-ink-3">{{ t('transits.wheelNote') }}</p>

                    <div class="space-y-4" :class="{ 'transits-stick': split }">
                        <div class="wheel-wrap" :class="{ 'opacity-60': busy }">
                            <ChartWheel
                                :chart="natal"
                                :name="name"
                                :outer="report.positions"
                                :outer-label="t('transits.title')"
                                :contacts="lines"
                                :focus="pointed"
                                @point="pointed = $event"
                            />
                            <button
                                type="button"
                                class="icon-btn wheel-enlarge"
                                :aria-label="t('chart.zoom.open')"
                                v-tip="t('tips.chartZoom.open')"
                                @click="zoom.open()"
                            >
                                <AppIcon name="enlarge" />
                            </button>
                        </div>

                        <div
                            v-if="legend.length"
                            class="legend justify-center"
                            :aria-label="t('chart.aspects.legend')"
                            role="group"
                        >
                            <span v-for="type in legend" :key="type" :class="`asp-${type}`">
                                <svg viewBox="0 0 20 4" aria-hidden="true">
                                    <line x1="0" y1="2" x2="20" y2="2" />
                                </svg>
                                {{ t(`aspectTypes.${type}`) }}
                            </span>
                        </div>
                    </div>
                    <p v-if="!split" class="text-center text-xs text-ink-3">{{ t('transits.wheelNote') }}</p>
                </template>
            </div>

            <div v-if="report && !sideBySide" class="engine-note">
                <span>{{ zodiac }}</span>
                <span v-if="natal.houses">{{ labels.houseSystem(natal.houses.system) }}</span>
                <span>{{ t('chart.engine', { engine: report.engine.name, version: report.engine.version }) }}</span>
                <span>{{ t('chart.julianDay', { value: report.julian_day_ut.toFixed(5) }) }}</span>
                <span>{{ t('transits.engineNote') }}</span>
            </div>
        </section>

        <div
            v-if="report"
            :class="
                sideBySide
                    ? 'space-y-4'
                    : 'grid grid-cols-1 items-start gap-4 @4xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]'
            "
        >
            <!-- Contacts to the natal chart -->
            <section class="card" :class="{ 'opacity-60': busy }">
                <div class="card-head">
                    <h2>{{ t('transits.contacts.title') }}</h2>
                    <span class="right text-xs text-ink-3">{{
                        t('transits.contacts.count', { count: report.contacts.length }, report.contacts.length)
                    }}</span>
                </div>

                <p v-if="!report.contacts.length" class="px-4 py-3 text-ink-3">{{ t('transits.contacts.none') }}</p>

                <div v-else class="overflow-x-auto">
                    <TransitContactsTable
                        :contacts="report.contacts"
                        :retrograde="retrograde"
                        :moment="report.moment"
                        :timezone="report.timezone"
                        :dense="split"
                        :pointed="pointed"
                        @point="pointed = $event"
                    />
                </div>
                <p class="engine-note font-sans!">
                    {{ t('transits.contacts.exactHint') }} {{ t('transits.orbsHint') }}
                </p>
            </section>

            <!-- The planets at this moment, in the natal houses -->
            <section class="card" :class="{ 'opacity-60': busy }">
                <div class="card-head">
                    <h2>{{ t('transits.positions.title') }}</h2>
                    <span class="right font-mono text-xs text-ink-3">{{
                        formatDateTime(report.moment, locale, report.timezone)
                    }}</span>
                </div>
                <div class="overflow-x-auto">
                    <PositionsTable
                        :chart="positionsChart"
                        :caption="t('transits.positions.title')"
                        :house-title="t('transits.positions.house')"
                        ring="outer"
                        wheel-houses
                        :pointed="pointed"
                        @point="pointed = $event"
                    />
                </div>
            </section>

            <div v-if="sideBySide" class="engine-note border-t-0! px-0!">
                <span>{{ zodiac }}</span>
                <span v-if="natal.houses">{{ labels.houseSystem(natal.houses.system) }}</span>
                <span>{{ t('chart.engine', { engine: report.engine.name, version: report.engine.version }) }}</span>
                <span>{{ t('chart.julianDay', { value: report.julian_day_ut.toFixed(5) }) }}</span>
                <span>{{ t('transits.engineNote') }}</span>
            </div>
        </div>

        <ChartZoomDialog v-if="report" ref="zoom" :title="zoomTitle" :subtitle="momentShown">
            <ChartWheel
                :chart="natal"
                :name="name"
                :outer="report.positions"
                :outer-label="t('transits.title')"
                :contacts="lines"
                :focus="pointed"
                @point="pointed = $event"
            />
            <template v-if="legend.length" #legend>
                <div class="legend" :aria-label="t('chart.aspects.legend')" role="group">
                    <span v-for="type in legend" :key="type" :class="`asp-${type}`">
                        <svg viewBox="0 0 20 4" aria-hidden="true"><line x1="0" y1="2" x2="20" y2="2" /></svg>
                        {{ t(`aspectTypes.${type}`) }}
                    </span>
                </div>
            </template>
            <template #side>
                <section v-if="report.contacts.length">
                    <h3>
                        {{ t('transits.contacts.title') }}
                        <span class="text-xs font-normal text-ink-3">{{
                            t('transits.contacts.count', { count: report.contacts.length }, report.contacts.length)
                        }}</span>
                    </h3>
                    <TransitContactsTable
                        :contacts="report.contacts"
                        :retrograde="retrograde"
                        :moment="report.moment"
                        :timezone="report.timezone"
                        dense
                        :pointed="pointed"
                        @point="pointed = $event"
                    />
                </section>
                <section>
                    <h3>{{ t('transits.positions.title') }}</h3>
                    <PositionsTable
                        :chart="positionsChart"
                        :caption="t('transits.positions.title')"
                        :house-title="t('transits.positions.house')"
                        ring="outer"
                        wheel-houses
                        :pointed="pointed"
                        @point="pointed = $event"
                    />
                </section>
            </template>
        </ChartZoomDialog>
    </div>
</template>
