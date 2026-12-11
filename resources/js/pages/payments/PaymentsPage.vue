<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import BillingBadge from '@/components/BillingBadge.vue';
import ConsultationStatusBadge from '@/components/ConsultationStatusBadge.vue';
import PaymentsTable from '@/components/PaymentsTable.vue';
import { useMoney } from '@/composables/useMoney';
import { todayIn } from '@/lib/calendar';
import { formatDateTime } from '@/lib/datetime';
import { downloadFile } from '@/lib/download';
import http from '@/lib/http';
import { PAYMENT_METHODS, PERIODS, paymentFilters } from '@/lib/payments';
import { useAuthStore } from '@/stores/auth';
import { useReferenceStore } from '@/stores/reference';
import { useToastStore } from '@/stores/toast';

/**
 * What clients paid the practice (docs/spec/02, "Plaćanja"): this month, last
 * month, this year and what is still owed; the payments with filters, totals
 * and a CSV export; and the consultations waiting on payment. The tab lives
 * in the URL (`?view=waiting`), so the dashboard can link to it. Recording and
 * editing a payment open a page of their own (PaymentFormPage).
 */
const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const money = useMoney();
const auth = useAuthStore();
const reference = useReferenceStore();
const toast = useToastStore();

const today = todayIn(auth.user?.timezone ?? 'UTC');
const view = computed(() => (route.query.view === 'waiting' ? 'waiting' : 'received'));

const summary = ref(null);
const payments = ref([]);
const meta = ref(null);
const totals = ref([]);
const waiting = ref(null);
const loading = ref(true);
const busyId = ref(null);
const exporting = ref(false);

// One client's payments (from their profile): all of them, not just this month's.
const clientId = computed(() => Number(route.query.client) || null);
const clientName = ref('');
const filters = ref({ period: clientId.value ? 'all' : 'this_month', method: '', kind: '', search: '' });
const params = computed(() => paymentFilters({ ...filters.value, today, clientId: clientId.value }));

async function loadSummary() {
    const { data } = await http.get('/payments/summary');
    summary.value = data.data;
}

async function loadPayments(page = 1) {
    loading.value = true;
    try {
        const { data } = await http.get('/payments', { params: { ...params.value, page } });
        payments.value = page === 1 ? data.data : [...payments.value, ...data.data];
        meta.value = data.meta;
        totals.value = data.totals;
    } finally {
        loading.value = false;
    }
}

async function loadWaiting() {
    const { data } = await http.get('/consultations', {
        params: { billing: 'owed', sort: 'starts_at', per_page: 100 },
    });
    waiting.value = data.data;
}

function load() {
    return Promise.all([loadSummary(), view.value === 'waiting' ? loadWaiting() : loadPayments()]);
}

async function loadClientName() {
    clientName.value = '';
    if (!clientId.value) return;
    const { data } = await http.get(`/clients/${clientId.value}`);
    clientName.value = data.data.full_name;
}

onMounted(() => {
    reference.load();
    load();
    loadClientName();
});
watch(clientId, () => {
    loadClientName();
    loadPayments();
});
watch(view, () => (view.value === 'waiting' ? loadWaiting() : loadPayments()));

let searchTimer = null;
watch(
    () => [filters.value.period, filters.value.method, filters.value.kind],
    () => loadPayments(),
);
watch(
    () => filters.value.search,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => loadPayments(), 300);
    },
);

function clearClient() {
    router.replace({ query: { ...route.query, client: undefined } });
}

function setView(next) {
    router.replace({ query: { ...route.query, view: next === 'received' ? undefined : next } });
}

async function remove(payment) {
    if (!window.confirm(t('payments.confirmDelete'))) return;

    busyId.value = payment.id;
    try {
        await http.delete(`/payments/${payment.id}`);
        toast.success(t('payments.deleted'));
        await load();
    } catch {
        toast.error(t('errors.generic'));
    } finally {
        busyId.value = null;
    }
}

// The filtered list as a file; fetched with the session like any other request.
async function exportCsv() {
    exporting.value = true;
    try {
        await downloadFile(http, '/payments/export', { params: params.value, fallback: 'payments.csv' });
    } catch {
        toast.error(t('errors.generic'));
    } finally {
        exporting.value = false;
    }
}

const monthName = (key) =>
    new Intl.DateTimeFormat(locale.value, { month: 'long', timeZone: 'UTC' }).format(new Date(`${key}T00:00:00Z`));

