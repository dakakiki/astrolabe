<script setup>
import { useI18n } from 'vue-i18n';

import { useLabels } from '@/composables/useLabels';
import { ASPECT_GLYPHS, formatOrb } from '@/lib/chart';
import { BODY_GLYPHS } from '@/lib/zodiac';

/**
 * Contacts between two charts (Phase 7e): the other person's point, the
 * aspect, the client's point and the orb. Both charts stand still, so there
 * is no applying or separating.
 *
 * Beside the synastry wheel: the row under the mouse is reported as the
 * `point` event (`{ line: { a, b } }`, null when it is left) for the wheel's
 * `focus`; `pointed` is what the wheel shows now, so the row of that contact,
 * or every row of the point shown (outer ring = `a`, the client = `b`), is marked.
 */
const props = defineProps({
    /** [{ a, b, type, orb }]: `a` the other person's point, `b` the client's. */
    contacts: { type: Array, required: true },
    otherName: { type: String, required: true },
    clientName: { type: String, required: true },
    caption: { type: String, required: true },
    pointed: { type: Object, default: null },
});

const emit = defineEmits(['point']);
const { t } = useI18n();
const labels = useLabels();

function isPointed(contact) {
    const shown = props.pointed;
    if (!shown) return false;
    if (shown.line) return shown.line.a === contact.a && shown.line.b === contact.b;

    return shown.key === (shown.ring === 'outer' ? contact.a : contact.b);
}

// Only the mouse: on a touch screen the wheel is out of sight while the finger is on the table.
function enter(event, contact) {
    if (event.pointerType !== 'touch') emit('point', { line: { a: contact.a, b: contact.b } });
}

function leave(event) {
    if (event.pointerType !== 'touch') emit('point', null);
}

const glyph = (key) => BODY_GLYPHS[key] ?? t(`chart.angleAbbr.${key}`);
const isAngle = (key) => !BODY_GLYPHS[key];
</script>

<template>
    <table class="data">
        <caption class="sr-only">
            {{
                caption
            }}
        </caption>
        <thead>
            <tr>
                <th scope="col">{{ otherName }}</th>
                <th scope="col">{{ t('chart.aspects.aspect') }}</th>
                <th scope="col">{{ clientName }}</th>
                <th scope="col" class="text-right">{{ t('synastry.contacts.orb') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr
                v-for="contact in contacts"
                :key="`${contact.a}-${contact.b}`"
                class="cursor-default!"
                :class="{ 'is-pointed': isPointed(contact) }"
                @pointerenter="enter($event, contact)"
                @pointerleave="leave"
            >
                <th scope="row" class="font-normal whitespace-nowrap">
                    <span
                        class="mr-1.5 inline-block w-4 text-center text-link"
                        :class="isAngle(contact.a) ? 'font-mono text-[10px]' : 'text-base'"
                        aria-hidden="true"
                        >{{ glyph(contact.a) }}</span>{{ labels.point(contact.a) }}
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
                        :class="isAngle(contact.b) ? 'font-mono text-[10px]' : 'text-base'"
                        aria-hidden="true"
                        >{{ glyph(contact.b) }}</span>{{ labels.point(contact.b) }}
                </td>
                <td class="text-right font-mono whitespace-nowrap">{{ formatOrb(contact.orb) }}</td>
            </tr>
        </tbody>
    </table>
</template>
