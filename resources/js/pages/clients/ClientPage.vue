<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import AttachmentsPanel from '@/components/AttachmentsPanel.vue';
import BirthDetailsCard from '@/components/BirthDetailsCard.vue';
import ClientDeleteDialog from '@/components/ClientDeleteDialog.vue';
import ClientPortalCard from '@/components/ClientPortalCard.vue';
import ClientTimeline from '@/components/ClientTimeline.vue';
import ConsultationsTable from '@/components/ConsultationsTable.vue';
import NatalChart from '@/components/NatalChart.vue';
import NotesPanel from '@/components/NotesPanel.vue';
import RelatedPeoplePanel from '@/components/RelatedPeoplePanel.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import SynastryPanel from '@/components/SynastryPanel.vue';
import TaskList from '@/components/TaskList.vue';
import TasksPanel from '@/components/TasksPanel.vue';
import TransitsPanel from '@/components/TransitsPanel.vue';
import { useLabels } from '@/composables/useLabels';
import { useMoney } from '@/composables/useMoney';
import { formatDate, formatRelative, initials } from '@/lib/format';
import http from '@/lib/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

/**
 * The client profile, the core screen (docs/spec/01): an overview with the
 * timeline, then birth data and chart, transits, synastry, consultations,
 * notes and files. The open tab lives in the URL, so links can point straight
 * at it — transits with their moment (`?tab=transits&at=`), synastry with
 * the person compared (`?tab=synastry&with=person-5&view=composite`).
 */
const { t, locale } = useI18n();
const labels = useLabels();
const money = useMoney();
const route = useRoute();
const router = useRouter();
const toast = useToastStore();
const auth = useAuthStore();

const TABS = ['overview', 'chart', 'transits', 'synastry', 'consultations', 'notes', 'files', 'tasks', 'related'];

const client = ref(null);
const notFound = ref(false);
const chart = ref(null);
const chartState = ref('idle');
const consultations = ref(null);
const openTasks = ref(null);
const timeline = ref(null);

const tab = computed(() => (TABS.includes(route.query.tab) ? route.query.tab : 'overview'));

async function loadClient() {
    try {
        const { data } = await http.get(`/clients/${route.params.id}`);
        client.value = data.data;
    } catch (error) {
        if (error.response?.status === 404) notFound.value = true;
        else throw error;
    }
}

// Calculated on the server on first request, then served from its cache.
async function loadChart() {
    if (chartState.value !== 'idle' || !client.value?.birth?.chart.ready) return;

    chartState.value = 'loading';
    try {
        const { data } = await http.get(`/clients/${client.value.id}/chart`);
        chart.value = data.data.status === 'ready' ? data.data : null;
        chartState.value = 'done';
    } catch {
        chartState.value = 'failed';
    }
}

// Another house system for this view only; the workspace default stays as it is.
const switchingHouses = ref(false);

async function changeHouseSystem(houseSystem) {
    switchingHouses.value = true;
    try {
        const { data } = await http.get(`/clients/${client.value.id}/chart`, { params: { house_system: houseSystem } });
        if (data.data.status === 'ready') chart.value = data.data;
    } catch {
        toast.error(t('chart.unavailable'));
    } finally {
        switchingHouses.value = false;
    }
}

async function loadConsultations() {
    const { data } = await http.get('/consultations', { params: { client_id: client.value.id, per_page: 100 } });
    consultations.value = data.data;
}

// The overview's short list of what is still open for this client.
async function loadOpenTasks() {
    const { data } = await http.get('/tasks', { params: { client_id: client.value.id, status: 'open', per_page: 5 } });
    openTasks.value = { items: data.data, total: data.meta.total };
}

async function completeTask(task) {
    await http.patch(`/tasks/${task.id}`, { status: 'done' });
    toast.success(t('tasks.done'));
    await Promise.all([loadOpenTasks(), refreshStats()]);
    timeline.value?.reload();
}

// Each tab loads what it shows when it is first opened.
async function openTab(name) {
    if (!client.value) return;
    if (name === 'overview') loadOpenTasks();
    if (name === 'chart') loadChart();
    if ((name === 'consultations' || name === 'notes') && consultations.value === null) loadConsultations();
}

