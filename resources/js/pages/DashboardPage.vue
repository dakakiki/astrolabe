<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import AppointmentStatusBadge from '@/components/calendar/AppointmentStatusBadge.vue';
import ChartWheel from '@/components/ChartWheel.vue';
import TaskList from '@/components/TaskList.vue';
import BillingBadge from '@/components/BillingBadge.vue';
import { useLabels } from '@/composables/useLabels';
import { useMoney } from '@/composables/useMoney';
import { hasMoveRequest, requestsAgenda, wallClock } from '@/lib/calendar';
import { ASPECT_GLYPHS, formatOrb, lineShown } from '@/lib/chart';
import { formatDateTime, isFuture } from '@/lib/datetime';
import { fileKind } from '@/lib/files';
import { formatRelative, initials } from '@/lib/format';
import http from '@/lib/http';
import { serviceColorClass } from '@/lib/services';
import { contactLines, nearestExact, transitsRoute } from '@/lib/transits';
import { BODY_GLYPHS } from '@/lib/zodiac';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

/**
 * The start screen (docs/spec/02, "Dashboard"): the astrologer's day and the
 * week ahead — appointments, tasks that are due, the clients and files worked
 * on lately, clients whose chart cannot be drawn yet, the slow transits on the
 * charts of the clients coming this week, and the money: received this month,
 * outstanding, and the consultations waiting on payment. A new practice sees
 * its setup steps first.
 *
 * Booking requests from the client portal come before everything else that
 * is booked (Phase 9b): each holds its time until it is confirmed or declined,
 * which can be done right here.
 */
const { t, locale } = useI18n();
const labels = useLabels();
const money = useMoney();
const auth = useAuthStore();
const toast = useToastStore();

const board = ref(null);
const failed = ref(false);
const methods = ref(null);
const busyId = ref(null);

const zone = computed(() => auth.user?.timezone ?? 'UTC');

async function load() {
    try {
        const { data } = await http.get('/dashboard');
        board.value = data.data;
        failed.value = false;
    } catch {
        failed.value = true;
    }
}

onMounted(async () => {
    await load();
    // Setup steps are only for a practice without clients yet.
    if (board.value?.counts.clients_total === 0) {
        const { data } = await http.get('/astrology-methods');
        methods.value = data.data.filter((method) => method.selected);
    }
});

const counts = computed(() => board.value?.counts ?? {});
// Booking requests from the portal waiting for an answer (Phase 9b), the soonest first.
const requests = computed(() => board.value?.requests ?? []);
const requested = computed(() => counts.value.appointments_requested ?? requests.value.length);
const firstName = computed(() => auth.user?.name.split(/\s+/)[0] ?? '');

const greeting = computed(() => {
    const hour = Math.floor(wallClock(new Date().toISOString(), zone.value).minutes / 60);
    const part = hour >= 5 && hour < 12 ? 'morning' : hour >= 12 && hour < 18 ? 'afternoon' : 'evening';

    return t(`dashboard.greeting.${part}`, { name: firstName.value });
});

const today = computed(() => {
    try {
        return new Intl.DateTimeFormat(locale.value, {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            timeZone: zone.value,
        }).format(new Date());
    } catch {
        return '';
    }
});

const summary = computed(() => {
    if (!board.value) return '';
    const { appointments_today: booked, tasks_overdue: overdue, tasks_today: due } = counts.value;

    return [
        t('dashboard.sub.appointments', { count: booked }, booked),
        requested.value ? t('dashboard.requests.summary', { count: requested.value }, requested.value) : null,
        overdue ? t('dashboard.sub.overdue', { count: overdue }, overdue) : null,
        due ? t('dashboard.sub.dueToday', { count: due }, due) : null,
    ]
        .filter(Boolean)
        .join(' · ');
});

