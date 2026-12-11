<script setup>
import { gsap } from 'gsap';
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import {
    ANGLES,
    arcPath,
    aspectWeight,
    bandPath,
    describeChart,
    houseFocus,
    houseMiddle,
    longitudeText,
    normalize,
    polar,
    spread,
    wheelFocus,
    wheelRotation,
} from '@/lib/chart';
import { hideTooltip, showTooltip } from '@/lib/tooltip';
import { BODY_GLYPHS, SIGNS, formatDegrees } from '@/lib/zodiac';

/**
 * The natal chart wheel as inline SVG (docs/spec/11): the sign ring, house
 * cusps with their numbers, the bodies with degree, minute and ℞, aspect
 * lines coloured by type, and the angles marked. Colours come from the design
 * tokens through the .wheel styles, so themes and branding reach it.
 *
 * With a birth time the Ascendant sits at nine o'clock; without one there are
 * no angles or houses, 0° Aries takes that place and the Moon is drawn as the
 * arc it covered during the birth date. The position table next to the wheel
 * carries the same information in reading order; the SVG also describes
 * itself for screen readers.
 *
 * With `outer` another set of positions rides on an outer ring — the planets
 * of another moment (transits, Phase 7a) or another person's chart (synastry,
 * Phase 7e) — and the lines join them to the natal points they aspect instead
 * of showing the natal aspects.
 *
 * Pointing at a body or an angle — the mouse resting on it, or a tap on a
 * touch screen — names it in the page's tooltip bubble, keeps its lines and
 * the points at their other ends in view and fades the rest (`wheelFocus` in
 * lib/chart decides what stays); GSAP animates the change.
 */
const props = defineProps({
    chart: { type: Object, required: true },
    name: { type: String, default: '' },
    // Drawn small: degree labels would be unreadable, the table beside it has them.
    compact: { type: Boolean, default: false },
    /**
     * Positions for the outer ring: [{ body, longitude, retrograde }]. Another
     * person's Ascendant and Midheaven come as body 'asc' / 'mc'; a Moon with
     * `range` ({ from, to }) is a span without a birth time.
     */
    outer: { type: Array, default: null },
    /** Whose positions the outer ring holds ("Transits", a name), for their tooltips. */
    outerLabel: { type: String, default: '' },
    /** Contacts drawn as lines: [{ a, b, type, orb, from, to }] (contactLines in lib/transits, synastryLines in lib/synastry). */
    contacts: { type: Array, default: null },
    /** The wheel's title for screen readers, where the default one does not fit. */
    heading: { type: String, default: '' },
    /**
     * A point shown from outside — `{ ring: 'inner' | 'outer', key }`, the row the pointer rests
     * on in a table beside the wheel, or one line `{ line: { a, b } }` from a contacts table:
     * lit like a point under the mouse, without a tooltip (the row says it all). The wheel
     * reports its own pointing with the `point` event (null when it ends), so tables can mark
     * their rows.
     */
    focus: { type: Object, default: null },
});

const emit = defineEmits(['point']);

const { t } = useI18n();
const id = useId();

// The outer ring needs room around the natal wheel.
const size = computed(() => (props.outer ? 800 : 640));
const C = computed(() => size.value / 2);
const R = {
    transitOut: 366,
    transitGlyph: 314,
    out: 292,
    sign: 254,
    marker: 247,
    moonArc: 244,
    glyph: 233,
    house: 184,
    inner: 158,
};

/**
 * The degree label sits inside its glyph. It is wider than tall, so on the
 * left and right of the wheel it needs more room along the radius.
 */
function degreeRadius(longitude) {
    const theta = ((180 + longitude - rotation.value) * Math.PI) / 180;

    return R.glyph - 17 - 13 * Math.abs(Math.cos(theta));
}

/** A transit's degree label sits outside its glyph, with the same extra room at the sides. */
function transitDegreeRadius(longitude) {
    const theta = ((180 + longitude - rotation.value) * Math.PI) / 180;

    return R.transitGlyph + 18 + 13 * Math.abs(Math.cos(theta));
}

