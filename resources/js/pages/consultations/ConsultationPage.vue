<script setup>
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, onBeforeRouteUpdate, RouterLink, useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import AttachmentsPanel from '@/components/AttachmentsPanel.vue';
import BillingBadge from '@/components/BillingBadge.vue';
import ClientPicker from '@/components/ClientPicker.vue';
import ConsultationStatusBadge from '@/components/ConsultationStatusBadge.vue';
import FormField from '@/components/FormField.vue';
import NatalChart from '@/components/NatalChart.vue';
import NotesPanel from '@/components/NotesPanel.vue';
import PlanLockNote from '@/components/PlanLockNote.vue';
import TasksPanel from '@/components/TasksPanel.vue';
import VisibilityBadge from '@/components/VisibilityBadge.vue';
import BillingCard from '@/components/BillingCard.vue';
import { useForm } from '@/composables/useForm';
import { timeZoneOptions, useLabels } from '@/composables/useLabels';
import { useMoney } from '@/composables/useMoney';
import { formatDateTime, localInputNow } from '@/lib/datetime';
import http from '@/lib/http';
import { fromMinorUnits, toMinorUnits } from '@/lib/money';
import { serviceColorClass } from '@/lib/services';
import { featureLock } from '@/lib/subscription';
import { transitsRoute } from '@/lib/transits';
import { useAuthStore } from '@/stores/auth';
import { useReferenceStore } from '@/stores/reference';
import { useToastStore } from '@/stores/toast';

const RichTextEditor = defineAsyncComponent(() => import('@/components/RichTextEditor.vue'));

/**
 * One consultation: the record of a session (docs/spec/02). Internal notes and
 * the summary for the client are separate fields, each with its own editor.
 * Files and the chart snapshot can be attached once the record exists, and
 * the client's transits open at the consultation's time.
 */
const { t, locale } = useI18n();
const labels = useLabels();
const route = useRoute();
const router = useRouter();

// Page-wide tabs (?tab=), the chart beside them. Before the first save only Details exists.
// ?panel= is the address the notes / files / follow-ups switch had for a day; it still works.
const TABS = ['details', 'notes', 'files', 'followUps', 'billing'];
const tab = computed(() => {
    const asked = route.query.tab ?? route.query.panel;
    return id.value && TABS.includes(asked) ? asked : 'details';
});
const tabCounts = ref({ notes: 0, files: 0, followUps: 0 });

function tabQuery(name) {
    const { tab: _tab, panel: _panel, ...rest } = route.query;
    return name === 'details' ? rest : { ...rest, tab: name };
}
const auth = useAuthStore();
const toast = useToastStore();
const money = useMoney();
const reference = useReferenceStore();

const STATUSES = ['draft', 'scheduled', 'completed', 'cancelled', 'no_show'];

const consultation = ref(null);
const client = ref(null);
// The calendar appointment a new consultation is recorded from.
const appointment = ref(null);
const notFound = ref(false);
const loaded = ref(false);
const methods = ref([]);
const services = ref([]);
const showAllMethods = ref(false);
const chartBusy = ref(false);
// A chart snapshot comes with a paid plan (B1): not in the trial, not while read-only.
const chartLock = computed(() => featureLock(auth.workspace?.subscription, 'chart_snapshot'));

// Most consultations are recorded after they happened, so a new one starts as completed, now.
const blank = () => ({
    service_id: null,
    title: '',
    status: 'completed',
    starts_at: '',
    timezone: '',
    duration_minutes: null,
    topics: '',
    internal_notes: '',
    client_summary: '',
    next_steps: '',
    method_ids: [],
    // The fee as typed ("120.50"), its currency, and "no charge" (a fee of 0).
    fee_amount: '',
    fee_currency: auth.workspace?.default_currency ?? 'EUR',
    no_charge: false,
});
const form = useForm(blank());
const feeError = ref(null);

// Active services, plus an inactive one the consultation already has.
const serviceOptions = computed(() =>
    services.value.filter((service) => service.is_active || service.id === form.data.service_id),
);
const selectedService = computed(() => services.value.find((service) => service.id === form.data.service_id) ?? null);

