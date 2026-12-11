<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AspectsTable from '@/components/AspectsTable.vue';
import ChartWheel from '@/components/ChartWheel.vue';
import ChartZoomDialog from '@/components/ChartZoomDialog.vue';
import HouseCuspsTable from '@/components/HouseCuspsTable.vue';
import PositionsTable from '@/components/PositionsTable.vue';
import { useLabels } from '@/composables/useLabels';
import { ASPECT_ORDER } from '@/lib/chart';

/**
 * A natal chart as large as the window allows (docs/spec/11): the wheel and its legend, with the
 * positions, cusps and aspects one under the other beside it, in ChartZoomDialog. NatalChart opens
 * it from the "enlarge" button in the wheel's corner; the appointment detail beside the calendar
 * opens it from "Show chart", having no room for a chart of its own (docs/spec/10).
 * `pointed` is shared with the page's own wheel and tables, so what was pointed at stays marked.
 */
const props = defineProps({
    chart: { type: Object, required: true },
    name: { type: String, default: '' },
});
const emit = defineEmits(['close']);
const pointed = defineModel('pointed', { default: null });

const { t } = useI18n();
const labels = useLabels();
const dialog = ref(null);

const houses = computed(() => props.chart.houses);
const aspectCount = computed(() => props.chart.aspects?.length ?? 0);
const legend = computed(() => {
    const present = new Set((props.chart.aspects ?? []).map((aspect) => aspect.type));

    return ASPECT_ORDER.filter((type) => present.has(type));
});

defineExpose({ open: () => dialog.value?.open(), close: () => dialog.value?.close() });
</script>

<template>
    <ChartZoomDialog
        ref="dialog"
        :title="name ? t('chart.zoom.title', { name }) : t('chart.title')"
        @close="emit('close')"
    >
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
                <PositionsTable :chart="chart" ring="inner" wheel-houses :pointed="pointed" @point="pointed = $event" />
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
</template>