/** Degrees kept between neighbouring glyphs. */
const MIN_GAP = 8.5;

const rotation = computed(() => wheelRotation(props.chart));
const at = (longitude, radius) => polar(longitude, radius, rotation.value, C.value);
const f = (n) => n.toFixed(2);

function segment(longitude, from, to, toLongitude = longitude) {
    const [x1, y1] = at(longitude, from);
    const [x2, y2] = at(toLongitude, to);

    return { x1: f(x1), y1: f(y1), x2: f(x2), y2: f(y2) };
}

const signs = computed(() =>
    SIGNS.map((sign, i) => {
        const [x, y] = at(i * 30 + 15, (R.out + R.sign) / 2);

        return { ...sign, x: f(x), y: f(y), boundary: segment(i * 30, R.sign, R.out) };
    }),
);

// Every degree, longer at 5° and 10°; the sign boundaries are drawn with the signs.
const ticks = computed(() =>
    Array.from({ length: 360 }, (_, degree) => degree)
        .filter((degree) => degree % 30 !== 0)
        .map((degree) => segment(degree, R.sign, R.sign + (degree % 10 === 0 ? 8 : degree % 5 === 0 ? 5.5 : 3))),
);

const houses = computed(() => {
    const cusps = props.chart.houses?.cusps;
    if (!cusps) return [];

    return cusps.map((cusp, i) => {
        const [x, y] = at(houseMiddle(cusps, i), (R.inner + R.house) / 2);
        const next = cusps[(i + 1) % 12];
        const slice = (inner, outer) => bandPath(cusp, next, inner, outer, rotation.value, C.value);

        return {
            number: i + 1,
            line: segment(cusp, R.inner, R.sign),
            x: f(x),
            y: f(y),
            // Lit while the house is shown; the band of its number is where the pointer finds it.
            sector: slice(R.inner, R.sign),
            band: slice(R.inner, R.house),
            label: `${t('chart.cusps.house')} ${i + 1} · ${longitudeText(cusp, t)}`,
        };
    });
});

/** A point of the wheel as the tables know it; a house carries its cusp and the next. */
function targetOf(ring, key) {
    if (ring !== 'house') return { ring, key };
    const cusps = props.chart.houses.cusps;

    return { ring, key, from: cusps[key - 1], to: cusps[key % 12] };
}

/** What stays in view while a house is shown: the points of both rings inside it. */
function focusOnHouse(key) {
    const { from, to } = targetOf('house', key);
    const points = (positions) =>
        (positions ?? []).map((position) => ({ key: position.body, longitude: position.longitude }));

    return houseFocus({ from, to }, points(props.chart.positions), points(props.outer));
}

const angles = computed(() => {
    const values = props.chart.angles;
    if (!values) return [];

    return ANGLES.map((key) => {
        const edge = props.outer ? R.transitOut : R.out;
        const [x, y] = at(values[key], edge + 18);

        // Inside the sign ring, then a short pointer outside it, so the sign glyphs stay clear.
        return {
            key,
            main: key === 'asc' || key === 'mc',
            line: segment(values[key], R.inner, R.sign),
            pointer: segment(values[key], edge, edge + 9),
            x: f(x),
            y: f(y),
            label: `${t(`chart.angles.${key}`)} ${longitudeText(values[key], t)}`,
        };
    });
});

/** The Moon's span when the birth time is unknown, and its middle. */
const moonRange = computed(() => {
    const range = props.chart.moon_range;
    if (!range) return null;

    return {
        path: arcPath(range.from, range.to, R.moonArc, rotation.value, C.value),
        middle: normalize(range.from + normalize(range.to - range.from) / 2),
    };
});