// Unsaved changes are compared against the last saved state.
const saved = ref('');
const snapshot = () => JSON.stringify(form.data);
const dirty = computed(() => loaded.value && snapshot() !== saved.value);

const id = computed(() => consultation.value?.id ?? null);
const zones = computed(() => timeZoneOptions(form.data.timezone));
const visibleMethods = computed(() =>
    methods.value.filter(
        (method) => showAllMethods.value || method.selected || form.data.method_ids.includes(method.id),
    ),
);

function fill(data) {
    consultation.value = data;
    client.value = data.client;
    form.reset({
        service_id: data.service_id ?? null,
        title: data.title ?? '',
        status: data.status,
        starts_at: data.starts_at_local ?? '',
        timezone: data.timezone ?? auth.user?.timezone ?? 'UTC',
        duration_minutes: data.duration_minutes,
        topics: data.topics ?? '',
        internal_notes: data.internal_notes ?? '',
        client_summary: data.client_summary ?? '',
        next_steps: data.next_steps ?? '',
        method_ids: (data.methods ?? []).map((method) => method.id),
        fee_amount: data.fee?.amount ? fromMinorUnits(data.fee.amount, money.decimals(data.fee.currency)) : '',
        fee_currency: data.fee?.currency ?? auth.workspace?.default_currency ?? 'EUR',
        no_charge: data.fee?.amount === 0,
    });
    feeError.value = null;
    saved.value = snapshot();
}

// The fee as the API takes it: money, 0 for no charge, null when left empty; NaN when it is not an amount.
function feePayload(data) {
    if (data.no_charge) return { amount: 0, currency: data.fee_currency };

    const amount = toMinorUnits(data.fee_amount, money.decimals(data.fee_currency));
    if (amount === null) return null;

    return Number.isNaN(amount) ? NaN : { amount, currency: data.fee_currency };
}

// Payments recorded or removed on the billing card: the billing figures change, the form stays as it is.
async function reloadBilling() {
    const { data } = await http.get(`/consultations/${id.value}`);
    consultation.value = { ...consultation.value, billing: data.data.billing, payments: data.data.payments };
}

async function load(consultationId) {
    loaded.value = false;
    notFound.value = false;

    if (consultationId) {
        appointment.value = null;
        try {
            const { data } = await http.get(`/consultations/${consultationId}`);
            fill(data.data);
        } catch (error) {
            if (error.response?.status === 404) notFound.value = true;
            else throw error;
        }
    } else {
        consultation.value = null;
        client.value = null;
        appointment.value = null;
        const zone = auth.user?.timezone ?? 'UTC';
        form.reset({ ...blank(), timezone: zone, starts_at: localInputNow(zone) });

        if (route.query.appointment) {
            await fromAppointment(route.query.appointment);
        } else if (route.query.client) {
            const { data } = await http.get(`/clients/${route.query.client}`);
            selectClient(data.data);
        }
        saved.value = snapshot();
    }

    loaded.value = true;
}

onMounted(async () => {
    // Reference data first: the fee is shown with its currency's decimals.
    const [methodResponse, serviceResponse] = await Promise.all([
        http.get('/astrology-methods'),
        http.get('/services'),
        reference.load(),
    ]);
    methods.value = methodResponse.data.data;
    services.value = serviceResponse.data.data;
    await load(route.params.id);
});

// Following a link from one consultation to another reuses this page.
watch(
    () => route.params.id,
    (next) => {
        if (String(next ?? '') !== String(id.value ?? '')) load(next);
    },
);

function selectClient(chosen) {
    client.value = { id: chosen.id, full_name: chosen.full_name };
    // A new consultation starts with the client's default method, if one is set.
    form.data.method_ids = (chosen.methods ?? []).filter((method) => method.is_default).map((method) => method.id);
}

// "Record consultation" from the calendar: the client, service and time come from the appointment.
async function fromAppointment(appointmentId) {
    const { data: booked } = await http.get(`/appointments/${appointmentId}`);
    const { data: owner } = await http.get(`/clients/${booked.data.client.id}`);

    appointment.value = booked.data;
    selectClient(owner.data);
    Object.assign(form.data, {
        status: 'completed',
        service_id: booked.data.service_id,
        starts_at: booked.data.starts_at_local,
        timezone: booked.data.timezone,
        duration_minutes: booked.data.duration_minutes,
    });
}