const stats = computed(() => [
    {
        key: t('dashboard.stats.today'),
        value: counts.value.appointments_today,
        detail: t('dashboard.stats.todayDetail', counts.value.appointments_today ?? 0),
        to: { name: 'calendar', query: { view: 'day' } },
        tip: t('tips.dashboard.stats.today'),
    },
    {
        key: t('dashboard.stats.week'),
        value: counts.value.appointments_upcoming,
        detail: t('dashboard.stats.weekDetail', counts.value.appointments_upcoming ?? 0),
        to: { name: 'calendar', query: { view: 'agenda' } },
        tip: t('tips.dashboard.stats.week'),
    },
    {
        key: t('dashboard.stats.tasks'),
        value: counts.value.tasks_open,
        detail: t('dashboard.stats.tasksDetail', {
            overdue: counts.value.tasks_overdue,
            today: counts.value.tasks_today,
        }),
        to: { name: 'tasks.index' },
        tip: t('tips.dashboard.stats.tasks'),
    },
    {
        key: t('dashboard.stats.received', { month: monthName.value }),
        value: money.formatList(board.value?.payments.received_this_month),
        detail: t('dashboard.stats.receivedDetail'),
        to: { name: 'payments.index' },
        tip: t('tips.dashboard.stats.received'),
        money: true,
    },
    {
        key: t('dashboard.stats.outstanding'),
        value: money.formatList(board.value?.payments.outstanding.total),
        detail: t(
            'dashboard.stats.outstandingDetail',
            { count: board.value?.payments.outstanding.count ?? 0 },
            board.value?.payments.outstanding.count ?? 0,
        ),
        to: { name: 'payments.index', query: { view: 'waiting' } },
        tip: t('tips.dashboard.stats.outstanding'),
        money: true,
    },
    {
        key: t('dashboard.stats.clients'),
        value: counts.value.clients_active,
        detail: t(
            'dashboard.stats.clientsDetail',
            { count: counts.value.clients_new_this_month },
            counts.value.clients_new_this_month ?? 0,
        ),
        to: { name: 'clients.index' },
        tip: t('tips.dashboard.stats.clients'),
    },
]);

const monthName = computed(() => {
    try {
        return new Intl.DateTimeFormat(locale.value, { month: 'long', timeZone: zone.value }).format(new Date());
    } catch {
        return '';
    }
});

// "Waiting on payment": held consultations whose fee is not paid in full, the longest waiting first.
const waitingDate = (consultation) =>
    formatDateTime(consultation.starts_at, locale.value, zone.value, { day: 'numeric', month: 'short' });

// Appointments: today's, then the week ahead, each under its own heading.
const nextUp = computed(() =>
    board.value
        ? [
              { label: t('dashboard.nextUp.today'), items: board.value.appointments.today, today: true },
              { label: t('dashboard.nextUp.upcoming'), items: board.value.appointments.upcoming, today: false },
          ]
        : [],
);
const nothingBooked = computed(
    () => board.value && !board.value.appointments.today.length && !board.value.appointments.upcoming.length,
);