// The mean node would sit on top of the true node; it stays in the table.
const bodies = computed(() => {
    const shown = props.chart.positions
        .filter((position) => position.body !== 'mean_node')
        .map((position) => ({
            ...position,
            at: position.body === 'moon' && moonRange.value ? moonRange.value.middle : position.longitude,
        }));
    const display = spread(
        shown.map((position) => ({ key: position.body, longitude: position.at })),
        MIN_GAP,
    );

    return shown.map((position) => {
        const where = display[position.body];
        const [gx, gy] = at(where, R.glyph);
        const [dx, dy] = at(where, degreeRadius(where));
        const isRange = position.body === 'moon' && moonRange.value;

        return {
            ...position,
            glyph: BODY_GLYPHS[position.body],
            gx: f(gx),
            gy: f(gy),
            dx: f(dx),
            dy: f(dy),
            degree: isRange ? null : formatDegrees(position.longitude),
            marker: segment(position.at, R.sign, R.marker),
            // From the true degree to the glyph, where the glyph had to move aside.
            leader:
                Math.abs(normalize(where - position.at + 180) - 180) > 0.5
                    ? segment(position.at, R.marker, R.glyph + 12, where)
                    : null,
            label: isRange
                ? `${t(`bodies.${position.body}`)}: ${t('chart.describe.range', {
                      from: longitudeText(props.chart.moon_range.from, t),
                      to: longitudeText(props.chart.moon_range.to, t),
                  })}`
                : [
                      `${t(`bodies.${position.body}`)} ${longitudeText(position.longitude, t)}`,
                      position.house ? t('chart.describe.house', { house: position.house }) : null,
                      position.retrograde ? t('chart.retrograde') : null,
                  ]
                      .filter(Boolean)
                      .join(' · '),
        };
    });
});

// The outer positions, spread along the outer ring like the natal ones.
const outerBodies = computed(() => {
    if (!props.outer) return [];

    const shown = props.outer.filter((position) => position.body !== 'mean_node');
    const display = spread(
        shown.map((position) => ({ key: position.body, longitude: position.longitude })),
        MIN_GAP,
    );

    return shown.map((position) => {
        const where = display[position.body];
        const [gx, gy] = at(where, R.transitGlyph);
        const [dx, dy] = at(where, transitDegreeRadius(where));
        const isAngle = !BODY_GLYPHS[position.body];
        const name = isAngle ? t(`chart.angles.${position.body}`) : t(`bodies.${position.body}`);
        const place = position.range
            ? t('chart.describe.range', {
                  from: longitudeText(position.range.from, t),
                  to: longitudeText(position.range.to, t),
              })
            : longitudeText(position.longitude, t);

        return {
            ...position,
            isAngle,
            glyph: isAngle ? t(`chart.angleAbbr.${position.body}`) : BODY_GLYPHS[position.body],
            gx: f(gx),
            gy: f(gy),
            dx: f(dx),
            dy: f(dy),
            degree: position.range ? '≈' : formatDegrees(position.longitude),
            marker: segment(position.longitude, R.out, R.out + 7),
            leader:
                Math.abs(normalize(where - position.longitude + 180) - 180) > 0.5
                    ? segment(position.longitude, R.out + 7, R.transitGlyph - 11, where)
                    : null,
            label: [
                `${props.outerLabel ? `${props.outerLabel}: ` : ''}${name} ${place}`,
                position.retrograde ? t('chart.retrograde') : null,
            ]
                .filter(Boolean)
                .join(' · '),
        };
    });
});

const aspectLines = computed(() => {
    if (props.contacts) {
        return props.contacts.map((contact) => ({
            a: contact.a ?? contact.transit,
            b: contact.b ?? contact.natal,
            type: contact.type,
            weight: aspectWeight(contact.orb),
            ...segment(contact.from, R.inner, R.inner, contact.to),
        }));
    }

    const longitudes = Object.fromEntries(props.chart.positions.map((position) => [position.body, position.longitude]));
    Object.assign(longitudes, props.chart.angles ?? {});

    return (props.chart.aspects ?? [])
        .filter((aspect) => longitudes[aspect.a] !== undefined && longitudes[aspect.b] !== undefined)
        .map((aspect) => ({
            ...aspect,
            weight: aspectWeight(aspect.orb),
            ...segment(longitudes[aspect.a], R.inner, R.inner, longitudes[aspect.b]),
        }));
});

