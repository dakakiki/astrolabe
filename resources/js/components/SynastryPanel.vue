<script setup>
import { computed, onMounted, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import ChartPdfButton from '@/components/ChartPdfButton.vue';
import AspectsTable from '@/components/AspectsTable.vue';
import ChartWheel from '@/components/ChartWheel.vue';
import ChartZoomDialog from '@/components/ChartZoomDialog.vue';
import ClientPicker from '@/components/ClientPicker.vue';
import HouseCuspsTable from '@/components/HouseCuspsTable.vue';
import PositionsTable from '@/components/PositionsTable.vue';
import SynastryContactsTable from '@/components/SynastryContactsTable.vue';
import WheelBusy from '@/components/WheelBusy.vue';
import { useLabels } from '@/composables/useLabels';
import { ASPECT_ORDER } from '@/lib/chart';
import http from '@/lib/http';
import {
    comparisonOptions,
    outerPoints,
    overlayChart,
    parseWith,
    personalContacts,
    synastryLines,
    synastryQuery,
    withValue,
} from '@/lib/synastry';

/**
 * Synastry (docs/spec/11, Phase 7e): another person's natal chart laid over
 * the client's — a related person or another client — with the contacts
 * between the two, where each falls in the other's houses, and the composite
 * chart of the pair. Compared on the server from the two cached natal charts
 * on every request, never stored.
 *
 * From 1280px the wheel card is the left column and the tables stand beside it, the wheel and its
 * legend staying in sight while they scroll. The wheel can be enlarged, with all the open view's
 * tables beside it (ChartZoomDialog).
 *
 * Who is compared and which view is open live in the URL (`?with=person-5`,
 * `&view=composite`); the parent keeps them. Without a choice the first
 * linked person with a chart is compared.
 */
const props = defineProps({
    client: { type: Object, required: true },
    /** "person-5" or "client-7"; empty for the first linked person with a chart. */
    other: { type: String, default: '' },
    /** "synastry" or "composite". */
    view: { type: String, default: 'synastry' },
});

const emit = defineEmits(['update:other', 'update:view', 'open-tab']);

const { t } = useI18n();
const labels = useLabels();
const id = useId();

const VIEWS = ['synastry', 'composite'];
const CONTACTS_SHOWN = 20;

// The people linked to this client, as choices.
const options = ref(null);

onMounted(async () => {
    try {
        const { data } = await http.get(`/clients/${props.client.id}/relationships`);
        options.value = comparisonOptions(data.data);
    } catch {
        options.value = [];
    }
});

const chosen = computed(() => {
    const asked = parseWith(props.other);
    if (asked) return asked;

    const first = options.value?.find((option) => option.ready);

    return first ? { kind: first.kind, id: first.id } : null;
});
const chosenValue = computed(() => (chosen.value ? withValue(chosen.value.kind, chosen.value.id) : ''));
const nobody = computed(() => options.value !== null && !chosen.value);

const report = ref(null);
const state = ref('loading');
const busy = ref(false);

// The point shown on the wheel, from the wheel or from a row of a positions table.
const pointed = ref(null);

// A later request wins: a slow answer for an earlier choice must not replace it.
let latest = 0;

async function load() {
    const other = chosen.value;
    if (!other) return;

    const request = ++latest;
    busy.value = true;

    try {
        const { data } = await http.get(`/clients/${props.client.id}/synastry`, { params: synastryQuery(other) });
        if (request !== latest) return;

        report.value = data.data;
        state.value = data.data.status;
    } catch (error) {
        if (request !== latest) return;

        report.value = null;
        state.value = [404, 422].includes(error.response?.status) ? 'invalid' : 'failed';
    } finally {
        if (request === latest) busy.value = false;
    }
}

watch(chosenValue, load, { immediate: true });

// Choosing someone else: a linked person from the list, or any client through the search.
const picking = ref(false);
const pickError = ref(null);

function choose(value) {
    if (value === '__client') {
        picking.value = true;
        return;
    }

    picking.value = false;
    emit('update:other', value);
}

function pickClient(picked) {
    if (picked.id === props.client.id) {
        pickError.value = t('synastry.notSelf');
        return;
    }

    pickError.value = null;
    picking.value = false;
    emit('update:other', withValue('client', picked.id));
}

// A client found through the search is not among the links; the list still shows who is compared.
const extraOption = computed(() => {
    if (!chosen.value || options.value?.some((option) => option.value === chosenValue.value)) return null;

    return { value: chosenValue.value, name: report.value?.other?.full_name ?? '…' };
});

// "Partner", or "Sibling · Client" for a linked client.
const optionNote = (option) =>
    option.kind === 'client'
        ? `${labels.relationship(option.relationship)} · ${t('synastry.kinds.client')}`
        : labels.relationship(option.relationship);

const ready = computed(() => (state.value === 'ready' && report.value ? report.value : null));
// The PDF of the open view, for the person shown (not one still loading).
const pdfParams = computed(() => ({ ...synastryQuery(ready.value.other), view: props.view }));
const clientChart = computed(() => ready.value?.client.chart ?? null);
const otherChart = computed(() => ready.value?.other.chart ?? null);
const composite = computed(() => ready.value?.composite ?? null);
// One array per chart: a new one at every render would tell the wheel its outer ring changed.
const otherPoints = computed(() => (otherChart.value ? outerPoints(otherChart.value) : null));

const clientName = computed(() => props.client.full_name);
const otherName = computed(() => report.value?.other?.full_name ?? '');
const firstName = (name) => name.split(' ')[0];

const lines = computed(() =>
    ready.value ? synastryLines(ready.value.contacts, otherChart.value, clientChart.value) : [],
);
const personal = computed(() => (ready.value ? personalContacts(ready.value.contacts) : []));

const showAll = ref(false);
watch(chosenValue, () => (showAll.value = false));
const shownContacts = computed(() => {
    const contacts = ready.value?.contacts ?? [];

    return showAll.value ? contacts : contacts.slice(0, CONTACTS_SHOWN);
});

// Each person's planets in the other's houses: the other person's first, as on the outer ring.
const overlays = computed(() =>
    ready.value
        ? [
              { title: otherName.value, host: clientName.value, chart: otherInClient.value, ring: 'outer' },
              { title: clientName.value, host: otherName.value, chart: clientInOther.value, ring: 'inner' },
          ]
        : [],
);

const otherInClient = computed(() =>
    ready.value ? overlayChart(otherChart.value, clientChart.value, ready.value.overlays.other_in_client) : null,
);
const clientInOther = computed(() =>
    ready.value ? overlayChart(clientChart.value, otherChart.value, ready.value.overlays.client_in_other) : null,
);

const legend = computed(() => {
    const aspects = props.view === 'composite' ? (composite.value?.aspects ?? []) : (ready.value?.contacts ?? []);
    const present = new Set(aspects.map((aspect) => aspect.type));

    return ASPECT_ORDER.filter((type) => present.has(type));
});

const notices = computed(() => {
    if (!ready.value) return [];

    if (props.view === 'composite') {
        const accuracy = composite.value.time_accuracy;
        if (accuracy === 'unknown') return [['n-info', t('synastry.composite.noTimeNote')]];
        if (accuracy === 'approximate') return [['n-warn', t('synastry.composite.approximateNote')]];

        return [];
    }

    const list = [];
    for (const [name, chart] of [
        [otherName.value, otherChart.value],
        [clientName.value, clientChart.value],
    ]) {
        if (chart.time_accuracy === 'unknown') list.push(['n-info', t('synastry.noTimeNote', { name })]);
        if (chart.time_accuracy === 'approximate') list.push(['n-warn', t('synastry.approximateNote', { name })]);
    }

    return list;
});

const housesNote = computed(() => {
    const houses = composite.value?.houses;
    if (!houses) return null;

    return t(`synastry.composite.houses.${houses.method}`, {
        system: labels.houseSystem(houses.system),
        requested: labels.houseSystem(houses.requested_system),
    });
});

const zodiac = computed(() =>
    ready.value?.zodiac_mode === 'sidereal'
        ? t('chart.sidereal', { ayanamsa: labels.ayanamsa(ready.value.ayanamsa) })
        : t('chart.tropical'),
);

// Where incomplete birth data is completed: the client's form, or the other person's.
const completeTo = computed(() => {
    if (report.value?.side === 'client') return { name: 'clients.edit', params: { id: props.client.id } };

    const other = report.value?.other;
    if (!other) return null;

    return other.kind === 'person'
        ? { name: 'related-people.edit', params: { id: other.id } }
        : { name: 'clients.edit', params: { id: other.id } };
});
const incompleteName = computed(() => (report.value?.side === 'client' ? clientName.value : otherName.value));

// The pair, under the enlarged wheel's title; the wheel's heading; the line on how to read it.
const pair = computed(() => t('synastry.title', { client: clientName.value, other: otherName.value }));
const wheelHeading = computed(() =>
    t(props.view === 'composite' ? 'synastry.composite.wheelTitle' : 'synastry.wheelTitle', {
        client: clientName.value,
        other: otherName.value,
    }),
);
const wheelNote = computed(() =>
    props.view === 'composite'
        ? t('synastry.composite.wheelNote')
        : t('synastry.wheelNote', { other: otherName.value, client: firstName(clientName.value) }),
);
const zoom = ref(null);
</script>

<template>
    <div :class="ready ? 'grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,32rem)]' : 'space-y-4'">
        <!-- Nobody linked with a chart, and nobody chosen -->
        <section v-if="nobody && !picking" class="card">
            <div class="empty">
                <div class="e-glyph" aria-hidden="true">◌</div>
                <h3>{{ t('synastry.nobodyTitle') }}</h3>
                <p class="text-ink-3">{{ t('synastry.nobodyText') }}</p>
                <div class="mt-4 flex flex-wrap justify-center gap-2">
                    <button
                        type="button"
                        class="btn btn-primary"
                        @click="emit('open-tab', 'related')"
                        v-tip="t('tips.synastry.addPerson')"
                    >
                        <AppIcon name="addPerson" />
                        {{ t('synastry.addPerson') }}
                    </button>
                    <button type="button" class="btn" @click="picking = true" v-tip="t('tips.synastry.pickClient')">
                        <AppIcon name="compare" />{{ t('synastry.pickClient') }}
                    </button>
                </div>
            </div>
        </section>

        <section v-else class="card" :class="{ 'wheel-column': ready }">
            <div class="card-head flex-wrap gap-y-2">
                <h2>
                    {{ otherName ? t('synastry.title', { client: clientName, other: otherName }) : t('synastry.tab') }}
                </h2>
                <!-- One row: the choice narrows so that the view switch and PDF always fit beside it -->
                <span class="right flex min-w-0 items-center gap-2">
                    <label :for="`${id}-with`" class="shrink-0 text-xs whitespace-nowrap text-ink-3">{{
                        t('synastry.compareWith')
                    }}</label>
                    <select
                        :id="`${id}-with`"
                        class="input h-8! w-auto! max-w-64 min-w-0 py-0! text-xs!"
                        :value="picking ? '__client' : chosenValue"
                        @change="choose($event.target.value)"
                    >
                        <option v-if="!chosenValue" value="" disabled>{{ t('synastry.choose') }}</option>
                        <option
                            v-for="option in options ?? []"
                            :key="option.value"
                            :value="option.value"
                            :disabled="!option.ready"
                        >
                            {{ option.name }} — {{ optionNote(option)
                            }}<template v-if="!option.ready"> ({{ t('synastry.noChart') }})</template>
                        </option>
                        <option v-if="extraOption" :value="extraOption.value">
                            {{ extraOption.name }} — {{ t('synastry.kinds.client') }}
                        </option>
                        <option value="__client">{{ t('synastry.anotherClient') }}</option>
                    </select>
                    <span class="flex shrink-0 items-center gap-2">
                        <div class="seg" role="group" :aria-label="t('synastry.viewLabel')">
                            <button
                                v-for="option in VIEWS"
                                :key="option"
                                type="button"
                                :aria-pressed="view === option"
                                @click="emit('update:view', option)"
                            >
                                {{ t(`synastry.views.${option}`) }}
                            </button>
                        </div>
                        <ChartPdfButton
                            v-if="ready"
                            :endpoint="`/clients/${client.id}/synastry/pdf`"
                            :params="pdfParams"
                            :kind="view"
                            :disabled="busy"
                        />
                    </span>
                </span>
            </div>

            <div class="card-body space-y-4">
                <div v-if="picking" class="max-w-md space-y-1.5">
                    <label :for="`${id}-client`" class="text-sm font-medium">{{ t('synastry.pickClient') }}</label>
                    <ClientPicker :input-id="`${id}-client`" @select="pickClient" />
                    <p v-if="pickError" class="error">{{ pickError }}</p>
                    <button
                        type="button"
                        class="btn btn-sm btn-ghost"
                        @click="picking = false"
                        v-tip="t('tips.synastry.cancel')"
                    >
                        <AppIcon name="cancel" />
                        {{ t('synastry.cancel') }}
                    </button>
                </div>

                <p v-if="state === 'loading' && !nobody" class="text-ink-3" role="status">
                    {{ t('synastry.loading') }}
                </p>

                <div v-else-if="state === 'failed'" class="notice n-warn" role="alert">
                    {{ t('chart.unavailable') }}
                </div>

                <div v-else-if="state === 'invalid'" class="notice n-warn" role="alert">
                    {{ t('synastry.invalid') }}
                </div>

                <div v-else-if="state === 'incomplete'" class="notice n-warn" role="status">
                    <div>
                        <strong class="block">{{ t('synastry.incomplete', { name: incompleteName }) }}</strong>
                        {{ t('clients.missing.title') }}
                        {{ report.missing.map((key) => t(`clients.missing.${key}`)).join(', ') }}
                        <div v-if="completeTo" class="mt-1.5">
                            <RouterLink :to="completeTo" class="btn btn-sm" v-tip="t('tips.synastry.complete')"
                                ><AppIcon name="addBirthData" />{{ t('synastry.complete') }}</RouterLink
                            >
                        </div>
                    </div>
                </div>

                <template v-else-if="ready">
                    <div v-for="([tone, text], i) in notices" :key="i" class="notice" :class="tone" role="note">
                        {{ text }}
                    </div>

                    <p class="text-xs text-ink-3">{{ wheelNote }}</p>

                    <div class="wheel-stick space-y-4">
                        <div class="wheel-wrap" :class="{ 'is-busy': busy }">
                            <ChartWheel
                                v-if="view === 'composite'"
                                :chart="composite"
                                :heading="wheelHeading"
                                :focus="pointed"
                                @point="pointed = $event"
                            />
                            <ChartWheel
                                v-else
                                :chart="clientChart"
                                :name="clientName"
                                :outer="otherPoints"
                                :outer-label="otherName"
                                :contacts="lines"
                                :heading="wheelHeading"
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
                            <WheelBusy :busy="busy" :label="t('synastry.loading')" />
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
                </template>
            </div>
        </section>

        <!-- Beside the wheel: the open view's tables, then what the charts were calculated with -->
        <div v-if="ready" class="space-y-4">
            <div class="space-y-4" :class="{ 'opacity-60': busy }">
                <!-- Synastry: contacts, and each person in the other's houses -->
                <template v-if="view !== 'composite'">
                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('synastry.personal.title') }}</h2>
                            <span class="right text-xs text-ink-3">{{ personal.length }}</span>
                        </div>
                        <p v-if="!personal.length" class="px-4 py-3 text-ink-3">{{ t('synastry.personal.none') }}</p>
                        <div v-else class="overflow-x-auto">
                            <SynastryContactsTable
                                :contacts="personal"
                                :other-name="firstName(otherName)"
                                :client-name="firstName(clientName)"
                                :caption="t('synastry.personal.title')"
                                :pointed="pointed"
                                @point="pointed = $event"
                            />
                        </div>
                        <p class="engine-note font-sans!">
                            {{
                                t('synastry.personal.hint', {
                                    other: firstName(otherName),
                                    client: firstName(clientName),
                                })
                            }}
                        </p>
                    </section>

                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('synastry.contacts.title') }}</h2>
                            <span class="right text-xs text-ink-3">{{
                                t('synastry.contacts.count', { count: ready.contacts.length }, ready.contacts.length)
                            }}</span>
                        </div>
                        <p v-if="!ready.contacts.length" class="px-4 py-3 text-ink-3">
                            {{ t('synastry.contacts.none') }}
                        </p>
                        <div v-else class="overflow-x-auto">
                            <SynastryContactsTable
                                :contacts="shownContacts"
                                :other-name="firstName(otherName)"
                                :client-name="firstName(clientName)"
                                :caption="t('synastry.contacts.title')"
                                :pointed="pointed"
                                @point="pointed = $event"
                            />
                        </div>
                        <div v-if="ready.contacts.length > CONTACTS_SHOWN" class="px-4 py-2">
                            <button
                                type="button"
                                class="btn btn-sm btn-ghost"
                                @click="showAll = !showAll"
                                v-tip="
                                    showAll
                                        ? t('tips.synastry.contacts.showFewer')
                                        : t('tips.synastry.contacts.showAll', { count: ready.contacts.length })
                                "
                            >
                                <AppIcon :name="showAll ? 'less' : 'more'" />
                                {{
                                    showAll
                                        ? t('synastry.contacts.showFewer')
                                        : t('synastry.contacts.showAll', { count: ready.contacts.length })
                                }}
                            </button>
                        </div>
                        <p class="engine-note font-sans!">{{ t('synastry.contacts.orbsHint') }}</p>
                    </section>

                    <section v-for="overlay in overlays" :key="overlay.ring" class="card">
                        <div class="card-head">
                            <h2>{{ overlay.title }}</h2>
                            <span v-if="overlay.chart.houses" class="right text-xs text-ink-3">{{
                                t('synastry.overlay.inHouses', { name: firstName(overlay.host) })
                            }}</span>
                        </div>
                        <div class="overflow-x-auto">
                            <PositionsTable
                                :chart="overlay.chart"
                                :caption="t('synastry.overlay.caption', { name: overlay.title, host: overlay.host })"
                                :house-title="t('synastry.overlay.houseTitle', { name: overlay.host })"
                                :ring="overlay.ring"
                                :wheel-houses="overlay.ring === 'outer'"
                                :pointed="pointed"
                                @point="pointed = $event"
                            />
                        </div>
                        <p v-if="!overlay.chart.houses" class="engine-note font-sans!">
                            {{ t('synastry.overlay.noHouses', { name: overlay.host }) }}
                        </p>
                    </section>
                </template>

                <!-- Composite: positions, cusps and aspects -->
                <template v-else>
                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('synastry.composite.positions') }}</h2>
                        </div>
                        <div class="overflow-x-auto">
                            <PositionsTable
                                :chart="composite"
                                :caption="t('synastry.composite.positions')"
                                ring="inner"
                                wheel-houses
                                :pointed="pointed"
                                @point="pointed = $event"
                            />
                        </div>
                        <p class="engine-note font-sans!">{{ t('synastry.composite.method') }}</p>
                    </section>

                    <section v-if="composite.houses" class="card">
                        <div class="card-head">
                            <h2>{{ t('chart.cusps.title') }}</h2>
                            <span class="right font-mono text-xs text-ink-3">{{
                                labels.houseSystem(composite.houses.system)
                            }}</span>
                        </div>
                        <div class="overflow-x-auto">
                            <HouseCuspsTable
                                :cusps="composite.houses.cusps"
                                :pointed="pointed"
                                @point="pointed = $event"
                            />
                        </div>
                        <p class="engine-note font-sans!">{{ housesNote }}</p>
                    </section>

                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('synastry.composite.aspects') }}</h2>
                            <span class="right text-xs text-ink-3">{{
                                t('chart.aspects.count', { count: composite.aspects.length }, composite.aspects.length)
                            }}</span>
                        </div>
                        <div class="overflow-x-auto">
                            <AspectsTable :aspects="composite.aspects" :pointed="pointed" @point="pointed = $event" />
                        </div>
                        <p class="engine-note font-sans!">{{ t('synastry.contacts.orbsHint') }}</p>
                    </section>
                </template>
            </div>

            <div class="engine-note border-t-0! px-0!">
                <span>{{ zodiac }}</span>
                <span v-if="clientChart.houses">{{ labels.houseSystem(clientChart.houses.system) }}</span>
                <span>{{
                    t('chart.engine', { engine: clientChart.engine.name, version: clientChart.engine.version })
                }}</span>
                <span>{{ t('synastry.engineNote') }}</span>
            </div>
        </div>

        <!-- The wheel enlarged, with every table of the open view beside it -->
        <ChartZoomDialog v-if="ready" ref="zoom" :title="t(`synastry.views.${view}`)" :subtitle="pair">
            <ChartWheel
                v-if="view === 'composite'"
                :chart="composite"
                :heading="wheelHeading"
                :focus="pointed"
                @point="pointed = $event"
            />
            <ChartWheel
                v-else
                :chart="clientChart"
                :name="clientName"
                :outer="otherPoints"
                :outer-label="otherName"
                :contacts="lines"
                :heading="wheelHeading"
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
                <template v-if="view !== 'composite'">
                    <section v-if="personal.length">
                        <h3>
                            {{ t('synastry.personal.title') }}
                            <span class="text-xs font-normal text-ink-3">{{ personal.length }}</span>
                        </h3>
                        <SynastryContactsTable
                            :contacts="personal"
                            :other-name="firstName(otherName)"
                            :client-name="firstName(clientName)"
                            :caption="t('synastry.personal.title')"
                            :pointed="pointed"
                            @point="pointed = $event"
                        />
                    </section>
                    <section v-if="ready.contacts.length">
                        <h3>
                            {{ t('synastry.contacts.title') }}
                            <span class="text-xs font-normal text-ink-3">{{
                                t('synastry.contacts.count', { count: ready.contacts.length }, ready.contacts.length)
                            }}</span>
                        </h3>
                        <SynastryContactsTable
                            :contacts="ready.contacts"
                            :other-name="firstName(otherName)"
                            :client-name="firstName(clientName)"
                            :caption="t('synastry.contacts.title')"
                            :pointed="pointed"
                            @point="pointed = $event"
                        />
                    </section>
                    <section v-for="overlay in overlays" :key="overlay.ring">
                        <h3>
                            {{ overlay.title }}
                            <span v-if="overlay.chart.houses" class="text-xs font-normal text-ink-3">{{
                                t('synastry.overlay.inHouses', { name: firstName(overlay.host) })
                            }}</span>
                        </h3>
                        <PositionsTable
                            :chart="overlay.chart"
                            :caption="t('synastry.overlay.caption', { name: overlay.title, host: overlay.host })"
                            :house-title="t('synastry.overlay.houseTitle', { name: overlay.host })"
                            :ring="overlay.ring"
                            :wheel-houses="overlay.ring === 'outer'"
                            :pointed="pointed"
                            @point="pointed = $event"
                        />
                    </section>
                </template>
                <template v-else>
                    <section>
                        <h3>{{ t('synastry.composite.positions') }}</h3>
                        <PositionsTable
                            :chart="composite"
                            :caption="t('synastry.composite.positions')"
                            ring="inner"
                            wheel-houses
                            :pointed="pointed"
                            @point="pointed = $event"
                        />
                    </section>
                    <section v-if="composite.houses">
                        <h3>
                            {{ t('chart.cusps.title') }}
                            <span class="font-mono text-xs font-normal text-ink-3">{{
                                labels.houseSystem(composite.houses.system)
                            }}</span>
                        </h3>
                        <HouseCuspsTable :cusps="composite.houses.cusps" :pointed="pointed" @point="pointed = $event" />
                    </section>
                    <section>
                        <h3>
                            {{ t('synastry.composite.aspects') }}
                            <span class="text-xs font-normal text-ink-3">{{
                                t('chart.aspects.count', { count: composite.aspects.length }, composite.aspects.length)
                            }}</span>
                        </h3>
                        <AspectsTable :aspects="composite.aspects" :pointed="pointed" @point="pointed = $event" />
                    </section>
                </template>
            </template>
        </ChartZoomDialog>
    </div>
</template>
