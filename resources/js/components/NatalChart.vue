<script setup>
import { computed, onMounted, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import AppAccordion from '@/components/AppAccordion.vue';
import AppIcon from '@/components/AppIcon.vue';
import AspectsTable from '@/components/AspectsTable.vue';
import ChartPdfButton from '@/components/ChartPdfButton.vue';
import ChartWheel from '@/components/ChartWheel.vue';
import ChartZoomDialog from '@/components/ChartZoomDialog.vue';
import HouseCuspsTable from '@/components/HouseCuspsTable.vue';
import PositionsTable from '@/components/PositionsTable.vue';
import WheelBusy from '@/components/WheelBusy.vue';
import { useLabels } from '@/composables/useLabels';
import { ASPECT_ORDER } from '@/lib/chart';
import { formatCoordinate, formatRelative } from '@/lib/format';
import { splitLongitude } from '@/lib/zodiac';
import { useReferenceStore } from '@/stores/reference';

/**
 * A full natal chart (docs/spec/11): the wheel, positions with houses, house
 * cusps and aspects, with the notices an astrologer needs to read it right —
 * unknown, approximate or rectified time, a house system that could not be
 * drawn at the birth latitude, Whole Sign's first house. Every chart says
 * what produced it (docs/spec/02).
 *
 * `compact` stacks everything in one column (the consultation sidebar, the appointment detail).
 * With `sticky` too (the consultation), the wheel stays in view while its tables scroll under it
 * (`.wheel-wrap.is-stuck`): the wrappers around it take no box (`contents`), so it sticks within
 * the whole chart, tables included, not just its own card. Not in the appointment detail beside
 * the calendar: stuck there, the user found it unusable.
 * With `selectable`, the house system can be changed; the parent loads the
 * chart in the chosen system. With `pdf` (the chart's PDF endpoint) the card
 * offers the chart as a PDF, in the system shown.
 * With `split` (the client profile), from 1024px the wheel is a column of its own that stays in
 * view while the other column scrolls: the page's `lead` slot (its birth data), the notices and
 * the tables, so pointing at a row lights the wheel beside it. The wheel is sized to the window
 * height there, and what produced the chart moves under the tables.
 * Every wheel has an "enlarge" button in its corner: the same wheel, as large as the window
 * allows, in ChartZoomDialog, with the positions, cusps and aspects one under the other beside it.
 */
const props = defineProps({
    chart: { type: Object, required: true },
    name: { type: String, default: '' },
    compact: { type: Boolean, default: false },
    sticky: { type: Boolean, default: false },
    selectable: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    pdf: { type: String, default: '' },
    split: { type: Boolean, default: false },
});

const emit = defineEmits(['house-system']);

const stuck = computed(() => props.compact && props.sticky);

const zoom = ref(null);

const { t, locale } = useI18n();
const labels = useLabels();
const reference = useReferenceStore();
const id = useId();

onMounted(() => {
    if (props.selectable) reference.load();
});

const houses = computed(() => props.chart.houses);
const pdfParams = computed(() => (houses.value ? { house_system: houses.value.requested_system } : {}));

// The point shown on the wheel, from the wheel or from a row of the positions table.
const pointed = ref(null);

// The system just picked stays in the select while its chart is loading.
const picked = ref(null);
const requestedSystem = computed(() => picked.value ?? houses.value?.requested_system ?? props.chart.house_system);

watch(
    () => props.busy,
    (busy) => {
        if (!busy) picked.value = null;
    },
);

function pickHouseSystem(value) {
    picked.value = value;
    emit('house-system', value);
}

const zodiac = computed(() =>
    props.chart.zodiac_mode === 'sidereal'
        ? t('chart.sidereal', { ayanamsa: labels.ayanamsa(props.chart.ayanamsa) })
        : t('chart.tropical'),
);

const ephemerisFiles = computed(() =>
    (props.chart.engine.ephemeris ?? '')
        .split(',')
        .map((file) => file.split(':')[0].replace('.se1', ''))
        .filter(Boolean)
        .join(', '),
);

const notices = computed(() => {
    const list = [];
    const chart = props.chart;

    if (chart.version < 2) list.push(['n-neutral', t('chart.oldSnapshot')]);
    if (chart.time_accuracy === 'unknown') list.push(['n-info', t('chart.noonNote')]);
    if (chart.time_accuracy === 'approximate') list.push(['n-warn', t('chart.approximateNote')]);
    if (chart.time_accuracy === 'rectified') list.push(['n-info', t('chart.rectifiedNote')]);

    if (houses.value && houses.value.system !== houses.value.requested_system) {
        list.push([
            'n-warn',
            t('chart.fallback', {
                requested: labels.houseSystem(houses.value.requested_system),
                used: labels.houseSystem(houses.value.system),
                latitude: formatCoordinate(chart.location?.latitude, 'lat'),
            }),
        ]);
    }

    if (houses.value?.system === 'whole_sign' && chart.angles) {
        list.push([
            'n-neutral',
            t('chart.wholeSignNote', { sign: t(`signs.${splitLongitude(chart.angles.asc).sign.key}`) }),
        ]);
    }

    return list;
});

const legend = computed(() => {
    const present = new Set((props.chart.aspects ?? []).map((aspect) => aspect.type));

    return ASPECT_ORDER.filter((type) => present.has(type));
});

const aspectCount = computed(() => props.chart.aspects?.length ?? 0);

// What produced the chart (docs/spec/02), under the wheel or, split, under the tables.
const engineNote = computed(() => {
    const chart = props.chart;
    const engine = t('chart.engine', { engine: chart.engine.name, version: chart.engine.version });

    return [
        zodiac.value,
        houses.value ? labels.houseSystem(houses.value.system) : null,
        ephemerisFiles.value ? `${engine} (${ephemerisFiles.value})` : engine,
        t('chart.tzdata', { version: chart.engine.tzdata }),
        t('chart.julianDay', { value: chart.julian_day_ut.toFixed(5) }),
        t('chart.calculated', { when: formatRelative(chart.calculated_at, locale.value) }),
    ].filter(Boolean);
});
</script>

<template>
    <div :class="split ? 'grid grid-cols-1 items-start gap-4 lg:grid-cols-2' : 'space-y-4'">
        <div v-if="split" class="space-y-4 lg:col-start-2 lg:row-start-1">
            <slot name="lead" />
            <div v-for="([tone, text], i) in notices" :key="i" class="notice" :class="tone" role="note">
                {{ text }}
            </div>
        </div>
        <template v-else>
            <div v-for="([tone, text], i) in notices" :key="i" class="notice" :class="tone" role="note">
                {{ text }}
            </div>
        </template>

        <!-- Wheel -->
        <section :class="stuck ? 'contents' : { card: !compact, 'chart-side': split }">
            <div v-if="!compact" class="card-head flex-wrap gap-y-2">
                <h2>{{ t('chart.title') }}</h2>
                <span class="right flex flex-wrap items-center gap-2">
                    <template v-if="selectable && chart.angles">
                        <label :for="`${id}-hs`" class="text-xs text-ink-3">{{ t('chart.houseSystem') }}</label>
                        <select
                            :id="`${id}-hs`"
                            class="input h-8! w-auto! py-0! text-xs!"
                            :value="requestedSystem"
                            :disabled="busy"
                            @change="pickHouseSystem($event.target.value)"
                        >
                            <option
                                v-for="value in reference.data?.house_systems ?? [requestedSystem]"
                                :key="value"
                                :value="value"
                            >
                                {{ labels.houseSystem(value) }}
                            </option>
                        </select>
                    </template>
                    <span v-else-if="houses" class="font-mono text-xs text-ink-3">{{
                        labels.houseSystem(houses.system)
                    }}</span>
                    <ChartPdfButton v-if="pdf" :endpoint="pdf" :params="pdfParams" kind="natal" :disabled="busy" />
                </span>
            </div>

            <div :class="stuck ? 'contents' : { 'card-body': !compact }">
                <div class="wheel-wrap" :class="{ 'is-busy': busy, 'is-stuck': stuck, 'is-side': split }">
                    <ChartWheel
                        :chart="chart"
                        :name="name"
                        :compact="compact"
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
                    <WheelBusy :busy="busy" :label="t('chart.switching')" />
                </div>

                <div
                    v-if="legend.length"
                    class="legend mt-4"
                    :class="{ 'justify-center': !compact }"
                    :aria-label="t('chart.aspects.legend')"
                    role="group"
                >
                    <span v-for="type in legend" :key="type" :class="`asp-${type}`">
                        <svg viewBox="0 0 20 4" aria-hidden="true"><line x1="0" y1="2" x2="20" y2="2" /></svg>
                        {{ t(`aspectTypes.${type}`) }}
                    </span>
                </div>
            </div>

            <div v-if="!split" class="engine-note" :class="{ 'border-t-0! px-0!': compact, 'mb-4': stuck }">
                <span v-for="part in engineNote" :key="part">{{ part }}</span>
            </div>
        </section>

        <!-- Consultation sidebar: one column, details folded away -->
        <template v-if="compact">
            <div class="overflow-x-auto">
                <PositionsTable
                    :chart="chart"
                    compact
                    ring="inner"
                    wheel-houses
                    :pointed="pointed"
                    @point="pointed = $event"
                />
            </div>
            <AppAccordion v-if="chart.aspects">
                <template #title>{{ t('chart.aspects.show', { count: aspectCount }) }}</template>
                <AspectsTable :aspects="chart.aspects" compact :pointed="pointed" @point="pointed = $event" />
            </AppAccordion>
            <AppAccordion v-if="houses">
                <template #title>{{ t('chart.cusps.title') }} · {{ labels.houseSystem(houses.system) }}</template>
                <HouseCuspsTable :cusps="houses.cusps" compact :pointed="pointed" @point="pointed = $event" />
            </AppAccordion>
        </template>

        <!-- Client profile: positions and cusps beside the aspects -->
        <div
            v-else
            :class="
                split ? 'space-y-4 lg:col-start-2 lg:row-start-2' : 'grid grid-cols-1 items-start gap-4 lg:grid-cols-2'
            "
        >
            <div class="space-y-4">
                <section class="card">
                    <div class="card-head">
                        <h2>{{ t('chart.positionsTitle') }}</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <PositionsTable
                            :chart="chart"
                            ring="inner"
                            wheel-houses
                            :pointed="pointed"
                            @point="pointed = $event"
                        />
                    </div>
                </section>

                <section v-if="houses" class="card">
                    <div class="card-head">
                        <h2>{{ t('chart.cusps.title') }}</h2>
                        <span class="right font-mono text-xs text-ink-3">{{ labels.houseSystem(houses.system) }}</span>
                    </div>
                    <div class="overflow-x-auto">
                        <HouseCuspsTable :cusps="houses.cusps" :pointed="pointed" @point="pointed = $event" />
                    </div>
                </section>
            </div>

            <section v-if="chart.aspects" class="card">
                <div class="card-head">
                    <h2>{{ t('chart.aspects.title') }}</h2>
                    <span class="right text-xs text-ink-3">{{
                        t('chart.aspects.count', { count: aspectCount }, aspectCount)
                    }}</span>
                </div>
                <div class="overflow-x-auto">
                    <AspectsTable :aspects="chart.aspects" :pointed="pointed" @point="pointed = $event" />
                </div>
                <p class="engine-note font-sans!">{{ t('chart.aspects.orbsHint') }}</p>
            </section>

            <div v-if="split" class="engine-note border-t-0! px-0!">
                <span v-for="part in engineNote" :key="part">{{ part }}</span>
            </div>
        </div>

        <ChartZoomDialog ref="zoom" :title="name ? t('chart.zoom.title', { name }) : t('chart.title')">
            <ChartWheel :chart="chart" :name="name" :focus="pointed" @point="pointed = $event" />
            <template v-if="legend.length" #legend>
                <div class="legend" :aria-label="t('chart.aspects.legend')" role="group">
                    <span v-for="type in legend" :key="type" :class="`asp-${type}`">
                        <svg viewBox="0 0 20 4" aria-hidden="true"><line x1="0" y1="2" x2="20" y2="2" /></svg>
                        {{ t(`aspectTypes.${type}`) }}
                    </span>
                </div>
            </template>
            <template #side>
                <section>
                    <h3>{{ t('chart.positionsTitle') }}</h3>
                    <PositionsTable
                        :chart="chart"
                        ring="inner"
                        wheel-houses
                        :pointed="pointed"
                        @point="pointed = $event"
                    />
                </section>
                <section v-if="houses">
                    <h3>
                        {{ t('chart.cusps.title') }}
                        <span class="font-mono text-xs font-normal text-ink-3">{{
                            labels.houseSystem(houses.system)
                        }}</span>
                    </h3>
                    <HouseCuspsTable :cusps="houses.cusps" :pointed="pointed" @point="pointed = $event" />
                </section>
                <section v-if="chart.aspects">
                    <h3>
                        {{ t('chart.aspects.title') }}
                        <span class="text-xs font-normal text-ink-3">{{
                            t('chart.aspects.count', { count: aspectCount }, aspectCount)
                        }}</span>
                    </h3>
                    <AspectsTable :aspects="chart.aspects" :pointed="pointed" @point="pointed = $event" />
                </section>
            </template>
        </ChartZoomDialog>
    </div>
</template>