const title = computed(() => {
    if (props.heading) return props.heading;

    if (props.outer) {
        return props.name ? t('chart.wheel.transitsTitle', { name: props.name }) : t('chart.wheel.transitsTitleNoName');
    }

    return props.name ? t('chart.wheel.title', { name: props.name }) : t('chart.wheel.titleNoName');
});
const description = computed(() => describeChart(props.chart, t));

/* ---------------- Pointing at a point ---------------- */

const svg = ref(null);
// Around a glyph, so a point is easy to hit; the compact wheel is drawn smaller.
const hitRadius = computed(() => (props.compact ? 15 : 12));
// How far the rest of the wheel fades while one point is in view.
const FADED = 0.12;

let pointed = null; // { target: { ring, key } | { line }, glyph, outside }
let pinned = false; // a tap holds it until the next tap

function sameTarget(x, y) {
    if (!x || !y) return false;
    if (x.line || y.line) return Boolean(x.line && y.line) && x.line.a === y.line.a && x.line.b === y.line.b;

    return x.ring === y.ring && x.key === y.key;
}

/**
 * One animation per element at a time: whatever still runs on it stops first. (GSAP's
 * `overwrite: 'auto'` let the fade-back of the point just left win over the next point.)
 */
function animate(targets, vars, duration) {
    gsap.killTweensOf(targets);
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    return gsap.to(targets, { ...vars, duration: reduced ? 0 : duration });
}

/**
 * Lights up a point or one line (`target`, see wheelFocus). A point's glyph grows a little and,
 * given a label, names it in the tooltip; a line from a contacts table has no glyph of its own.
 */
function light(target, glyph = null, label = null) {
    if (pointed?.glyph && pointed.glyph !== glyph) {
        hideTooltip(pointed.glyph);
        settle(pointed.glyph);
    }
    pointed = { target, glyph, outside: !label };

    const focus =
        target.ring === 'house'
            ? focusOnHouse(target.key)
            : wheelFocus(aspectLines.value, target, Boolean(props.contacts));
    const lit = (line) => focus.lines.has(Number(line.dataset.line));

    // The point's own lines come forward in full; everything else steps back.
    animate(
        svg.value.querySelectorAll('.asp'),
        { '--dim': (i, line) => (lit(line) ? 1 : FADED), '--lit': (i, line) => (lit(line) ? 1 : 0) },
        0.25,
    );
    animate(
        svg.value.querySelectorAll('.body'),
        { '--dim': (i, body) => (focus[body.dataset.ring].has(body.dataset.key) ? 1 : FADED) },
        0.25,
    );
    animate(
        svg.value.querySelectorAll('.house-sector'),
        { '--lit': (i, sector) => (target.ring === 'house' && Number(sector.dataset.house) === target.key ? 1 : 0) },
        0.25,
    );
    if (!glyph) return;
    animate(glyph, { scale: 1.3, transformOrigin: '50% 50%', ease: 'back.out(3)' }, 0.3);
    if (label) showTooltip(glyph, label);
}

/** A point: `group` is its `[data-key]` element; without a label no tooltip shows. */
function point(group, ring, key, label = null) {
    light({ ring, key }, group.querySelector('.planet-glyph, .angle-label, .house-num'), label);
}

function settle(glyph) {
    animate(glyph, { scale: 1 }, 0.3);
}

/** Everything back as drawn; `silent` when the change came from outside and needs no report. */
function release({ silent = false } = {}) {
    if (!pointed) return;
    if (pointed.glyph) {
        hideTooltip(pointed.glyph);
        settle(pointed.glyph);
    }
    pointed = null;
    pinned = false;
    document.removeEventListener('pointerdown', onPointerDownAnywhere, true);
    if (!silent) emit('point', null);

    if (!svg.value) return;
    // Back to what the stylesheet says once the fade-back ends (a new point stops it first).
    const back = (targets, values) => animate(targets, { ...values, clearProps: Object.keys(values).join(',') }, 0.3);
    back(svg.value.querySelectorAll('.asp'), { '--dim': 1, '--lit': 0 });
    back(svg.value.querySelectorAll('.body'), { '--dim': 1 });
    back(svg.value.querySelectorAll('.house-sector'), { '--lit': 0 });
}