const stats = computed(() => {
    const data = summary.value;
    if (!data) return [];

    return [
        { key: 'thisMonth', label: monthName(data.this_month.from), value: data.this_month.received },
        { key: 'lastMonth', label: monthName(data.last_month.from), value: data.last_month.received },
        { key: 'thisYear', label: data.this_year.from.slice(0, 4), value: data.this_year.received },
    ];
});

const held = (consultation) =>
    consultation.starts_at
        ? formatDateTime(consultation.starts_at, locale.value, auth.user?.timezone, { dateStyle: 'medium' })
        : '—';
</script>

<template>
    <div class="page-head flex flex-wrap items-end gap-4">
        <div class="min-w-0">
            <div class="eyebrow">{{ t('payments.eyebrow') }}</div>
            <h1>{{ t('payments.title') }}</h1>
            <div class="sub">{{ t('payments.sub') }}</div>
        </div>
        <div class="ml-auto flex flex-wrap gap-2">
            <button
                v-if="view === 'received'"
                type="button"
                class="btn"
                :disabled="exporting || !payments.length"
                v-tip="t('payments.csvHint')"
                @click="exportCsv"
            >
                <AppIcon name="export" />
                {{ t('payments.export') }}
            </button>
            <!-- Recording is a page of its own; for the client the list is filtered to, if any -->
            <RouterLink
                :to="{ name: 'payments.create', query: clientId ? { client: clientId } : {} }"
                class="btn btn-primary"
                v-tip="t('tips.payments.record')"
            >
                <AppIcon name="payment" />{{ t('payments.record') }}
            </RouterLink>
        </div>
    </div>

    <!-- One strip of figures, as on the dashboard and a client's profile -->
    <div class="stat-strip stat-strip-4 mb-4">
        <div v-for="stat in stats" :key="stat.key" class="card stat">
            <div class="k">{{ stat.label }}</div>
            <div class="v text-xl!">
                <span v-for="total in stat.value" :key="total.currency" class="block">{{ money.format(total) }}</span>
                <span v-if="!stat.value.length">—</span>
            </div>
            <div class="d">{{ t('payments.stats.received') }}</div>
        </div>
        <a
            v-if="summary"
            href="#"
            class="card stat block"
            @click.prevent="setView('waiting')"
            v-tip="t('tips.payments.outstanding')"
        >
            <AppIcon name="open" class="stat-go" />
            <div class="k">{{ t('payments.stats.outstanding') }}</div>
            <div class="v text-xl!">
                <span v-for="total in summary.outstanding.total" :key="total.currency" class="block">{{
                    money.format(total)
                }}</span>
                <span v-if="!summary.outstanding.total.length">—</span>
            </div>
            <div class="d">
                {{ t('payments.stats.owed', { count: summary.outstanding.count }, summary.outstanding.count) }}
            </div>
        </a>
    </div>

    <nav class="tabs" :aria-label="t('payments.title')">
        <a
            v-for="name in ['received', 'waiting']"
            :key="name"
            href="#"
            :aria-current="view === name ? 'page' : undefined"
            @click.prevent="setView(name)"
        >
            {{ t(`payments.tabs.${name}`) }}
            <span v-if="name === 'waiting' && summary?.outstanding.count" class="count">{{
                summary.outstanding.count
            }}</span>
        </a>
    </nav>

    <div>
        <!-- Received -->
        <section v-if="view === 'received'" class="card min-w-0">
            <!-- One row as on the clients list: each field says what it holds, its name is for screen readers -->
            <div class="filters flex flex-wrap items-center gap-2 border-b border-line-soft p-3">
                <label>
                    <span class="sr-only">{{ t('payments.filters.period') }}</span>
                    <select v-model="filters.period" class="input w-auto">
                        <option v-for="period in PERIODS" :key="period" :value="period">
                            {{ t(`payments.periods.${period}`) }}
                        </option>
                    </select>
                </label>
                <label>
                    <span class="sr-only">{{ t('payments.filters.method') }}</span>
                    <select v-model="filters.method" class="input w-auto">
                        <option value="">{{ t('payments.filters.anyMethod') }}</option>
                        <option v-for="method in PAYMENT_METHODS" :key="method" :value="method">
                            {{ t(`payments.methods.${method}`) }}
                        </option>
                    </select>
                </label>
                <label>
                    <span class="sr-only">{{ t('payments.filters.kind') }}</span>
                    <select v-model="filters.kind" class="input w-auto">
                        <option value="">{{ t('payments.filters.anyKind') }}</option>
                        <option value="payment">{{ t('payments.kinds.payment') }}</option>
                        <option value="refund">{{ t('payments.kinds.refund') }}</option>
                    </select>
                </label>
                <span v-if="clientId && clientName" class="tag inline-flex items-center gap-1.5">
                    {{ clientName }}
                    <button
                        type="button"
                        :aria-label="t('common.close')"
                        @click="clearClient"
                        v-tip="t('tips.common.close')"
                    >
                        <AppIcon name="close" />
                    </button>
                </span>
                <label class="max-w-xs min-w-48 flex-1">
                    <span class="sr-only">{{ t('payments.filters.search') }}</span>
                    <input
                        v-model="filters.search"
                        type="search"
                        class="input"
                        :placeholder="t('payments.filters.searchPlaceholder')"
                    />
                </label>
            </div>

            <div v-if="payments.length" class="overflow-x-auto">
                <PaymentsTable
                    :payments="payments"
                    :totals="totals"
                    :busy-id="busyId"
                    @edit="router.push({ name: 'payments.edit', params: { id: $event.id } })"
                    @remove="remove"
                />
            </div>
            <p v-else-if="!loading" class="empty">
                {{
                    filters.period === 'all' && !filters.method && !filters.kind && !filters.search
                        ? t('payments.empty')
                        : t('payments.emptyFiltered')
                }}
            </p>
            <p v-else class="p-6 text-ink-3" role="status">{{ t('common.loading') }}</p>

            <div v-if="meta && meta.current_page < meta.last_page" class="border-t border-line-soft p-3">
                <button
                    type="button"
                    class="btn btn-sm"
                    :disabled="loading"
                    @click="loadPayments(meta.current_page + 1)"
                    v-tip="t('tips.common.more')"
                >
                    <AppIcon name="more" />
                    {{ t('common.more') }}
                </button>
            </div>
        </section>

        <!-- Waiting on payment -->
        <section v-else class="card min-w-0">
            <div class="card-head">
                <h2>{{ t('payments.tabs.waiting') }}</h2>
                <span class="right text-xs text-ink-3">{{ t('payments.waitingHint') }}</span>
            </div>
            <div v-if="waiting?.length" class="overflow-x-auto">
                <table class="data">
                    <caption class="sr-only">
                        {{
                            t('payments.tabs.waiting')
                        }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ t('payments.columns.held') }}</th>
                            <th scope="col">{{ t('payments.columns.client') }}</th>
                            <th scope="col">{{ t('payments.columns.for') }}</th>
                            <th scope="col" class="text-right">{{ t('payments.columns.fee') }}</th>
                            <th scope="col" class="hidden text-right md:table-cell">
                                {{ t('payments.columns.received') }}
                            </th>
                            <th scope="col" class="text-right">{{ t('payments.columns.owes') }}</th>
                            <th scope="col">
                                <span class="sr-only">{{ t('payments.record') }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="consultation in waiting" :key="consultation.id" class="cursor-default!">
                            <td class="font-mono text-xs whitespace-nowrap">{{ held(consultation) }}</td>
                            <td>
                                <RouterLink
                                    :to="{ name: 'clients.show', params: { id: consultation.client.id } }"
                                    class="hover:underline"
                                    >{{ consultation.client.full_name }}</RouterLink
                                >
                            </td>
                            <td>
                                <RouterLink
                                    :to="{ name: 'consultations.show', params: { id: consultation.id } }"
                                    class="hover:underline"
                                    >{{
                                        consultation.title ?? consultation.service?.name ?? t('consultations.untitled')
                                    }}</RouterLink
                                >
                                <div class="mt-0.5 flex flex-wrap gap-1">
                                    <ConsultationStatusBadge
                                        v-if="consultation.status !== 'completed'"
                                        :status="consultation.status"
                                    />
                                    <BillingBadge :status="consultation.billing.status" />
                                </div>
                            </td>
                            <td class="text-right font-mono whitespace-nowrap">{{ money.format(consultation.fee) }}</td>
                            <td class="hidden text-right font-mono whitespace-nowrap md:table-cell">
                                {{ money.format(consultation.billing.paid) || '—' }}
                            </td>
                            <td class="text-right font-mono font-semibold whitespace-nowrap">
                                {{ money.format(consultation.billing.balance) }}
                            </td>
                            <td class="text-right">
                                <RouterLink
                                    :to="{ name: 'payments.create', query: { consultation: consultation.id } }"
                                    class="btn btn-sm"
                                    v-tip="t('tips.payments.record')"
                                >
                                    <AppIcon name="payment" />
                                    {{ t('payments.record') }}
                                </RouterLink>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else-if="waiting" class="empty">{{ t('payments.waitingEmpty') }}</p>
            <p v-else class="p-6 text-ink-3" role="status">{{ t('common.loading') }}</p>
        </section>
    </div>
</template>