// On a new consultation the service fills in what is still empty: its length and its methods.
watch(
    () => form.data.service_id,
    (next, previousId) => chooseService(previousId),
);

function chooseService(previousId) {
    if (id.value || !selectedService.value) return;

    const previous = services.value.find((service) => service.id === previousId);
    if (!form.data.duration_minutes || form.data.duration_minutes === previous?.duration_minutes) {
        form.data.duration_minutes = selectedService.value.duration_minutes;
    }
    // The fee follows the service, unless it was typed in.
    const price = selectedService.value.price;
    const previousFee = previous?.price
        ? fromMinorUnits(previous.price.amount, money.decimals(previous.price.currency))
        : '';
    if (price && !form.data.no_charge && (!form.data.fee_amount || form.data.fee_amount === previousFee)) {
        form.data.fee_amount = fromMinorUnits(price.amount, money.decimals(price.currency));
        form.data.fee_currency = price.currency;
    }
    if (!form.data.method_ids.length) {
        form.data.method_ids = (selectedService.value.methods ?? []).map((method) => method.id);
    }
}

function toggleMethod(methodId, checked) {
    form.data.method_ids = checked
        ? [...form.data.method_ids, methodId]
        : form.data.method_ids.filter((existing) => existing !== methodId);
}

async function save() {
    const creating = !id.value;
    const fee = feePayload(form.data);
    feeError.value = Number.isNaN(fee) ? t('consultations.form.feeInvalid') : null;
    if (feeError.value) return;

    try {
        const response = await form.submit((data) => {
            const payload = {
                ...data,
                fee,
                duration_minutes: data.duration_minutes || null,
                starts_at: data.starts_at || null,
            };
            // The fee travels as money; its form fields stay here.
            for (const field of ['fee_amount', 'fee_currency', 'no_charge']) delete payload[field];

            return creating
                ? http.post('/consultations', {
                      ...payload,
                      client_id: client.value?.id ?? null,
                      appointment_id: appointment.value?.id ?? null,
                  })
                : http.patch(`/consultations/${id.value}`, payload);
        });

        fill(response.data.data);
        toast.success(creating ? t('consultations.created') : t('consultations.saved'));

        if (creating) {
            router.replace({ name: 'consultations.show', params: { id: response.data.data.id } });
        }
    } catch {
        // Field errors are shown next to the fields; other failures as a toast.
    }
}

async function remove() {
    if (!window.confirm(t('consultations.confirmDelete'))) return;

    await http.delete(`/consultations/${id.value}`);
    saved.value = snapshot();
    toast.success(t('consultations.deleted'));
    router.push({ name: 'clients.show', params: { id: client.value.id }, query: { tab: 'consultations' } });
}

async function attachChart() {
    chartBusy.value = true;
    try {
        const { data } = await http.post(`/consultations/${id.value}/chart`);
        consultation.value = { ...consultation.value, chart: data.data.chart, has_chart: true };
        toast.success(t('consultations.chart.attached'));
    } catch (error) {
        if (error.subscriptionRefusal) return;
        const status = error.response?.status;
        toast.error(
            status === 422
                ? t('consultations.chart.incomplete')
                : status === 503
                  ? t('chart.unavailable')
                  : t('errors.generic'),
        );
    } finally {
        chartBusy.value = false;
    }
}

async function detachChart() {
    chartBusy.value = true;
    try {
        await http.delete(`/consultations/${id.value}/chart`);
        consultation.value = { ...consultation.value, chart: null, has_chart: false };
        toast.success(t('consultations.chart.detached'));
    } finally {
        chartBusy.value = false;
    }
}

// Long notes are expensive to lose: warn before leaving with unsaved changes,
// also when a link leads straight to another consultation.
const confirmLeaving = () => {
    if (dirty.value && !window.confirm(t('consultations.unsaved'))) return false;
};
onBeforeRouteLeave(confirmLeaving);
// Switching the notes / files / follow-ups tab changes only the query: no warning for that.
onBeforeRouteUpdate((to, from) => (to.params.id === from.params.id ? undefined : confirmLeaving()));

