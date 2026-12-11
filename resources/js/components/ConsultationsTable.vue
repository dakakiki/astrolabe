<script setup>
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import BillingBadge from '@/components/BillingBadge.vue';
import ConsultationStatusBadge from '@/components/ConsultationStatusBadge.vue';
import { useLabels } from '@/composables/useLabels';
import { useMoney } from '@/composables/useMoney';
import { formatDateTime } from '@/lib/datetime';
import { initials } from '@/lib/format';
import { serviceColorClass } from '@/lib/services';
import { useAuthStore } from '@/stores/auth';

defineProps({
    consultations: { type: Array, required: true },
    showClient: { type: Boolean, default: true },
    busy: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const labels = useLabels();
const money = useMoney();
const router = useRouter();
const auth = useAuthStore();

const open = (consultation) => router.push({ name: 'consultations.show', params: { id: consultation.id } });
const date = (consultation) =>
    formatDateTime(consultation.starts_at, locale.value, auth.user?.timezone, { dateStyle: 'medium' });
const time = (consultation) =>
    formatDateTime(consultation.starts_at, locale.value, auth.user?.timezone, { timeStyle: 'short' });

// Two lines per row on a laptop, as the client list: the title, then the length, the service
// (when the title is not the service) and the topics, cut with "…"; the first method with "+N"
// for the others, which their tooltip names.
const details = (consultation) =>
    [
        consultation.duration_minutes ? t('consultations.minutes', { n: consultation.duration_minutes }) : null,
        consultation.title && consultation.service ? consultation.service.name : null,
        consultation.topics,
    ]
        .filter(Boolean)
        .join(' · ');
const methodsOf = (consultation) => (consultation.methods ?? []).map((method) => labels.method(method));
</script>

<template>
    <table class="data" :aria-busy="busy">
        <thead>
            <tr>
                <th>{{ t('consultations.columns.date') }}</th>
                <th v-if="showClient">{{ t('consultations.columns.client') }}</th>
                <th>{{ t('consultations.columns.consultation') }}</th>
                <th>{{ t('consultations.columns.status') }}</th>
                <th>{{ t('consultations.columns.billing') }}</th>
                <th>{{ t('consultations.columns.methods') }}</th>
                <th>{{ t('consultations.columns.chart') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="consultation in consultations" :key="consultation.id" @click="open(consultation)">
                <td class="whitespace-nowrap">
                    <template v-if="consultation.starts_at">
                        <div class="font-mono text-xs">{{ date(consultation) }}</div>
                        <div class="text-xs text-ink-3">{{ time(consultation) }}</div>
                    </template>
                    <span v-else class="text-ink-4">—</span>
                </td>
                <td v-if="showClient">
                    <div v-if="consultation.client" class="person">
                        <span class="ini" aria-hidden="true">{{ initials(consultation.client.full_name) }}</span>
                        <RouterLink
                            :to="{ name: 'clients.show', params: { id: consultation.client.id } }"
                            class="nm block max-w-40 min-w-0 truncate hover:underline"
                            @click.stop
                            >{{ consultation.client.full_name }}</RouterLink
                        >
                    </div>
                </td>
                <!-- Whatever width the other columns leave, at least 12rem; the lines are cut to it -->
                <td class="w-full max-w-0 min-w-48">
                    <div class="truncate">
                        <span
                            v-if="consultation.service"
                            class="mr-1.5 inline-block size-2 rounded-sm"
                            :class="serviceColorClass(consultation.service.color)"
                            :title="consultation.service.name"
                        />
                        <RouterLink
                            :to="{ name: 'consultations.show', params: { id: consultation.id } }"
                            class="font-medium text-ink hover:underline"
                            @click.stop
                            >{{
                                consultation.title || consultation.service?.name || t('consultations.untitled')
                            }}</RouterLink
                        >
                    </div>
                    <div v-if="details(consultation)" class="truncate text-xs text-ink-3">
                        {{ details(consultation) }}
                    </div>
                </td>
                <td><ConsultationStatusBadge :status="consultation.status" /></td>
                <td class="whitespace-nowrap">
                    <BillingBadge :status="consultation.billing?.status" />
                    <div
                        v-if="consultation.billing?.owed"
                        class="mt-0.5 font-mono text-xs text-ink-3"
                        :title="t('billing.balance')"
                    >
                        {{ money.format(consultation.billing.balance) }}
                    </div>
                    <span v-if="!consultation.billing?.status" class="text-ink-4">—</span>
                </td>
                <td class="whitespace-nowrap">
                    <template v-if="consultation.methods?.length">
                        <span class="sr-only">{{ methodsOf(consultation).join(', ') }}</span>
                        <span class="method-pill max-w-40 truncate align-middle" aria-hidden="true">{{
                            methodsOf(consultation)[0]
                        }}</span>
                        <span
                            v-if="consultation.methods.length > 1"
                            class="method-pill ml-1 align-middle"
                            aria-hidden="true"
                            v-tip="methodsOf(consultation).slice(1).join(', ')"
                            >+{{ consultation.methods.length - 1 }}</span
                        >
                    </template>
                </td>
                <td>
                    <span v-if="consultation.has_chart" class="badge b-plain b-info">{{
                        t('consultations.snapshot')
                    }}</span>
                    <span v-else class="text-ink-4">—</span>
                </td>
            </tr>
        </tbody>
    </table>
</template>
