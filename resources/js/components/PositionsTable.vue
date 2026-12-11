<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { houseOf } from '@/lib/chart';
import { BODY_GLYPHS, formatDegrees, splitLongitude } from '@/lib/zodiac';

/**
 * The natal positions as a table — the readable alternative to the chart wheel
 * for phones and screen readers (docs/spec/11): each body with its sign,
 * degree, house and motion, then the Ascendant and Midheaven.
 *
 * Transits (Phase 7a) reuse it: `chart` then carries the transiting
 * positions, each with the natal house it falls in, and the natal houses.
 * So does synastry (Phase 7e): one person's positions and angles in the
 * other's houses, or no house column when the other has no birth time.
 *
 * Beside a wheel, `ring` says which ring of it the rows are ('inner' — the
 * chart, 'outer' — transits or the other person): the row under the mouse is
 * reported as the `point` event (null when it is left) and the parent hands it
 * to the wheel's `focus`; `pointed` is the point shown now, so its row is
 * marked whether the pointer rests here or on the wheel. A contact shown
 * (`{ line: { a, b } }`, from a contacts table) marks its end on this ring:
 * `a` on the outer ring, `b` in the chart.
 */
const props = defineProps({
    chart: { type: Object, required: true },
    // Narrow columns: sign names are left to screen readers, the glyph shows the sign.
    compact: { type: Boolean, default: false },
    caption: { type: String, default: '' },
    /** What the house column means, when it is not the chart's own house. */
    houseTitle: { type: String, default: '' },
    ring: { type: String, default: null },
    pointed: { type: Object, default: null },
});

const emit = defineEmits(['point']);
const { t } = useI18n();

function isPointed(key) {
    const shown = props.pointed;
    if (!props.ring || !shown) return false;
    if (shown.line) return (props.ring === 'outer' ? shown.line.a : shown.line.b) === key;

    return shown.ring === props.ring && shown.key === key;
}

// Only the mouse: on a touch screen the wheel is out of sight while the finger is on the table.
function enter(event, key) {
    if (props.ring && event.pointerType !== 'touch') emit('point', { ring: props.ring, key });
}

function leave(event) {
    if (props.ring && event.pointerType !== 'touch') emit('point', null);
}

const hasHouses = computed(() => Boolean(props.chart.houses));

const rows = computed(() =>
    props.chart.positions.map((position) => ({
        ...position,
        isMoonRange: position.body === 'moon' && props.chart.moon_range,
    })),
);

const angleRows = computed(() =>
    props.chart.angles
        ? ['asc', 'mc'].map((key) => ({
              key,
              longitude: props.chart.angles[key],
              house: props.chart.houses ? houseOf(props.chart.angles[key], props.chart.houses.cusps) : null,
          }))
        : [],
);

const elementColor = { fire: 'text-fire', earth: 'text-earth', air: 'text-air', water: 'text-water' };

function signCell(longitude) {
    const { sign } = splitLongitude(longitude);
    return { glyph: sign.glyph, name: t(`signs.${sign.key}`), color: elementColor[sign.element] };
}
</script>

<template>
    <table class="data" :class="{ dense: compact }">
        <caption class="sr-only">
            {{
                caption || t('chart.positionsTitle')
            }}
        </caption>
        <thead>
            <tr>
                <th scope="col">{{ t('chart.body') }}</th>
                <th scope="col">{{ t('chart.sign') }}</th>
                <th scope="col">{{ t('chart.position') }}</th>
                <th v-if="hasHouses" scope="col" class="text-right">
                    <span v-tip="houseTitle || t('chart.house')" aria-hidden="true">{{ t('chart.houseShort') }}</span>
                    <span class="sr-only">{{ houseTitle || t('chart.house') }}</span>
                </th>
                <th scope="col">
                    <span class="sr-only">{{ t('chart.motion') }}</span>
                </th>
            </tr>
        </thead>
        <tbody>
            <tr
                v-for="row in rows"
                :key="row.body"
                class="cursor-default!"
                :class="{ 'is-pointed': isPointed(row.body) }"
                @pointerenter="enter($event, row.body)"
                @pointerleave="leave"
            >
                <th scope="row" class="font-normal">
                    <span class="mr-2 inline-block w-4 text-center text-base text-ink-2" aria-hidden="true">{{
                        BODY_GLYPHS[row.body]
                    }}</span>
                    <span :class="row.body === 'mean_node' ? 'text-ink-3' : 'text-ink'">{{
                        t(`bodies.${row.body}`)
                    }}</span>
                </th>

                <!-- Unknown time: the Moon is a span, possibly across a sign boundary. -->
                <td v-if="row.isMoonRange" colspan="2">
                    <span class="font-mono">{{ formatDegrees(chart.moon_range.from) }}</span>
                    <span :class="signCell(chart.moon_range.from).color" class="mx-1" aria-hidden="true">{{
                        signCell(chart.moon_range.from).glyph
                    }}</span>
                    <span class="text-ink-3" :class="{ 'sr-only': compact }">{{
                        signCell(chart.moon_range.from).name
                    }}</span>
                    <span class="mx-1.5 text-ink-4">–</span>
                    <span class="font-mono">{{ formatDegrees(chart.moon_range.to) }}</span>
                    <span :class="signCell(chart.moon_range.to).color" class="mx-1" aria-hidden="true">{{
                        signCell(chart.moon_range.to).glyph
                    }}</span>
                    <span class="text-ink-3" :class="{ 'sr-only': compact }">{{
                        signCell(chart.moon_range.to).name
                    }}</span>
                    <div class="text-xs text-ink-3">{{ t('chart.moonRange') }}</div>
                </td>

                <template v-else>
                    <td>
                        <span :class="signCell(row.longitude).color" class="mr-1.5 text-base" aria-hidden="true">{{
                            signCell(row.longitude).glyph
                        }}</span>
                        <span :class="{ 'sr-only': compact }">{{ signCell(row.longitude).name }}</span>
                    </td>
                    <td class="font-mono whitespace-nowrap">{{ formatDegrees(row.longitude) }}</td>
                </template>

                <td v-if="hasHouses" class="text-right font-mono text-ink-2">{{ row.house }}</td>

                <td class="text-right">
                    <span v-if="row.retrograde" v-tip="t('chart.retrograde')" class="font-mono text-warn">
                        <span aria-hidden="true">℞</span>
                        <span class="sr-only">{{ t('chart.retrograde') }}</span>
                    </span>
                </td>
            </tr>

            <tr
                v-for="row in angleRows"
                :key="row.key"
                class="cursor-default!"
                :class="{ 'is-pointed': isPointed(row.key) }"
                @pointerenter="enter($event, row.key)"
                @pointerleave="leave"
            >
                <th scope="row" class="font-normal">
                    <span
                        class="mr-2 inline-block w-4 text-center font-mono text-[10px] text-ink-2"
                        aria-hidden="true"
                        >{{ t(`chart.angleAbbr.${row.key}`) }}</span
                    >
                    {{ t(`chart.angles.${row.key}`) }}
                </th>
                <td>
                    <span :class="signCell(row.longitude).color" class="mr-1.5 text-base" aria-hidden="true">{{
                        signCell(row.longitude).glyph
                    }}</span>
                    <span :class="{ 'sr-only': compact }">{{ signCell(row.longitude).name }}</span>
                </td>
                <td class="font-mono whitespace-nowrap">{{ formatDegrees(row.longitude) }}</td>
                <td v-if="hasHouses" class="text-right font-mono text-ink-2">{{ row.house }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
</template>