/** The pointer (or a tap) on a point of the wheel itself. */
function pointHere(event, ring, key, label) {
    point(event.currentTarget, ring, key, label);
    emit('point', targetOf(ring, key));
}

// The mouse (or a pen) rests on a point and leaves it.
function enter(event, ring, key, label) {
    if (event.pointerType !== 'touch' && !pinned) pointHere(event, ring, key, label);
}

function leave(event) {
    if (event.pointerType !== 'touch' && !pinned) release();
}

// A tap on a touch screen holds the point; another tap on it, or anywhere else, lets it go.
function tap(event, ring, key, label) {
    if (event.pointerType !== 'touch') return;
    if (pinned && sameTarget(pointed?.target, { ring, key })) {
        release();
        return;
    }

    pointHere(event, ring, key, label);
    pinned = true;
    document.addEventListener('pointerdown', onPointerDownAnywhere, true);
}

function onPointerDownAnywhere(event) {
    if (!svg.value?.contains(event.target) || !event.target.closest?.('[data-key]')) release();
}

// A row of a table beside the wheel: the same light, no tooltip. The wheel's own report comes
// back here as the same point and changes nothing.
watch(
    () => props.focus,
    (focus) => {
        if (pinned) return;
        if (!focus) {
            if (pointed?.outside) release({ silent: true });
            return;
        }
        if (sameTarget(pointed?.target, focus)) return;
        if (focus.line) {
            light(focus);
            return;
        }

        const group = svg.value?.querySelector(`[data-ring="${focus.ring}"][data-key="${focus.key}"]`);
        // The mean node is in the tables but not on the wheel.
        if (group) point(group, focus.ring, focus.key);
        else release({ silent: true });
    },
);

// A new chart or another set of lines draws the wheel afresh.
watch(
    () => [props.chart, props.outer, props.contacts],
    () => release(),
);
// Gone (another view took its place): the table's marked row goes too.
onBeforeUnmount(() => release());
</script>