watch(tab, openTab);
onMounted(async () => {
    await loadClient();
    openTab(tab.value);
});

// What one tab keeps in the URL means nothing to another.
function tabQuery(name) {
    return {
        ...route.query,
        at: undefined,
        with: undefined,
        view: undefined,
        tab: name === 'overview' ? undefined : name,
    };
}

function goToTab(name) {
    router.replace({ query: tabQuery(name) });
}

// The transit moment stays in the URL, so the page can be reloaded or shared as it is.
const transitMoment = computed(() => (typeof route.query.at === 'string' ? route.query.at : ''));

function setTransitMoment(at) {
    router.replace({ query: { ...route.query, at: at || undefined } });
}

// So do the person compared and the synastry view.
const synastryWith = computed(() => (typeof route.query.with === 'string' ? route.query.with : ''));
const synastryView = computed(() => (route.query.view === 'composite' ? 'composite' : 'synastry'));

function setSynastry(change) {
    router.replace({ query: { ...route.query, ...change } });
}

// Counts on the summary card follow what is added in the other tabs.
async function refreshStats() {
    const { data } = await http.get(`/clients/${client.value.id}`);
    client.value = { ...client.value, stats: data.data.stats, last_activity_at: data.data.last_activity_at };
}

const birth = computed(() => client.value?.birth ?? null);

const clientLocalTime = computed(() => {
    if (!client.value?.timezone) return null;
    try {
        return new Intl.DateTimeFormat(locale.value, {
            hour: '2-digit',
            minute: '2-digit',
            weekday: 'short',
            timeZone: client.value.timezone,
        }).format(new Date());
    } catch {
        return null;
    }
});

// The client's figures at the head of the Overview, one strip like the dashboard's: what is
// worth seeing before scrolling on a laptop. Notes and files keep their counts on their tabs.
const figures = computed(() => {
    const stats = client.value?.stats ?? {};
    const owed = stats.owed_consultations ?? 0;

    return [
        {
            key: t('clients.profile.consultations'),
            value: stats.consultations ?? 0,
            detail: t('clients.profile.figures.completed', stats.completed_consultations ?? 0),
            to: { query: tabQuery('consultations') },
            tip: t('tips.clients.profile.figures.consultations'),
        },
        {
            key: t('clients.profile.paid'),
            value: money.formatList(stats.paid),
            detail: t('clients.profile.figures.paidDetail'),
            to: { name: 'payments.index', query: { client: client.value.id } },
            tip: t('tips.clients.profile.figures.paid'),
            money: true,
        },
        {
            key: t('clients.profile.outstanding'),
            value: owed ? money.formatList(stats.outstanding) : '—',
            detail: t('clients.profile.figures.owed', owed),
            to: { query: tabQuery('consultations') },
            tip: t('tips.clients.profile.figures.outstanding'),
            money: true,
        },
        {
            key: t('clients.profile.lastActivity'),
            value: formatRelative(client.value.last_activity_at, locale.value),
            detail: client.value.last_activity_at
                ? formatDate(client.value.last_activity_at.slice(0, 10), locale.value, 'medium')
                : '',
            to: null,
            money: true,
        },
    ];
});

async function toggleArchive() {
    const archived = client.value.status === 'archived';
    const { data } = archived
        ? await http.delete(`/clients/${client.value.id}/archive`)
        : await http.post(`/clients/${client.value.id}/archive`);
    client.value = { ...data.data, stats: client.value.stats };
    toast.success(archived ? t('clients.restored') : t('clients.archived'));
}

// Deleting for good, at the client's request (owner only, Phase 8b).
const deleteDialog = ref(null);

function deleted() {
    toast.success(t('clients.deleteDialog.deleted'));
    router.push({ name: 'clients.index' });
}
</script>

