<script setup>
import { useI18n } from 'vue-i18n';

import { useLabels } from '@/composables/useLabels';
import { ASPECT_GLYPHS, formatOrb, lineShown } from '@/lib/chart';
import { formatDateTime } from '@/lib/datetime';
import { exactDates } from '@/lib/transits';
import { BODY_GLYPHS } from '@/lib/zodiac';

/**
 * The transits' contacts to the natal chart (docs/spec/11), by orb: the transit, the aspect, the
 * natal point, the orb with whether it is applying or separating under it, and the dates the
 * contact is exact (the nearest one stands out). On the Transits tab and beside the enlarged
 * wheel. A row points its line on the wheel, mouse only, as everywhere.
 */
const props = defineProps({
    contacts: { type: Array, required: true },
    /** Whether each transit is retrograde: { body: true }. */
    retrograde: { type: Object, default: () => ({}) },
    /** The moment of the transits (ISO) and the zone its dates are shown in. */
    moment: { type: String, required: true },
    timezone: { type: String, required: true },
    pointed: { type: Object, default: null },
    // Narrow columns: beside the wheel on a laptop and in the enlarged view.
    dense: { type: Boolean, default: false },
});

const emit = defineEmits(['point']);

const { t, locale } = useI18n();
const labels = useLabels();

const shown = (contact) => lineShown(props.pointed, contact.transit, contact.natal, true);

function point(event, contact) {
    if (event.pointerType !== 'touch')
        emit('point', contact ? { line: { a: contact.transit, b: contact.natal } } : null);
}

const glyph = (key) => BODY_GLYPHS[key] ?? t(`chart.angleAbbr.${key}`);
const isAngle = (key) => !BODY_GLYPHS[key];
const dateOf = (iso) => formatDateTime(iso, locale.value, props.timezone, { dateStyle: 'medium' });
</script>

<template>
    <table class="data" :class="{ dense }">
        <caption class="sr-only">
            {{
                t('transits.contacts.title')
            }}
        </caption>
        <thead>
            <tr>
                <th scope="col">{{ t('transits.contacts.transit') }}</th>
                <th scope="col">{{ t('chart.aspects.aspect') }}</th>
                <th scope="col">{{ t('transits.contacts.natal') }}</th>
                <th scope="col" class="text-right">{{ t('transits.contacts.orb') }}</th>
                <th scope="col">{{ t('transits.contacts.exact') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr
                v-for="contact in contacts"
                :key="`${contact.transit}-${contact.natal}-${contact.type}`"
                class="cursor-default!"
                :class="{ 'is-pointed': shown(contact) }"
                @pointerenter="point($event, contact)"
                @pointerleave="point($event, null)"
            >
                <th scope="row" class="font-normal whitespace-nowrap">
                    <span class="mr-1.5 inline-block w-4 text-center text-base text-link" aria-hidden="true">{{
                        glyph(contact.transit)
                    }}</span>{{ labels.point(contact.transit) }}
                    <span
                        v-if="retrograde[contact.transit]"
                        v-tip="t('chart.retrograde')"
                        class="ml-0.5 font-mono text-warn"
                        ><span aria-hidden="true">℞</span><span class="sr-only">{{ t('chart.retrograde') }}</span></span
                    >
                </th>
                <td class="whitespace-nowrap" :class="`asp-${contact.type}`">
                    <span class="aspect-glyph mr-1.5 text-base" aria-hidden="true">{{
                        ASPECT_GLYPHS[contact.type]
                    }}</span>
                    {{ t(`aspectTypes.${contact.type}`) }}
                </td>
                <td class="whitespace-nowrap">
                    <span
                        class="mr-1.5 inline-block w-4 text-center text-ink-2"
                        :class="isAngle(contact.natal) ? 'font-mono text-[0.625rem]' : 'text-base'"
                        aria-hidden="true"
                        >{{ glyph(contact.natal) }}</span>{{ labels.point(contact.natal) }}
                </td>
                <td class="text-right whitespace-nowrap">
                    <span class="font-mono">{{ formatOrb(contact.orb) }}</span>
                    <span v-if="contact.applying !== null" class="block text-xs text-ink-3">{{
                        contact.applying ? t('chart.aspects.applying') : t('chart.aspects.separating')
                    }}</span>
                </td>
                <td class="text-xs whitespace-nowrap">
                    <template v-if="contact.exact">
                        <span
                            v-for="day in exactDates(contact.exact, moment)"
                            :key="day.date"
                            class="block"
                            :class="day.nearest ? 'font-medium text-ink' : day.past ? 'text-ink-4' : 'text-ink-3'"
                            >{{ dateOf(day.date) }}</span
                        >
                        <span v-if="!contact.exact.length" class="text-ink-4">{{
                            t('transits.contacts.exactNone')
                        }}</span>
                    </template>
                </td>
            </tr>
        </tbody>
    </table>
</template>
