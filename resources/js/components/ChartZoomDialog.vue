<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/AppIcon.vue';

/**
 * A chart's wheel as large as the window allows (docs/spec/11), from the "enlarge" button in
 * the wheel's corner: on a laptop the wheel beside its tables is about 440px, here about 610px,
 * and "Full screen" gives it the whole screen, browser bars too. The parent puts the wheel in the
 * default slot, its legend in #legend and its tables in #side, each a <section> with an <h3>; they
 * render only while the dialog is open. On a wide screen the tables stand beside the wheel, one
 * under the other, and only they scroll; each one's heading stays on top while it is in view. On
 * a narrow screen they go below the wheel and the whole dialog scrolls.
 *
 * A native <dialog> shown with showModal(): focus stays inside and Esc closes it (in full
 * screen, Esc first leaves full screen). The stage inside is what goes full screen, because a
 * dialog element itself may not; the title and legend stay in the corners the round wheel leaves
 * free. Opening focuses the stage itself, so no button's tooltip pops up at once; closing hands
 * focus back to the button that opened it.
 */
defineProps({
    title: { type: String, required: true },
    /** A second, smaller line under the title, such as the moment of the transits. */
    subtitle: { type: String, default: '' },
});

const emit = defineEmits(['close']);

const { t } = useI18n();

const dialog = ref(null);
const stage = ref(null);
const isOpen = ref(false);
const fullScreen = ref(false);
const canFullScreen = typeof document !== 'undefined' && document.fullscreenEnabled === true;
let opener = null;

async function open() {
    opener = document.activeElement;
    isOpen.value = true;
    await nextTick();
    dialog.value.showModal();
}

async function close() {
    if (document.fullscreenElement) await document.exitFullscreen().catch(() => {});
    dialog.value?.close();
}

function closed() {
    isOpen.value = false;
    emit('close');
    opener?.focus?.();
    opener = null;
}

async function toggleFullScreen() {
    if (document.fullscreenElement) {
        await document.exitFullscreen().catch(() => {});
    } else {
        await stage.value?.requestFullscreen?.().catch(() => {});
    }
}

function fullScreenChanged() {
    fullScreen.value = document.fullscreenElement === stage.value && stage.value !== null;
}

onMounted(() => document.addEventListener('fullscreenchange', fullScreenChanged));
onBeforeUnmount(() => document.removeEventListener('fullscreenchange', fullScreenChanged));

defineExpose({ open, close });
</script>

<template>
    <dialog ref="dialog" class="dialog chart-zoom" :aria-label="title" @close="closed">
        <div
            v-if="isOpen"
            ref="stage"
            class="chart-zoom-stage"
            :class="{ 'has-side': $slots.side }"
            tabindex="-1"
            autofocus
        >
            <div class="chart-zoom-title">
                <h2>{{ title }}</h2>
                <p v-if="subtitle" class="font-mono text-xs text-ink-3">{{ subtitle }}</p>
            </div>

            <div class="chart-zoom-actions">
                <button
                    v-if="canFullScreen"
                    type="button"
                    class="btn btn-sm"
                    @click="toggleFullScreen"
                    v-tip="fullScreen ? t('tips.chartZoom.exitFullScreen') : t('tips.chartZoom.fullScreen')"
                >
                    <AppIcon :name="fullScreen ? 'exitFullScreen' : 'fullScreen'" />
                    {{ fullScreen ? t('chart.zoom.exitFullScreen') : t('chart.zoom.fullScreen') }}
                </button>
                <button type="button" class="btn btn-sm" @click="close" v-tip="t('tips.chartZoom.close')">
                    <AppIcon name="close" />{{ t('chart.zoom.close') }}
                </button>
            </div>

            <div class="chart-zoom-wheel"><slot /></div>

            <div v-if="$slots.legend" class="chart-zoom-legend"><slot name="legend" /></div>

            <div v-if="$slots.side" class="chart-zoom-side"><slot name="side" /></div>
        </div>
    </dialog>
</template>