<template>
    <svg
        ref="svg"
        class="wheel"
        :class="{ 'is-compact': compact, 'has-outer': outer }"
        :viewBox="`0 0 ${size} ${size}`"
        role="img"
        :aria-label="title"
        :aria-describedby="`${id}-desc`"
        xmlns="http://www.w3.org/2000/svg"
    >
        <!-- The name is an aria-label, not a <title>: browsers show a <title> as a tooltip over the whole wheel. -->
        <desc :id="`${id}-desc`">{{ description }}</desc>

        <!-- Rings -->
        <circle v-if="outer" :cx="C" :cy="C" :r="R.transitOut" class="outer-band" />
        <circle :cx="C" :cy="C" :r="R.out" class="band" />
        <circle :cx="C" :cy="C" :r="R.sign" class="face" />
        <circle v-if="houses.length" :cx="C" :cy="C" :r="R.house" class="ring" />
        <circle :cx="C" :cy="C" :r="R.inner" class="ring" />

        <!-- Signs, their boundaries and the degree scale -->
        <g aria-hidden="true">
            <line v-for="(tick, i) in ticks" :key="`t${i}`" v-bind="tick" class="tick" />
            <template v-for="sign in signs" :key="sign.key">
                <line v-bind="sign.boundary" class="sign-edge" />
                <text :x="sign.x" :y="sign.y" class="sign-glyph" :class="`el-${sign.element}`">{{ sign.glyph }}</text>
            </template>
        </g>

        <!-- Houses -->
        <g aria-hidden="true">
            <path
                v-for="house in houses"
                :key="`s${house.number}`"
                :d="house.sector"
                class="house-sector"
                :data-house="house.number"
            />
            <template v-for="house in houses" :key="house.number">
                <line v-bind="house.line" class="cusp" />
                <g
                    class="house-point"
                    data-ring="house"
                    :data-key="house.number"
                    @pointerenter="enter($event, 'house', house.number, house.label)"
                    @pointerleave="leave"
                    @pointerdown="tap($event, 'house', house.number, house.label)"
                >
                    <path :d="house.band" class="hit" />
                    <text :x="house.x" :y="house.y" class="house-num">{{ house.number }}</text>
                </g>
            </template>
        </g>

        <!-- Aspects -->
        <g aria-hidden="true">
            <line
                v-for="(aspect, index) in aspectLines"
                :key="`${aspect.a}-${aspect.b}-${aspect.type}`"
                :data-line="index"
                :x1="aspect.x1"
                :y1="aspect.y1"
                :x2="aspect.x2"
                :y2="aspect.y2"
                class="asp"
                :class="[`asp-${aspect.type}`, `asp-${aspect.weight}`]"
            />
        </g>

        <!-- Angles -->
        <g aria-hidden="true">
            <template v-for="angle in angles" :key="angle.key">
                <line v-bind="angle.line" class="angle-line" :class="{ 'is-main': angle.main }" />
                <line v-bind="angle.pointer" class="angle-line" :class="{ 'is-main': angle.main }" />
                <g
                    class="angle-point"
                    data-ring="inner"
                    :data-key="angle.key"
                    @pointerenter="enter($event, 'inner', angle.key, angle.label)"
                    @pointerleave="leave"
                    @pointerdown="tap($event, 'inner', angle.key, angle.label)"
                >
                    <circle :cx="angle.x" :cy="angle.y" :r="hitRadius" class="hit" />
                    <text :x="angle.x" :y="angle.y" class="angle-label" :class="{ 'is-main': angle.main }">
                        {{ t(`chart.angleAbbr.${angle.key}`) }}
                    </text>
                </g>
            </template>
        </g>

        <!-- The Moon's span without a birth time -->
        <path v-if="moonRange" :d="moonRange.path" class="moon-range" aria-hidden="true" />

        <!-- Bodies -->
        <g
            v-for="body in bodies"
            :key="body.body"
            class="body"
            data-ring="inner"
            :data-key="body.body"
            @pointerenter="enter($event, 'inner', body.body, body.label)"
            @pointerleave="leave"
            @pointerdown="tap($event, 'inner', body.body, body.label)"
        >
            <line v-bind="body.marker" class="marker" />
            <line v-if="body.leader" v-bind="body.leader" class="leader" />
            <circle :cx="body.gx" :cy="body.gy" :r="hitRadius" class="hit" />
            <text :x="body.gx" :y="body.gy" class="planet-glyph">{{ body.glyph }}</text>
            <text v-if="body.degree && !compact" :x="body.dx" :y="body.dy" class="planet-deg">
                {{ body.degree }}
                <tspan v-if="body.retrograde" class="planet-retro">℞</tspan>
            </text>
        </g>

        <!-- The planets of the other moment, or of the other person -->
        <g
            v-for="body in outerBodies"
            :key="`outer-${body.body}`"
            class="body outer"
            data-ring="outer"
            :data-key="body.body"
            @pointerenter="enter($event, 'outer', body.body, body.label)"
            @pointerleave="leave"
            @pointerdown="tap($event, 'outer', body.body, body.label)"
        >
            <line v-bind="body.marker" class="marker" />
            <line v-if="body.leader" v-bind="body.leader" class="leader" />
            <circle :cx="body.gx" :cy="body.gy" :r="hitRadius" class="hit" />
            <text :x="body.gx" :y="body.gy" class="planet-glyph" :class="{ 'is-angle': body.isAngle }">
                {{ body.glyph }}
            </text>
            <text v-if="!compact" :x="body.dx" :y="body.dy" class="planet-deg">
                {{ body.degree }}
                <tspan v-if="body.retrograde" class="planet-retro">℞</tspan>
            </text>
        </g>
    </svg>
</template>