<template>
    <p v-if="notFound" class="text-ink-3">{{ t('notFound.title') }}</p>

    <template v-else-if="client">
        <div class="page-head flex flex-wrap items-center gap-4">
            <div class="person">
                <span class="ini size-12! basis-12! text-base!" aria-hidden="true">{{
                    initials(client.full_name)
                }}</span>
                <div>
                    <div class="eyebrow">
                        <RouterLink :to="{ name: 'clients.index' }" class="text-ink-4 hover:underline">{{
                            t('clients.title')
                        }}</RouterLink>
                    </div>
                    <h1>{{ client.full_name }}</h1>
                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                        <StatusBadge :status="client.status" />
                        <span v-for="method in client.methods" :key="method.id" class="method-pill">
                            {{ labels.method(method) }}<template v-if="method.is_default"> ★</template>
                        </span>
                        <span v-for="tag in client.tags" :key="tag" class="tag">{{ tag }}</span>
                    </div>
                </div>
            </div>
            <!-- Only what starts new work sits up here; editing, archiving and deleting are at the
                 end of the Overview's right column ("Manage client"). -->
            <div class="ml-auto flex flex-wrap gap-2">
                <RouterLink
                    :to="{ name: 'calendar', query: { new: 1, client: client.id } }"
                    class="btn"
                    :aria-label="t('clients.newAppointment')"
                    v-tip="t('tips.clients.addAppointment')"
                    ><AppIcon name="addAppointment" />{{ t('clients.addAppointment') }}</RouterLink
                >
                <RouterLink
                    :to="{ name: 'consultations.create', query: { client: client.id } }"
                    class="btn btn-primary"
                    :aria-label="t('clients.newConsultation')"
                    v-tip="t('tips.clients.addConsultation')"
                    ><AppIcon name="addConsultation" />{{ t('clients.addConsultation') }}</RouterLink
                >
            </div>
        </div>

        <nav class="tabs" :aria-label="client.full_name">
            <RouterLink
                v-for="name in TABS"
                :key="name"
                :to="{ query: tabQuery(name) }"
                :aria-current="tab === name ? 'page' : undefined"
                replace
            >
                {{ t(`clients.profile.tabs.${name}`) }}
                <span v-if="name === 'consultations' && client.stats?.consultations" class="count">{{
                    client.stats.consultations
                }}</span>
                <span v-if="name === 'notes' && client.stats?.notes" class="count">{{ client.stats.notes }}</span>
                <span v-if="name === 'files' && client.stats?.files" class="count">{{ client.stats.files }}</span>
                <span v-if="name === 'tasks' && client.stats?.open_tasks" class="count">{{
                    client.stats.open_tasks
                }}</span>
                <span v-if="name === 'related' && client.stats?.related" class="count">{{ client.stats.related }}</span>
            </RouterLink>
        </nav>

        <!-- Overview: the figures in one strip, then the timeline and a side column led by what
             matters before a session (private notes, open tasks). -->
        <template v-if="tab === 'overview'">
            <div class="stat-strip stat-strip-4 mb-4">
                <template v-for="figure in figures" :key="figure.key">
                    <RouterLink v-if="figure.to" :to="figure.to" class="card stat block" replace v-tip="figure.tip">
                        <AppIcon name="open" class="stat-go" />
                        <div class="k">{{ figure.key }}</div>
                        <div class="v" :class="{ 'text-xl': figure.money }">{{ figure.value }}</div>
                        <div class="d">{{ figure.detail }}</div>
                    </RouterLink>
                    <div v-else class="card stat">
                        <div class="k">{{ figure.key }}</div>
                        <div class="v" :class="{ 'text-xl': figure.money }">{{ figure.value }}</div>
                        <div class="d">{{ figure.detail }}</div>
                    </div>
                </template>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
                <ClientTimeline ref="timeline" :client-id="client.id" @open-tab="goToTab" />

                <div class="space-y-4">
                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('clients.profile.notes') }}</h2>
                        </div>
                        <div class="card-body">
                            <p v-if="client.internal_notes" class="whitespace-pre-line">{{ client.internal_notes }}</p>
                            <p v-else class="text-ink-3">{{ t('clients.profile.noNotes') }}</p>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('clients.profile.openTasks') }}</h2>
                            <a href="#" class="right" @click.prevent="goToTab('tasks')">{{
                                t('clients.profile.allTasks')
                            }}</a>
                        </div>
                        <div class="card-body">
                            <TaskList
                                v-if="openTasks?.items.length"
                                :tasks="openTasks.items"
                                :show-client="false"
                                :editable="false"
                                @toggle="completeTask"
                            />
                            <p v-else-if="openTasks" class="text-sm text-ink-3">{{ t('tasks.emptyClient') }}</p>
                            <p v-if="openTasks?.total > openTasks?.items.length" class="mt-2 text-xs">
                                <a href="#" @click.prevent="goToTab('tasks')">{{
                                    t('dashboard.tasks.more', { count: openTasks.total - openTasks.items.length })
                                }}</a>
                            </p>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('clients.profile.contact') }}</h2>
                        </div>
                        <dl class="card-body facts">
                            <template v-if="client.email">
                                <dt>{{ t('clients.form.email') }}</dt>
                                <dd class="truncate">
                                    <a :href="`mailto:${client.email}`">{{ client.email }}</a>
                                </dd>
                            </template>
                            <template v-if="client.phone">
                                <dt>{{ t('clients.form.phone') }}</dt>
                                <dd>
                                    <a :href="`tel:${client.phone}`">{{ client.phone }}</a>
                                </dd>
                            </template>
                            <template v-if="client.country_code">
                                <dt>{{ t('clients.form.country') }}</dt>
                                <dd>{{ labels.country(client.country_code) }}</dd>
                            </template>
                            <template v-if="client.timezone">
                                <dt>{{ t('clients.form.timezone') }}</dt>
                                <dd>
                                    <span class="font-mono text-xs">{{ client.timezone }}</span>
                                    <span v-if="clientLocalTime" class="block text-xs text-ink-3">
                                        {{ t('clients.profile.localTime') }}: {{ clientLocalTime }}
                                    </span>
                                </dd>
                            </template>
                            <template v-if="client.preferred_locale">
                                <dt>{{ t('clients.form.language') }}</dt>
                                <dd>{{ labels.languageName(client.preferred_locale) }}</dd>
                            </template>
                            <dt>{{ t('clients.profile.created') }}</dt>
                            <dd>{{ formatDate(client.created_at?.slice(0, 10), locale, 'medium') }}</dd>
                        </dl>
                    </section>

                    <ClientPortalCard
                        :key="`${client.status}-${client.email}`"
                        :client-id="client.id"
                        :client-status="client.status"
                    />

                    <section class="card">
                        <div class="card-head">
                            <h2>{{ t('clients.manage.title') }}</h2>
                        </div>
                        <div class="card-body manage-actions">
                            <div>
                                <RouterLink
                                    :to="{ name: 'clients.edit', params: { id: client.id } }"
                                    class="btn btn-sm"
                                    v-tip="t('tips.clients.manage.edit')"
                                    ><AppIcon name="edit" />{{ t('clients.manage.edit') }}</RouterLink
                                >
                                <p>{{ t('clients.manage.editHint') }}</p>
                            </div>
                            <div>
                                <button
                                    type="button"
                                    class="btn btn-sm"
                                    @click="toggleArchive"
                                    v-tip="
                                        client.status === 'archived'
                                            ? t('tips.clients.restore')
                                            : t('tips.clients.archive')
                                    "
                                >
                                    <AppIcon :name="client.status === 'archived' ? 'unarchive' : 'archive'" />
                                    {{ client.status === 'archived' ? t('clients.restore') : t('clients.archive') }}
                                </button>
                                <p>
                                    {{
                                        client.status === 'archived'
                                            ? t('clients.manage.restoreHint')
                                            : t('clients.manage.archiveHint')
                                    }}
                                </p>
                            </div>
                            <div v-if="auth.isOwner" class="danger">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-danger"
                                    @click="deleteDialog.open()"
                                    v-tip="t('tips.clients.deletePermanently')"
                                >
                                    <AppIcon name="delete" />
                                    {{ t('clients.deletePermanently') }}
                                </button>
                                <p>{{ t('clients.manage.deleteHint') }}</p>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </template>

        <!-- Birth data and chart: on a laptop the wheel beside the birth data and the tables -->
        <div v-else-if="tab === 'chart'" class="space-y-4">
            <NatalChart
                v-if="chart"
                :chart="chart"
                :name="client.full_name"
                selectable
                split
                :busy="switchingHouses"
                :pdf="`/clients/${client.id}/chart/pdf`"
                @house-system="changeHouseSystem"
            >
                <template #lead>
                    <BirthDetailsCard :birth="birth" :edit-to="{ name: 'clients.edit', params: { id: client.id } }" />
                </template>
            </NatalChart>
            <template v-else>
                <BirthDetailsCard :birth="birth" :edit-to="{ name: 'clients.edit', params: { id: client.id } }" />
                <section v-if="chartState !== 'idle'" class="card">
                    <div class="card-head">
                        <h2>{{ t('chart.title') }}</h2>
                    </div>
                    <div class="card-body">
                        <p v-if="chartState === 'loading'" class="text-ink-3" role="status">
                            {{ t('chart.loading') }}
                        </p>
                        <div v-else-if="chartState === 'failed'" class="notice n-warn" role="alert">
                            {{ t('chart.unavailable') }}
                        </div>
                    </div>
                </section>
            </template>
        </div>

        <!-- Transits -->
        <TransitsPanel
            v-else-if="tab === 'transits'"
            :endpoint="`/clients/${client.id}/transits`"
            :name="client.full_name"
            :at="transitMoment"
            :edit-to="{ name: 'clients.edit', params: { id: client.id } }"
            split
            @update:at="setTransitMoment"
        />

        <!-- Synastry and the composite -->
        <SynastryPanel
            v-else-if="tab === 'synastry'"
            :key="client.id"
            :client="{ id: client.id, full_name: client.full_name }"
            :other="synastryWith"
            :view="synastryView"
            @update:other="(value) => setSynastry({ with: value })"
            @update:view="(value) => setSynastry({ view: value === 'composite' ? value : undefined })"
            @open-tab="goToTab"
        />

        <!-- Consultations -->
        <section v-else-if="tab === 'consultations'" class="card">
            <div class="card-head">
                <h2>{{ t('clients.profile.tabs.consultations') }}</h2>
                <RouterLink
                    :to="{ name: 'consultations.create', query: { client: client.id } }"
                    class="btn btn-sm btn-primary right"
                    :aria-label="t('consultations.new')"
                    v-tip="t('tips.consultations.add')"
                    ><AppIcon name="addConsultation" />{{ t('consultations.add') }}</RouterLink
                >
            </div>
            <div class="overflow-x-auto">
                <ConsultationsTable v-if="consultations?.length" :consultations="consultations" :show-client="false" />
                <p v-else-if="consultations" class="empty">{{ t('consultations.emptyClient') }}</p>
                <p v-else class="p-6 text-ink-3">{{ t('common.loading') }}</p>
            </div>
        </section>

        <!-- Notes -->
        <NotesPanel
            v-else-if="tab === 'notes'"
            :client-id="client.id"
            :consultations="consultations ?? []"
            @changed="refreshStats"
        />

        <!-- Files -->
        <section v-else-if="tab === 'files'" class="card">
            <div class="card-head">
                <h2>{{ t('files.title') }}</h2>
            </div>
            <div class="card-body">
                <AttachmentsPanel :client-id="client.id" @changed="refreshStats" />
            </div>
        </section>

        <!-- Tasks -->
        <TasksPanel
            v-else-if="tab === 'tasks'"
            :client="{ id: client.id, full_name: client.full_name }"
            @changed="refreshStats"
        />

        <!-- Related people -->
        <RelatedPeoplePanel v-else-if="tab === 'related'" :client-id="client.id" @changed="refreshStats" />

        <ClientDeleteDialog v-if="auth.isOwner" ref="deleteDialog" :client="client" @deleted="deleted" />
    </template>

    <p v-else class="text-ink-3">{{ t('common.loading') }}</p>
</template>
