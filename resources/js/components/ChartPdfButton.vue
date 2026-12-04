<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/AppIcon.vue';
import { downloadFile } from '@/lib/download';
import http from '@/lib/http';
import { featureLock, PLAN_ROUTE } from '@/lib/subscription';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

/**
 * "Download PDF" in the head of a chart, transits or synastry card (Professional, docs/spec/07):
 * the server draws what the card shows — `params` say which house system, moment or person —
 * and the browser saves it under the server's name. A plan without PDFs keeps the button with
 * the lock mark; pressing it says which plan has them and offers Plan & billing to the owner.
 */
const props = defineProps({
    /** The PDF endpoint, e.g. /clients/5/chart/pdf. */
    endpoint: { type: String, required: true },
    params: { type: Object, default: () => ({}) },
    /** What the PDF holds, for the tooltip: natal, transits, synastry or composite. */
    kind: { type: String, required: true },
    disabled: { type: Boolean, default: false },
});

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();

const lock = computed(() => featureLock(auth.workspace?.subscription, 'chart_pdf'));
const busy = ref(false);

async function download() {
    if (lock.value) {
        toast.refusal(
            lock.value === 'readOnly' ? t('subscription.locks.readOnly') : t('subscription.locks.chartPdf'),
            auth.isOwner ? PLAN_ROUTE : null,
        );
        return;
    }

    busy.value = true;
    try {
        await downloadFile(http, props.endpoint, { params: props.params, fallback: 'chart.pdf' });
    } catch (error) {
        // The plan's refusal has its own toast (lib/http); everything else says what went wrong.
        if (!error.subscriptionRefusal) {
            const message = error.response?.data?.message;
            toast.error(
                [422, 503].includes(error.response?.status) && typeof message === 'string'
                    ? message
                    : t('chartPdf.failed'),
            );
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <button
        type="button"
        class="btn btn-sm"
        :disabled="disabled || busy"
        :aria-busy="busy ? 'true' : undefined"
        @click="download"
        v-tip="lock ? t('tips.chartPdf.locked') : t(`tips.chartPdf.${kind}`)"
    >
        <AppIcon :name="lock ? 'locked' : 'download'" />
        {{ busy ? t('chartPdf.preparing') : t('chartPdf.download') }}
    </button>
</template>