function when(appointment, isToday, at = appointment.starts_at) {
    return formatDateTime(
        at,
        locale.value,
        zone.value,
        isToday
            ? { timeStyle: 'short' }
            : { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' },
    );
}

// Held, and not yet written up: offer to record the consultation (a request is answered first).
const canRecord = (appointment) =>
    !appointment.consultation &&
    appointment.status !== 'cancelled' &&
    appointment.status !== 'requested' &&
    !isFuture(appointment.starts_at);

// Booking requests from the portal (Phase 9b): confirmed or declined from the list — and
// confirmed appointments the client asked to move (docs/spec/12), answered at their own address.
const answerPath = (request) => (hasMoveRequest(request) ? 'move/' : '');

const answering = ref(null);
const declining = ref(null);
const declineMessage = ref('');
const declineError = ref(null);

async function openDecline(request) {
    declining.value = declining.value === request.id ? null : request.id;
    declineMessage.value = '';
    declineError.value = null;
    if (declining.value) {
        await nextTick();
        document.getElementById(`decline-${request.id}`)?.focus();
    }
}

// Answered meanwhile (409 not_requested — in the calendar, by a colleague, or the client cancelled): say so.
function answerFailed(error) {
    if (error.response?.status === 409) {
        toast.error(error.response.data?.message ?? t('appointments.notRequested'));
    } else {
        toast.error(t(error.response?.status === 403 ? 'errors.forbidden' : 'errors.generic'));
    }
}

async function confirmRequest(request) {
    answering.value = request.id;
    try {
        await http.post(`/appointments/${request.id}/${answerPath(request)}confirm`);
        toast.success(t(hasMoveRequest(request) ? 'appointments.moveConfirmed' : 'appointments.confirmed'));
    } catch (error) {
        answerFailed(error);
    } finally {
        answering.value = null;
    }
    if (declining.value === request.id) declining.value = null;
    await load();
}

async function declineRequest(request) {
    declineError.value = null;
    const message = declineMessage.value.trim();
    answering.value = request.id;

    try {
        // The message is optional and goes to the client with the answer.
        await http.post(
            `/appointments/${request.id}/${answerPath(request)}decline`,
            message ? { reason: message } : {},
        );
        toast.success(t(hasMoveRequest(request) ? 'appointments.moveDeclined' : 'appointments.declined'));
    } catch (error) {
        if (error.response?.status === 422) {
            declineError.value =
                error.response.data?.errors?.reason?.[0] ?? error.response.data?.message ?? t('errors.generic');
            return;
        }
        answerFailed(error);
    } finally {
        answering.value = null;
    }

    declining.value = null;
    declineMessage.value = '';
    await load();
}

// Tasks: overdue, due today, then the rest of the week.
const taskGroups = computed(() =>
    board.value
        ? [
              { key: 'overdue', items: board.value.tasks.overdue, total: counts.value.tasks_overdue },
              { key: 'today', items: board.value.tasks.today, total: counts.value.tasks_today },
              { key: 'upcoming', items: board.value.tasks.upcoming, total: board.value.tasks.upcoming.length },
          ].filter((group) => group.items.length)
        : [],
);

async function completeTask(task) {
    busyId.value = task.id;
    try {
        await http.patch(`/tasks/${task.id}`, { status: 'done' });
        toast.success(t('tasks.done'));
        await load();
    } catch {
        toast.error(t('errors.generic'));
    } finally {
        busyId.value = null;
    }
}

const fileGlyph = { image: '▣', pdf: '▤', document: '▤', audio: '♫', video: '▶', text: '≡', file: '▢', link: '↗' };
const glyphOf = (file) => fileGlyph[file.kind === 'link' ? 'link' : fileKind(file.mime_type)] ?? fileGlyph.file;
const fileRoute = (file) =>
    file.consultation_id
        ? { name: 'consultations.show', params: { id: file.consultation_id }, query: { tab: 'files' } }
        : { name: 'clients.show', params: { id: file.client_id }, query: { tab: 'files' } };

const missingText = (client) =>
    (client.birth?.chart.missing ?? ['birth_date']).map((field) => t(`clients.missing.${field}`)).join(', ');

const chartDefaults = computed(() => {
    const workspace = auth.workspace;
    if (!workspace) return '';
    const parts = [
        labels.zodiacMode(workspace.default_zodiac_mode),
        labels.houseSystem(workspace.default_house_system),
    ];
    if (workspace.default_ayanamsa) parts.push(labels.ayanamsa(workspace.default_ayanamsa));
    return parts.join(' · ');
});

// "Before your next consultations": slow transits within a degree, now.
const transitsAsOf = computed(() =>
    board.value?.transits
        ? formatDateTime(board.value.transits.moment, locale.value, zone.value, { timeStyle: 'short' })
        : '',
);
const pointGlyph = (key) => BODY_GLYPHS[key] ?? t(`chart.angleAbbr.${key}`);
const contactText = (contact) =>
    t('dashboard.transits.contact', {
        transit: labels.point(contact.transit),
        aspect: t(`aspectTypes.${contact.type}`).toLowerCase(),
        natal: labels.point(contact.natal),
    });

// The wheel beside the list shows one client: the one whose rows the pointer reached last, the
// first at the start. A contact's row shows its line there (mouse only, as beside every wheel).
const chosenClient = ref(null);
const shownTransits = computed(() => {
    const clients = board.value?.transits?.clients ?? [];
    return clients.find((entry) => entry.client.id === chosenClient.value) ?? clients[0] ?? null;
});
const shownLines = computed(() =>
    shownTransits.value?.natal
        ? contactLines(shownTransits.value.contacts, shownTransits.value.positions, shownTransits.value.natal)
        : [],
);
const transitPointed = ref(null);
const contactShown = (entry, contact) =>
    entry === shownTransits.value && lineShown(transitPointed.value, contact.transit, contact.natal, true);

function enterTransits(event, entry, contact = null) {
    const mouse = event.pointerType !== 'touch';
    const line = mouse && contact ? { line: { a: contact.transit, b: contact.natal } } : null;

    if (entry !== shownTransits.value) {
        chosenClient.value = entry.client.id;
        // The wheel draws the other chart first (and lets go of what it showed), then the line.
        if (line) nextTick(() => (transitPointed.value = line));
        return;
    }
    if (mouse) transitPointed.value = line;
}

function leaveTransits(event) {
    if (event.pointerType !== 'touch') transitPointed.value = null;
}

function exactText(contact) {
    const nearest = nearestExact(contact.exact, board.value.transits.moment);
    if (!nearest) return '';
    const date = formatDateTime(nearest.date, locale.value, zone.value, { day: 'numeric', month: 'short' });

    return t(nearest.past ? 'dashboard.transits.wasExact' : 'dashboard.transits.exact', { date });
}

const steps = computed(() => [
    { label: t('dashboard.setup.methods'), to: { name: 'settings.chart' }, done: (methods.value?.length ?? 0) > 0 },
    { label: t('dashboard.setup.chart'), to: { name: 'settings.chart' } },
    { label: t('dashboard.setup.regional'), to: { name: 'settings.regional' } },
    { label: t('dashboard.setup.clients'), to: { name: 'clients.create' } },
]);
</script>

<template>
    <div class="page-head flex flex-wrap items-end gap-4">
        <div class="min-w-0">
            <div class="eyebrow">{{ today }}</div>
            <h1>{{ greeting }}</h1>
            <div class="sub">{{ summary || auth.workspace?.name }}</div>
        </div>
        <div class="ml-auto flex flex-wrap gap-2">
            <RouterLink
                :to="{ name: 'calendar', query: { new: 1 } }"
                class="btn"
                v-tip="t('tips.dashboard.newAppointment')"
                ><AppIcon name="addAppointment" />{{ t('dashboard.newAppointment') }}</RouterLink
            >
            <RouterLink :to="{ name: 'clients.create' }" class="btn btn-primary" v-tip="t('tips.dashboard.addClient')"
                ><AppIcon name="addClient" />{{ t('dashboard.addClient') }}</RouterLink
            >
        </div>
    </div>

    <p v-if="failed" class="notice n-warn mb-4" role="alert">{{ t('errors.generic') }}</p>

    <template v-if="board">
        <div class="stat-strip mb-4">
            <RouterLink v-for="stat in stats" :key="stat.key" :to="stat.to" class="card stat block" v-tip="stat.tip">
                <AppIcon name="open" class="stat-go" />
                <div class="k">{{ stat.key }}</div>
                <div class="v" :class="{ 'text-xl': stat.money }">{{ stat.value }}</div>
                <div class="d">{{ stat.detail }}</div>
            </RouterLink>
        </div>

        <div
            class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_300px] 2xl:grid-cols-[minmax(0,1fr)_340px]"
        >
            <div class="min-w-0 space-y-4">
                <!-- A new practice: what to set up first -->
                <section v-if="counts.clients_total === 0" class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.setup.title') }}</h2>
                    </div>
                    <ul class="card-body space-y-1">
                        <li
                            v-for="step in steps"
                            :key="step.label"
                            class="flex items-center gap-3 rounded-md px-2 py-2"
                        >
                            <span
                                class="grid size-5 place-items-center rounded-full border text-[0.6875rem]"
                                :class="step.done ? 'border-ok bg-ok-bg text-ok' : 'border-line text-ink-4'"
                                aria-hidden="true"
                                >{{ step.done ? '✓' : '' }}</span
                            >
                            <RouterLink :to="step.to" class="flex-1 hover:underline">{{ step.label }}</RouterLink>
                        </li>
                    </ul>
                </section>

                <!-- Booking requests from the portal, waiting for an answer -->
                <section v-if="requests.length" class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.requests.title') }}</h2>
                        <span class="right font-mono">{{ requested }}</span>
                    </div>
                    <p class="border-b border-line-soft px-4 py-2 text-xs text-ink-3">
                        {{ t('dashboard.requests.hint') }}
                    </p>
                    <ul class="divide-y divide-line-soft">
                        <li v-for="request in requests" :key="request.id" class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                <div class="person min-w-0 flex-1 basis-52">
                                    <span class="ini" aria-hidden="true">{{
                                        initials(request.client?.full_name)
                                    }}</span>
                                    <span class="min-w-0">
                                        <RouterLink
                                            :to="{ name: 'clients.show', params: { id: request.client_id } }"
                                            class="nm block truncate hover:underline"
                                            >{{ request.client?.full_name }}</RouterLink
                                        >
                                        <!-- A move: from where it stands to the time asked for. -->
                                        <span v-if="hasMoveRequest(request)" class="block text-xs text-ink-2">
                                            <span class="badge b-warn mr-1">{{
                                                t('appointments.moveRequestedBadge')
                                            }}</span>
                                            <span class="font-mono">{{
                                                t('dashboard.requests.moveFromTo', {
                                                    from: when(request, false),
                                                    to: when(request, false, request.proposed_starts_at),
                                                })
                                            }}</span>
                                        </span>
                                        <span v-else class="block font-mono text-xs text-ink-2">{{
                                            when(request, false)
                                        }}</span>
                                        <span
                                            v-if="request.service"
                                            class="flex items-center gap-1.5 text-xs text-ink-3"
                                        >
                                            <span
                                                class="inline-block size-2 shrink-0 rounded-sm"
                                                :class="serviceColorClass(request.service.color)"
                                                aria-hidden="true"
                                            /><span class="truncate">{{ request.service.name }}</span>
                                        </span>
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        class="btn btn-primary btn-sm"
                                        :disabled="answering !== null"
                                        @click="confirmRequest(request)"
                                        v-tip="
                                            t(
                                                hasMoveRequest(request)
                                                    ? 'tips.dashboard.requests.confirmMove'
                                                    : 'tips.dashboard.requests.confirm',
                                            )
                                        "
                                    >
                                        <AppIcon name="confirm" />
                                        {{ t('dashboard.requests.confirm') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        :disabled="answering !== null"
                                        :aria-expanded="declining === request.id"
                                        @click="openDecline(request)"
                                        v-tip="
                                            t(
                                                hasMoveRequest(request)
                                                    ? 'tips.dashboard.requests.declineMove'
                                                    : 'tips.dashboard.requests.decline',
                                            )
                                        "
                                    >
                                        <AppIcon name="decline" />
                                        {{ t('dashboard.requests.decline') }}
                                    </button>
                                    <RouterLink
                                        :to="{ name: 'calendar', query: { appointment: request.id } }"
                                        class="btn btn-ghost btn-sm"
                                        v-tip="t('tips.dashboard.requests.open')"
                                        ><AppIcon name="open" />{{ t('dashboard.requests.open') }}</RouterLink
                                    >
                                </div>
                            </div>
                            <form
                                v-if="declining === request.id"
                                class="mt-3"
                                novalidate
                                @submit.prevent="declineRequest(request)"
                            >
                                <div class="field">
                                    <label class="label" :for="`decline-${request.id}`">{{
                                        t('dashboard.requests.message')
                                    }}</label>
                                    <textarea
                                        :id="`decline-${request.id}`"
                                        v-model="declineMessage"
                                        class="input min-h-16"
                                        rows="2"
                                        maxlength="500"
                                        :aria-invalid="declineError ? 'true' : undefined"
                                        :aria-describedby="`decline-${request.id}-${declineError ? 'error' : 'hint'}`"
                                    />
                                    <div
                                        v-if="declineError"
                                        :id="`decline-${request.id}-error`"
                                        class="error"
                                        role="alert"
                                    >
                                        {{ declineError }}
                                    </div>
                                    <div v-else :id="`decline-${request.id}-hint`" class="hint">
                                        {{
                                            t(
                                                hasMoveRequest(request)
                                                    ? 'dashboard.requests.moveMessageHint'
                                                    : 'dashboard.requests.messageHint',
                                            )
                                        }}
                                    </div>
                                </div>
                                <div class="form-actions">
                                    <button
                                        type="button"
                                        class="btn btn-ghost btn-sm form-cancel"
                                        @click="declining = null"
                                        v-tip="t('tips.dashboard.requests.keep')"
                                    >
                                        <AppIcon name="undo" />
                                        {{ t('dashboard.requests.keep') }}
                                    </button>
                                    <button
                                        type="submit"
                                        class="btn btn-danger btn-sm"
                                        :disabled="answering !== null"
                                        v-tip="
                                            t(
                                                hasMoveRequest(request)
                                                    ? 'tips.dashboard.requests.sendMove'
                                                    : 'tips.dashboard.requests.send',
                                            )
                                        "
                                    >
                                        <AppIcon name="decline" />
                                        {{
                                            t(
                                                hasMoveRequest(request)
                                                    ? 'dashboard.requests.sendMove'
                                                    : 'dashboard.requests.send',
                                            )
                                        }}
                                    </button>
                                </div>
                            </form>
                        </li>
                    </ul>
                    <!-- The ones left out come later: the agenda opens on the day of the last one listed. -->
                    <p v-if="requested > requests.length" class="border-t border-line-soft px-4 py-2 text-xs">
                        <RouterLink :to="{ name: 'calendar', query: requestsAgenda(requests, zone) }">{{
                            t('dashboard.requests.more', { count: requested - requests.length })
                        }}</RouterLink>
                    </p>
                </section>

                <!-- Appointments -->
                <section class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.nextUp.title') }}</h2>
                        <RouterLink :to="{ name: 'calendar' }" class="right">{{
                            t('dashboard.nextUp.calendar')
                        }}</RouterLink>
                    </div>
                    <p v-if="nothingBooked" class="empty">{{ t('dashboard.nextUp.empty') }}</p>
                    <div v-else class="overflow-x-auto">
                        <table class="data">
                            <tbody v-for="group in nextUp" :key="group.label">
                                <tr>
                                    <th colspan="4" class="bg-surface-2">{{ group.label }}</th>
                                </tr>
                                <tr v-if="!group.items.length">
                                    <td colspan="4" class="text-ink-3">{{ t('dashboard.nextUp.noneToday') }}</td>
                                </tr>
                                <tr v-for="appointment in group.items" :key="appointment.id">
                                    <td class="w-28 font-mono text-xs whitespace-nowrap">
                                        {{ when(appointment, group.today) }}
                                    </td>
                                    <td>
                                        <div class="person">
                                            <span class="ini" aria-hidden="true">{{
                                                initials(appointment.client?.full_name)
                                            }}</span>
                                            <span class="min-w-0">
                                                <RouterLink
                                                    :to="{
                                                        name: 'clients.show',
                                                        params: { id: appointment.client_id },
                                                    }"
                                                    class="nm block truncate hover:underline"
                                                    >{{ appointment.client?.full_name }}</RouterLink
                                                >
                                                <span
                                                    v-if="appointment.service"
                                                    class="flex items-center gap-1.5 text-xs text-ink-3"
                                                >
                                                    <span
                                                        class="inline-block size-2 rounded-sm"
                                                        :class="serviceColorClass(appointment.service.color)"
                                                        aria-hidden="true"
                                                    />{{ appointment.service.name }}
                                                </span>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="hidden text-xs text-ink-3 sm:table-cell">
                                        {{ labels.locationType(appointment.location_type) }}
                                    </td>
                                    <td class="text-right whitespace-nowrap">
                                        <AppointmentStatusBadge
                                            v-if="appointment.status !== 'scheduled'"
                                            :status="appointment.status"
                                            class="mr-1"
                                        />
                                        <RouterLink
                                            v-if="canRecord(appointment)"
                                            :to="{
                                                name: 'consultations.create',
                                                query: { appointment: appointment.id },
                                            }"
                                            class="btn btn-sm mr-1"
                                            v-tip="t('tips.dashboard.nextUp.record')"
                                            ><AppIcon name="addConsultation" />{{
                                                t('dashboard.nextUp.record')
                                            }}</RouterLink
                                        >
                                        <RouterLink
                                            v-else-if="appointment.consultation"
                                            :to="{
                                                name: 'consultations.show',
                                                params: { id: appointment.consultation.id },
                                            }"
                                            class="btn btn-sm btn-ghost mr-1"
                                            v-tip="t('tips.dashboard.nextUp.consultation')"
                                            ><AppIcon name="consultation" />{{
                                                t('dashboard.nextUp.consultation')
                                            }}</RouterLink
                                        >
                                        <RouterLink
                                            :to="{ name: 'calendar', query: { appointment: appointment.id } }"
                                            class="btn btn-sm"
                                            v-tip="t('tips.dashboard.nextUp.open')"
                                            ><AppIcon name="open" />{{ t('dashboard.nextUp.open') }}</RouterLink
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Slow transits on the charts of this week's clients -->
                <section v-if="counts.clients_total > 0" class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.transits.title') }}</h2>
                        <span v-if="transitsAsOf" class="right text-xs text-ink-3">{{
                            t('dashboard.transits.asOf', { time: transitsAsOf })
                        }}</span>
                    </div>
                    <div v-if="!board.transits" class="card-body">
                        <p class="notice n-warn" role="status">{{ t('dashboard.transits.unavailable') }}</p>
                    </div>
                    <p v-else-if="!board.transits.clients.length" class="empty">
                        {{ t('dashboard.transits.empty') }}
                    </p>
                    <div
                        v-else
                        class="grid items-start md:grid-cols-[240px_minmax(0,1fr)] 2xl:grid-cols-[300px_minmax(0,1fr)]"
                    >
                        <div v-if="shownTransits?.natal" class="mx-auto w-full max-w-72 px-3 pt-3 md:sticky md:top-16">
                            <div class="wheel-wrap">
                                <ChartWheel
                                    :chart="shownTransits.natal"
                                    :name="shownTransits.client.full_name"
                                    compact
                                    :outer="shownTransits.positions"
                                    :outer-label="t('transits.title')"
                                    :contacts="shownLines"
                                    :focus="transitPointed"
                                    @point="transitPointed = $event"
                                />
                            </div>
                            <p class="mt-1 text-center text-xs text-ink-3">{{ shownTransits.client.full_name }}</p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="data">
                                <caption class="sr-only">
                                    {{
                                        t('dashboard.transits.title')
                                    }}
                                </caption>
                                <tbody v-for="entry in board.transits.clients" :key="entry.client.id">
                                    <tr @pointerenter="enterTransits($event, entry)">
                                        <th colspan="3" class="bg-surface-2">
                                            <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                <RouterLink
                                                    :to="{ name: 'clients.show', params: { id: entry.client.id } }"
                                                    class="hover:underline"
                                                    >{{ entry.client.full_name }}</RouterLink
                                                >
                                                <span class="text-xs font-normal text-ink-3">{{
                                                    t('dashboard.transits.next', {
                                                        when: when(entry.appointment, false),
                                                    })
                                                }}</span>
                                                <RouterLink
                                                    :to="
                                                        transitsRoute(
                                                            entry.client.id,
                                                            entry.appointment.starts_at,
                                                            zone,
                                                        )
                                                    "
                                                    class="btn btn-sm ml-auto"
                                                    v-tip="t('tips.dashboard.transits.open')"
                                                    ><AppIcon name="transits" />{{
                                                        t('dashboard.transits.open')
                                                    }}</RouterLink
                                                >
                                            </span>
                                        </th>
                                    </tr>
                                    <tr
                                        v-for="contact in entry.contacts"
                                        :key="`${contact.transit}-${contact.natal}-${contact.type}`"
                                        class="cursor-default!"
                                        :class="{ 'is-pointed': contactShown(entry, contact) }"
                                        @pointerenter="enterTransits($event, entry, contact)"
                                        @pointerleave="leaveTransits"
                                    >
                                        <td>
                                            <span class="mr-2 whitespace-nowrap" aria-hidden="true">
                                                <span class="text-base text-link">{{
                                                    pointGlyph(contact.transit)
                                                }}</span>
                                                <span
                                                    class="aspect-glyph mx-1 text-base"
                                                    :class="`asp-${contact.type}`"
                                                    >{{ ASPECT_GLYPHS[contact.type] }}</span
                                                >
                                                <span class="text-ink-2">{{ pointGlyph(contact.natal) }}</span>
                                            </span>
                                            {{ contactText(contact) }}
                                        </td>
                                        <td class="text-right font-mono whitespace-nowrap">
                                            {{ formatOrb(contact.orb) }}
                                        </td>
                                        <td class="text-right text-xs whitespace-nowrap text-ink-3">
                                            {{ exactText(contact) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <p class="engine-note font-sans!">{{ t('dashboard.transits.hint') }}</p>
                </section>

                <!-- Consultations held and not paid in full -->
                <section v-if="counts.clients_total > 0" class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.waiting.title') }}</h2>
                        <RouterLink :to="{ name: 'payments.index', query: { view: 'waiting' } }" class="right">{{
                            t('dashboard.waiting.all')
                        }}</RouterLink>
                    </div>
                    <p v-if="!board.payments.waiting.length" class="empty">{{ t('dashboard.waiting.empty') }}</p>
                    <div v-else class="overflow-x-auto">
                        <table class="data">
                            <caption class="sr-only">
                                {{
                                    t('dashboard.waiting.title')
                                }}
                            </caption>
                            <tbody>
                                <tr v-for="consultation in board.payments.waiting" :key="consultation.id">
                                    <td class="w-20 font-mono text-xs whitespace-nowrap">
                                        {{ waitingDate(consultation) }}
                                    </td>
                                    <td>
                                        <RouterLink
                                            :to="{ name: 'clients.show', params: { id: consultation.client.id } }"
                                            class="block truncate font-medium hover:underline"
                                            >{{ consultation.client.full_name }}</RouterLink
                                        >
                                        <span class="text-xs text-ink-3">{{
                                            consultation.title ??
                                            consultation.service?.name ??
                                            t('consultations.untitled')
                                        }}</span>
                                    </td>
                                    <td class="hidden sm:table-cell">
                                        <BillingBadge :status="consultation.billing.status" />
                                    </td>
                                    <td class="text-right font-mono whitespace-nowrap">
                                        {{ money.format(consultation.billing.balance) }}
                                    </td>
                                    <td class="text-right">
                                        <RouterLink
                                            :to="{ name: 'consultations.show', params: { id: consultation.id } }"
                                            class="btn btn-sm"
                                            v-tip="t('tips.dashboard.waiting.record')"
                                            ><AppIcon name="payment" />{{ t('dashboard.waiting.record') }}</RouterLink
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p
                        v-if="board.payments.outstanding.count > board.payments.waiting.length"
                        class="border-t border-line-soft px-4 py-2 text-xs"
                    >
                        <RouterLink :to="{ name: 'payments.index', query: { view: 'waiting' } }">{{
                            t('dashboard.waiting.more', {
                                count: board.payments.outstanding.count - board.payments.waiting.length,
                            })
                        }}</RouterLink>
                    </p>
                </section>

                <!-- New files -->
                <section class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.files.title') }}</h2>
                    </div>
                    <p v-if="!board.recent_files.length" class="empty">{{ t('dashboard.files.empty') }}</p>
                    <ul v-else class="card-body space-y-2">
                        <li v-for="file in board.recent_files" :key="file.id" class="flex items-center gap-3 text-sm">
                            <span class="w-5 text-center text-ink-3" aria-hidden="true">{{ glyphOf(file) }}</span>
                            <RouterLink :to="fileRoute(file)" class="min-w-0 flex-1 truncate hover:underline">{{
                                file.name
                            }}</RouterLink>
                            <RouterLink
                                v-if="file.client"
                                :to="{ name: 'clients.show', params: { id: file.client.id } }"
                                class="hidden truncate text-xs text-ink-3 hover:underline sm:block"
                                >{{ file.client.full_name }}</RouterLink
                            >
                            <span class="text-xs whitespace-nowrap text-ink-4">{{
                                formatRelative(file.created_at, locale)
                            }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            <div class="min-w-0 space-y-4">
                <!-- Tasks -->
                <section class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.tasks.title') }}</h2>
                        <RouterLink :to="{ name: 'tasks.index' }" class="right">{{
                            t('dashboard.tasks.all')
                        }}</RouterLink>
                    </div>
                    <div class="card-body">
                        <p v-if="!taskGroups.length" class="text-sm text-ink-3">{{ t('dashboard.tasks.empty') }}</p>
                        <div v-for="group in taskGroups" :key="group.key" class="mb-3 last:mb-0">
                            <h3
                                class="text-[0.65625rem] font-semibold tracking-widest uppercase"
                                :class="group.key === 'overdue' ? 'text-danger' : 'text-ink-4'"
                            >
                                {{ t(`dashboard.tasks.${group.key}`) }}
                            </h3>
                            <TaskList :tasks="group.items" :editable="false" :busy-id="busyId" @toggle="completeTask" />
                            <RouterLink
                                v-if="group.total > group.items.length"
                                :to="{ name: 'tasks.index', query: { show: group.key } }"
                                class="text-xs"
                                >{{
                                    t('dashboard.tasks.more', { count: group.total - group.items.length })
                                }}</RouterLink
                            >
                        </div>
                    </div>
                </section>

                <!-- Recently active clients -->
                <section class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.recent.title') }}</h2>
                        <RouterLink :to="{ name: 'clients.index' }" class="right">{{
                            t('dashboard.recent.all')
                        }}</RouterLink>
                    </div>
                    <p v-if="!board.recent_clients.length" class="empty">{{ t('dashboard.recent.empty') }}</p>
                    <ul v-else class="card-body space-y-3">
                        <li v-for="client in board.recent_clients" :key="client.id" class="person">
                            <span class="ini" aria-hidden="true">{{ initials(client.full_name) }}</span>
                            <span class="min-w-0">
                                <RouterLink
                                    :to="{ name: 'clients.show', params: { id: client.id } }"
                                    class="nm block truncate hover:underline"
                                    >{{ client.full_name }}</RouterLink
                                >
                                <span class="meta">{{ formatRelative(client.last_activity_at, locale) }}</span>
                            </span>
                        </li>
                    </ul>
                </section>

                <!-- Clients whose chart cannot be drawn yet -->
                <section v-if="board.incomplete_birth_data.length" class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.attention.title') }}</h2>
                        <span class="right font-mono">{{ counts.incomplete_birth_data }}</span>
                    </div>
                    <div class="card-body space-y-2.5">
                        <div v-for="client in board.incomplete_birth_data" :key="client.id" class="notice n-warn">
                            <span class="n-ico" aria-hidden="true">△</span>
                            <div class="min-w-0">
                                <strong class="block">{{ client.full_name }}</strong>
                                {{ t('dashboard.attention.birth') }} — {{ missingText(client) }}
                                <div class="mt-1.5">
                                    <RouterLink
                                        :to="{ name: 'clients.edit', params: { id: client.id } }"
                                        class="btn btn-sm"
                                        v-tip="t('tips.dashboard.attention.complete')"
                                        ><AppIcon name="addBirthData" />{{
                                            t('dashboard.attention.complete')
                                        }}</RouterLink
                                    >
                                </div>
                            </div>
                        </div>
                        <p
                            v-if="counts.incomplete_birth_data > board.incomplete_birth_data.length"
                            class="text-xs text-ink-3"
                        >
                            {{
                                t('dashboard.attention.more', {
                                    count: counts.incomplete_birth_data - board.incomplete_birth_data.length,
                                })
                            }}
                        </p>
                    </div>
                </section>

                <!-- A new practice: its settings at a glance -->
                <section v-if="counts.clients_total === 0" class="card">
                    <div class="card-head">
                        <h2>{{ t('dashboard.practice.title') }}</h2>
                    </div>
                    <dl class="card-body space-y-3 text-sm">
                        <div>
                            <dt class="eyebrow">{{ t('dashboard.practice.methods') }}</dt>
                            <dd class="flex flex-wrap gap-1.5">
                                <template v-if="methods?.length">
                                    <span v-for="method in methods" :key="method.id" class="method-pill">
                                        {{ labels.method(method) }}
                                    </span>
                                </template>
                                <span v-else-if="methods" class="text-ink-3">{{
                                    t('dashboard.practice.noMethods')
                                }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt class="eyebrow">{{ t('dashboard.practice.chart') }}</dt>
                            <dd>{{ chartDefaults }}</dd>
                        </div>
                        <div>
                            <dt class="eyebrow">{{ t('dashboard.practice.timezone') }}</dt>
                            <dd class="font-mono text-xs">{{ auth.workspace?.timezone }}</dd>
                        </div>
                    </dl>
                </section>
            </div>
        </div>
    </template>

    <p v-else-if="!failed" class="text-ink-3" role="status">{{ t('common.loading') }}</p>
</template>