function warnBeforeUnload(event) {
    if (dirty.value) event.preventDefault();
}
onMounted(() => window.addEventListener('beforeunload', warnBeforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', warnBeforeUnload));

const heading = computed(() =>
    id.value
        ? form.data.title || selectedService.value?.name || consultation.value?.title || t('consultations.untitled')
        : t('consultations.form.newTitle'),
);
const when = computed(() =>
    consultation.value?.starts_at
        ? formatDateTime(consultation.value.starts_at, locale.value, auth.user?.timezone)
        : '',
);
const otherZone = computed(() => {
    const entered = consultation.value;
    if (!entered?.starts_at || !entered.timezone || entered.timezone === auth.user?.timezone) return null;

    return t('consultations.otherZone', {
        zone: entered.timezone,
        time: formatDateTime(entered.starts_at, locale.value, entered.timezone),
    });
});
</script>

<template>
    <p v-if="notFound" class="text-ink-3">{{ t('notFound.title') }}</p>

    <template v-else-if="loaded">
        <div class="page-head flex flex-wrap items-start gap-4">
            <div class="min-w-0">
                <!-- Where this consultation sits: Clients › the client › their consultations, so the
                     way back to the client's list is one click from wherever it was opened. -->
                <nav v-if="client && id" class="eyebrow crumbs" :aria-label="t('common.breadcrumb')">
                    <RouterLink :to="{ name: 'clients.index' }">{{ t('clients.title') }}</RouterLink>
                    <span class="sep" aria-hidden="true">›</span>
                    <RouterLink :to="{ name: 'clients.show', params: { id: client.id } }">{{
                        client.full_name
                    }}</RouterLink>
                    <span class="sep" aria-hidden="true">›</span>
                    <RouterLink
                        :to="{ name: 'clients.show', params: { id: client.id }, query: { tab: 'consultations' } }"
                        >{{ t('consultations.title') }}</RouterLink
                    >
                    <template v-if="when"> · {{ when }}</template>
                </nav>
                <div v-else class="eyebrow">
                    <RouterLink :to="{ name: 'consultations.index' }" class="text-ink-4 hover:underline">{{
                        t('consultations.title')
                    }}</RouterLink>
                    <template v-if="when"> · {{ when }}</template>
                </div>
                <h1 class="truncate">{{ heading }}</h1>
                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                    <RouterLink
                        v-if="client && id"
                        :to="{ name: 'clients.show', params: { id: client.id } }"
                        class="font-medium hover:underline"
                        >{{ client.full_name }}</RouterLink
                    >
                    <template v-if="id">
                        <ConsultationStatusBadge :status="consultation.status" />
                        <span v-if="consultation.service" class="tag inline-flex items-center gap-1.5">
                            <span
                                class="inline-block size-2 rounded-sm"
                                :class="serviceColorClass(consultation.service.color)"
                                aria-hidden="true"
                            />{{ consultation.service.name }}
                        </span>
                        <span v-for="method in consultation.methods" :key="method.id" class="method-pill">{{
                            labels.method(method)
                        }}</span>
                    </template>
                </div>
                <div v-if="otherZone" class="mt-1 text-xs text-ink-3">{{ otherZone }}</div>
                <div v-if="consultation?.appointment || appointment" class="mt-1 text-xs">
                    <RouterLink
                        :to="{
                            name: 'calendar',
                            query: { appointment: (consultation?.appointment ?? appointment).id },
                        }"
                        class="hover:underline"
                        >{{
                            t('consultations.fromAppointment', {
                                date: formatDateTime(
                                    (consultation?.appointment ?? appointment).starts_at,
                                    locale,
                                    auth.user?.timezone,
                                ),
                            })
                        }}</RouterLink
                    >
                </div>
            </div>
        </div>

        <!-- Page-wide tabs, as on the client profile; the choice is kept in ?tab=. Until the
             consultation is saved only Details opens. Every tab stays mounted, so the form keeps
             its unsaved changes and a half-written note survives a switch. -->
        <nav class="tabs" :aria-label="heading">
            <template v-for="name in TABS" :key="name">
                <RouterLink
                    v-if="id || name === 'details'"
                    :to="{ query: tabQuery(name) }"
                    :aria-current="tab === name ? 'page' : undefined"
                    replace
                >
                    {{ t(`consultations.tabs.${name}`) }}
                    <span v-if="name === 'details' && dirty" class="unsaved-dot">
                        <span class="sr-only">{{ t('consultations.tabs.unsaved') }}</span>
                    </span>
                    <span v-if="tabCounts[name]" class="count">{{ tabCounts[name] }}</span>
                    <BillingBadge v-if="name === 'billing'" :status="consultation?.billing?.status" class="ml-1.5" />
                </RouterLink>
                <span v-else class="tab-off" aria-disabled="true" v-tip="t('tips.consultations.saveFirst')">{{
                    t(`consultations.tabs.${name}`)
                }}</span>
            </template>
        </nav>

        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
            <div class="min-w-0">
                <form v-show="tab === 'details'" class="space-y-4" novalidate @submit.prevent="save">
                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('consultations.form.details') }}</h2>
                        </div>
                        <div class="card-body">
                            <FormField
                                v-if="!id"
                                v-slot="{ id: fieldId, aria }"
                                :label="t('consultations.form.client')"
                                :error="form.errors.value.client_id"
                            >
                                <ClientPicker
                                    :input-id="fieldId"
                                    :aria="aria"
                                    :selected="client?.full_name"
                                    @select="selectClient"
                                />
                                <p v-if="client" class="mt-1.5 text-xs text-ink-3">✓ {{ client.full_name }}</p>
                            </FormField>
                            <div class="row">
                                <FormField
                                    v-slot="{ id: fieldId, aria }"
                                    :label="t('consultations.form.service')"
                                    :error="form.errors.value.service_id"
                                >
                                    <select :id="fieldId" v-model="form.data.service_id" v-bind="aria" class="input">
                                        <option :value="null">{{ t('consultations.form.noService') }}</option>
                                        <option v-for="service in serviceOptions" :key="service.id" :value="service.id">
                                            {{
                                                service.is_active
                                                    ? service.name
                                                    : t('consultations.form.inactiveService', { name: service.name })
                                            }}
                                        </option>
                                    </select>
                                </FormField>
                                <FormField
                                    v-slot="{ id: fieldId, aria }"
                                    :label="t('consultations.form.title')"
                                    :error="form.errors.value.title"
                                >
                                    <input
                                        :id="fieldId"
                                        v-model="form.data.title"
                                        v-bind="aria"
                                        class="input"
                                        :placeholder="
                                            form.data.service_id
                                                ? t('consultations.form.titleWithService')
                                                : t('consultations.form.titlePlaceholder')
                                        "
                                        autocomplete="off"
                                    />
                                </FormField>
                                <FormField
                                    v-slot="{ id: fieldId, aria }"
                                    :label="t('consultations.form.status')"
                                    :error="form.errors.value.status"
                                >
                                    <select :id="fieldId" v-model="form.data.status" v-bind="aria" class="input">
                                        <option v-for="status in STATUSES" :key="status" :value="status">
                                            {{ t(`consultationStatuses.${status}`) }}
                                        </option>
                                    </select>
                                </FormField>
                            </div>
                            <div class="row">
                                <FormField
                                    v-slot="{ id: fieldId, aria }"
                                    :label="t('consultations.form.startsAt')"
                                    :error="form.errors.value.starts_at"
                                >
                                    <input
                                        :id="fieldId"
                                        v-model="form.data.starts_at"
                                        v-bind="aria"
                                        class="input"
                                        type="datetime-local"
                                    />
                                </FormField>
                                <FormField
                                    v-slot="{ id: fieldId, aria }"
                                    :label="t('consultations.form.timezone')"
                                    :error="form.errors.value.timezone"
                                    :hint="t('consultations.form.timezoneHint')"
                                >
                                    <select :id="fieldId" v-model="form.data.timezone" v-bind="aria" class="input">
                                        <option v-for="zone in zones" :key="zone" :value="zone">{{ zone }}</option>
                                    </select>
                                </FormField>
                                <FormField
                                    v-slot="{ id: fieldId, aria }"
                                    :label="t('consultations.form.duration')"
                                    :error="form.errors.value.duration_minutes"
                                >
                                    <input
                                        :id="fieldId"
                                        v-model.number="form.data.duration_minutes"
                                        v-bind="aria"
                                        class="input"
                                        type="number"
                                        min="1"
                                        max="1440"
                                        step="5"
                                    />
                                </FormField>
                            </div>

                            <div class="row items-start">
                                <FormField
                                    v-slot="{ id: fieldId, aria }"
                                    :label="t('consultations.form.fee')"
                                    :error="feeError || form.errors.value['fee.amount'] || form.errors.value.fee"
                                    :hint="t('consultations.form.feeHint')"
                                >
                                    <input
                                        :id="fieldId"
                                        v-model="form.data.fee_amount"
                                        v-bind="aria"
                                        class="input font-mono"
                                        inputmode="decimal"
                                        autocomplete="off"
                                        :disabled="form.data.no_charge"
                                    />
                                </FormField>
                                <FormField
                                    v-slot="{ id: fieldId, aria }"
                                    :label="t('consultations.form.feeCurrency')"
                                    :error="form.errors.value['fee.currency']"
                                >
                                    <select :id="fieldId" v-model="form.data.fee_currency" v-bind="aria" class="input">
                                        <option
                                            v-for="code in reference.data?.currencies ?? [form.data.fee_currency]"
                                            :key="code"
                                            :value="code"
                                        >
                                            {{ code }}
                                        </option>
                                    </select>
                                </FormField>
                                <div class="field">
                                    <span class="label" aria-hidden="true">&nbsp;</span>
                                    <label class="flex h-10 items-center gap-2 text-sm">
                                        <input v-model="form.data.no_charge" type="checkbox" />
                                        {{ t('consultations.form.noCharge') }}
                                    </label>
                                </div>
                            </div>

                            <div class="field">
                                <span class="label">{{ t('consultations.form.methods') }}</span>
                                <div class="flex flex-wrap items-center gap-2">
                                    <label
                                        v-for="method in visibleMethods"
                                        :key="method.id"
                                        class="flex items-center gap-1.5 rounded-sm border border-line px-2 py-1 text-xs"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="form.data.method_ids.includes(method.id)"
                                            @change="toggleMethod(method.id, $event.target.checked)"
                                        />
                                        {{ labels.method(method) }}
                                    </label>
                                    <button
                                        v-if="!showAllMethods"
                                        type="button"
                                        class="btn btn-ghost btn-sm"
                                        @click="showAllMethods = true"
                                        v-tip="t('tips.clients.form.showAllMethods')"
                                    >
                                        <AppIcon name="more" />
                                        {{ t('clients.form.showAllMethods') }}
                                    </button>
                                </div>
                            </div>

                            <FormField
                                v-slot="{ id: fieldId, aria }"
                                :label="t('consultations.form.topics')"
                                :error="form.errors.value.topics"
                            >
                                <textarea
                                    :id="fieldId"
                                    v-model="form.data.topics"
                                    v-bind="aria"
                                    class="input min-h-20"
                                    :placeholder="t('consultations.form.topicsPlaceholder')"
                                />
                            </FormField>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('consultations.form.internalNotes') }}</h2>
                            <span class="right"><VisibilityBadge visibility="private" /></span>
                        </div>
                        <div class="card-body space-y-3">
                            <RichTextEditor
                                v-model="form.data.internal_notes"
                                :label="t('consultations.form.internalNotes')"
                                :invalid="Boolean(form.errors.value.internal_notes)"
                                height="160px"
                            />
                            <div class="notice n-neutral">
                                <span aria-hidden="true">⚿</span>
                                <div>{{ t('consultations.form.internalNotesHint') }}</div>
                            </div>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('consultations.form.clientSummary') }}</h2>
                            <span class="right"><VisibilityBadge visibility="shared_with_client" /></span>
                        </div>
                        <div class="card-body space-y-2">
                            <RichTextEditor
                                v-model="form.data.client_summary"
                                :label="t('consultations.form.clientSummary')"
                                :invalid="Boolean(form.errors.value.client_summary)"
                                height="130px"
                            />
                            <p class="text-xs text-ink-3">{{ t('consultations.form.clientSummaryHint') }}</p>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('consultations.form.nextSteps') }}</h2>
                        </div>
                        <div class="card-body">
                            <RichTextEditor
                                v-model="form.data.next_steps"
                                :label="t('consultations.form.nextSteps')"
                                :invalid="Boolean(form.errors.value.next_steps)"
                            />
                        </div>
                    </section>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            class="btn btn-primary"
                            :disabled="form.processing.value"
                            v-tip="id ? t('tips.consultations.form.save') : t('tips.consultations.form.create')"
                        >
                            <AppIcon name="save" />
                            {{ id ? t('consultations.form.save') : t('consultations.form.create') }}
                        </button>
                    </div>
                </form>

                <template v-if="id">
                    <NotesPanel
                        v-show="tab === 'notes'"
                        :client-id="client.id"
                        :consultation-id="id"
                        compact
                        @count="tabCounts.notes = $event"
                    />
                    <section v-show="tab === 'files'" class="card">
                        <div class="card-head">
                            <h2>{{ t('consultations.attachments') }}</h2>
                        </div>
                        <div class="card-body">
                            <AttachmentsPanel :consultation-id="id" @count="tabCounts.files = $event" />
                        </div>
                    </section>
                    <TasksPanel
                        v-show="tab === 'followUps'"
                        :client="client"
                        :consultation="{ id, title: heading }"
                        @count="tabCounts.followUps = $event"
                    />
                    <BillingCard v-show="tab === 'billing'" :consultation="consultation" @changed="reloadBilling" />
                </template>
            </div>

            <!-- The chart stays in view whichever tab is open. -->
            <div class="space-y-4">
                <p v-if="!id" class="notice n-info">{{ t('consultations.saveFirst') }}</p>
                <section v-else class="card">
                    <div class="card-head">
                        <h2>{{ t('consultations.chart.title') }}</h2>
                        <span v-if="consultation.chart" class="right font-mono">{{
                            t('consultations.snapshot').toLowerCase()
                        }}</span>
                    </div>
                    <div class="card-body space-y-3">
                        <template v-if="consultation.chart">
                            <NatalChart :chart="consultation.chart" :name="client?.full_name" compact sticky />
                            <p class="text-xs text-ink-3">{{ t('consultations.chart.snapshotNote') }}</p>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="btn btn-sm"
                                    :disabled="chartBusy || Boolean(chartLock)"
                                    @click="attachChart"
                                    v-tip="
                                        chartLock === 'readOnly'
                                            ? t('tips.subscription.readOnly')
                                            : chartLock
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
                                    :disabled="chartBusy"
                                    @click="detachChart"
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
                                :disabled="chartBusy || Boolean(chartLock)"
                                @click="attachChart"
                                v-tip="
                                    chartLock === 'readOnly'
                                        ? t('tips.subscription.readOnly')
                                        : chartLock
                                          ? t('tips.consultations.chart.locked')
                                          : t('tips.consultations.chart.attach')
                                "
                            >
                                <AppIcon name="attach" />
                                {{ t('consultations.chart.attach') }}
                            </button>
                        </div>
                        <PlanLockNote
                            v-if="chartLock"
                            :reason="chartLock"
                            :message="t('subscription.locks.chartSnapshot')"
                        />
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

                <!-- Deleting the consultation: under the chart, red, with what it removes. -->
                <section v-if="id" class="card">
                    <div class="card-body manage-actions">
                        <div>
                            <button
                                type="button"
                                class="btn btn-sm btn-danger"
                                @click="remove"
                                v-tip="t('tips.consultations.form.delete')"
                            >
                                <AppIcon name="delete" />
                                {{ t('consultations.form.delete') }}
                            </button>
                            <p>{{ t('consultations.form.deleteHint') }}</p>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </template>

    <p v-else class="text-ink-3">{{ t('common.loading') }}</p>
</template>
