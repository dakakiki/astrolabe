<script setup>
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import PlanLockNote from '@/components/PlanLockNote.vue';
import { transitsRoute } from '@/lib/transits';
import { useAuthStore } from '@/stores/auth';

/**
 * The consultation's chart snapshot (docs/spec/02), on the Chart tab: what the snapshot is, with
 * Replace and Detach, or an empty state with Attach; and the client's transits at the time of the
 * consultation. Beside the wheel when a chart is attached, alone when none is. The page attaches
 * and detaches (`attach`, `detach`); `lock` is why a snapshot cannot be taken (the plan).
 */
defineProps({
    consultation: { type: Object, required: true },
    client: { type: Object, default: null },
    busy: { type: Boolean, default: false },
    lock: { type: String, default: null },
});

const emit = defineEmits(['attach', 'detach']);

const { t } = useI18n();
const auth = useAuthStore();
</script>

<template>
    <section class="card">
        <div class="card-head">
            <h2>{{ t('consultations.chart.title') }}</h2>
            <span v-if="consultation.chart" class="right font-mono text-xs text-ink-3">{{
                t('consultations.snapshot').toLowerCase()
            }}</span>
        </div>
        <div class="card-body space-y-3">
            <template v-if="consultation.chart">
                <p class="text-xs text-ink-3">{{ t('consultations.chart.snapshotNote') }}</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="btn btn-sm"
                        :disabled="busy || Boolean(lock)"
                        @click="emit('attach')"
                        v-tip="
                            lock === 'readOnly'
                                ? t('tips.subscription.readOnly')
                                : lock
                                  ? t('tips.consultations.chart.locked')
                                  : t('tips.consultations.chart.replace')
                        "
                    >
                        <AppIcon name="replace" />
                        {{ t('consultations.chart.replace') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-ghost btn-sm text-danger"
                        :disabled="busy"
                        @click="emit('detach')"
                        v-tip="t('tips.consultations.chart.detach')"
                    >
                        <AppIcon name="unlink" />
                        {{ t('consultations.chart.detach') }}
                    </button>
                </div>
            </template>
            <div v-else class="empty py-4!">
                <div class="e-glyph" aria-hidden="true">◌</div>
                <p class="font-medium text-ink">{{ t('consultations.chart.none') }}</p>
                <p class="mt-1 text-xs">{{ t('consultations.chart.attachHint') }}</p>
                <button
                    type="button"
                    class="btn btn-primary btn-sm mt-3"
                    :disabled="busy || Boolean(lock)"
                    @click="emit('attach')"
                    v-tip="
                        lock === 'readOnly'
                            ? t('tips.subscription.readOnly')
                            : lock
                              ? t('tips.consultations.chart.locked')
                              : t('tips.consultations.chart.attach')
                    "
                >
                    <AppIcon name="attach" />
                    {{ t('consultations.chart.attach') }}
                </button>
            </div>
            <PlanLockNote v-if="lock" :reason="lock" :message="t('subscription.locks.chartSnapshot')" />
            <div v-if="consultation.starts_at && client" class="border-t border-line-soft pt-3">
                <RouterLink
                    :to="transitsRoute(client.id, consultation.starts_at, auth.user?.timezone)"
                    class="btn btn-sm"
                    v-tip="t('tips.transits.onDate')"
                    ><AppIcon name="transits" />{{ t('transits.onDate') }}</RouterLink
                >
            </div>
        </div>
    </section>
</template>
