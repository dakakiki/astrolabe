<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import { formatDateTime } from '@/lib/datetime';
import { formatBytes } from '@/lib/files';
import { formatRelative } from '@/lib/format';
import http from '@/lib/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

/**
 * Admin → Deletions & exports: practices scheduled for deletion (by the owner, or by the
 * sweep after 90 read-only days), read-only practices and the day the sweep schedules
 * theirs, and the practice exports still kept. Names, dates and states only; what
 * happened earlier is in the audit log.
 */
const { t, locale } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();

const EXPORT_TONES = { pending: 'b-info', ready: 'b-ok', failed: 'b-danger' };

const data = ref(null);

const zone = computed(() => auth.user?.timezone || 'UTC');
const when = (iso) => (iso ? formatDateTime(iso, locale.value, zone.value) : '—');
const day = (iso) => (iso ? formatDateTime(iso, locale.value, zone.value, { dateStyle: 'medium' }) : '—');
const relative = (iso) => (iso ? formatRelative(iso, locale.value) : '');
const bytes = (value) => (value === null || value === undefined ? '—' : formatBytes(value, locale.value));

onMounted(async () => {
    try {
        data.value = (await http.get('/admin/data-requests')).data.data;
    } catch {
        toast.error(t('errors.generic'));
    }
});
</script>

<template>
    <div class="page-head">
        <div class="eyebrow">{{ t('admin.badge') }}</div>
        <h1>{{ t('admin.dataRequests.title') }}</h1>
        <div class="sub">{{ t('admin.dataRequests.sub') }}</div>
    </div>

    <p v-if="!data" class="text-ink-3">{{ t('admin.common.loading') }}</p>
    <template v-else>
        <section class="card mb-4">
            <div class="card-head">
                <h2>{{ t('admin.dataRequests.deletions.title') }}</h2>
                <span class="count">{{ data.deletions.length }}</span>
            </div>
            <p v-if="data.deletions.length === 0" class="card-body text-ink-3">
                {{ t('admin.dataRequests.deletions.empty') }}
            </p>
            <div v-else class="overflow-x-auto">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('admin.dataRequests.columns.practice') }}</th>
                            <th scope="col">{{ t('admin.dataRequests.columns.asked') }}</th>
                            <th scope="col">{{ t('admin.dataRequests.columns.deletesOn') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in data.deletions" :key="row.practice.id" class="cursor-default!">
                            <td>
                                {{ row.practice.name }}
                                <RouterLink
                                    v-if="row.owner"
                                    :to="{ name: 'admin.astrologer', params: { id: row.owner.id } }"
                                    class="block text-xs hover:underline"
                                    >{{ row.owner.name }} · {{ row.owner.email }}</RouterLink
                                >
                            </td>
                            <td class="text-xs">
                                {{ when(row.requested_at) }}
                                <span class="block text-ink-3">
                                    {{
                                        row.by_system
                                            ? t('admin.dataRequests.deletions.bySystem')
                                            : t('admin.dataRequests.deletions.byPerson', {
                                                  name: row.requested_by?.name ?? t('admin.feedback.deletedAccount'),
                                              })
                                    }}
                                </span>
                            </td>
                            <td class="text-xs">
                                {{ day(row.deletes_at) }}
                                <span class="block text-ink-3">{{ relative(row.deletes_at) }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card mb-4">
            <div class="card-head">
                <h2>{{ t('admin.dataRequests.readOnly.title') }}</h2>
                <span class="count">{{ data.read_only.length }}</span>
            </div>
            <p class="card-body pb-0 text-xs text-ink-3">{{ t('admin.dataRequests.readOnly.sub') }}</p>
            <p v-if="data.read_only.length === 0" class="card-body text-ink-3">
                {{ t('admin.dataRequests.readOnly.empty') }}
            </p>
            <div v-else class="overflow-x-auto">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('admin.dataRequests.columns.practice') }}</th>
                            <th scope="col">{{ t('admin.dataRequests.columns.readOnlySince') }}</th>
                            <th scope="col">{{ t('admin.dataRequests.columns.scheduledOn') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in data.read_only" :key="row.practice.id" class="cursor-default!">
                            <td>
                                {{ row.practice.name }}
                                <RouterLink
                                    v-if="row.owner"
                                    :to="{ name: 'admin.astrologer', params: { id: row.owner.id } }"
                                    class="block text-xs hover:underline"
                                    >{{ row.owner.name }} · {{ row.owner.email }}</RouterLink
                                >
                            </td>
                            <td class="text-xs">{{ day(row.read_only_since) }}</td>
                            <td class="text-xs">
                                {{ day(row.deletion_scheduled_on) }}
                                <span class="block text-ink-3">{{ relative(row.deletion_scheduled_on) }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>{{ t('admin.dataRequests.exports.title') }}</h2>
                <span class="count">{{ data.exports.length }}</span>
            </div>
            <p v-if="data.exports.length === 0" class="card-body text-ink-3">
                {{ t('admin.dataRequests.exports.empty') }}
            </p>
            <div v-else class="overflow-x-auto">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('admin.dataRequests.columns.practice') }}</th>
                            <th scope="col">{{ t('admin.dataRequests.columns.state') }}</th>
                            <th scope="col" class="hidden md:table-cell">
                                {{ t('admin.dataRequests.columns.asked') }}
                            </th>
                            <th scope="col" class="hidden md:table-cell">
                                {{ t('admin.dataRequests.columns.size') }}
                            </th>
                            <th scope="col">{{ t('admin.dataRequests.columns.keptUntil') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in data.exports" :key="row.id" class="cursor-default!">
                            <td>
                                {{ row.practice?.name ?? '—' }}
                                <RouterLink
                                    v-if="row.requested_by"
                                    :to="{ name: 'admin.astrologer', params: { id: row.requested_by.id } }"
                                    class="block text-xs hover:underline"
                                    >{{ row.requested_by.name }} · {{ row.requested_by.email }}</RouterLink
                                >
                            </td>
                            <td>
                                <span class="badge" :class="EXPORT_TONES[row.status]">{{
                                    t(`admin.dataRequests.exports.statuses.${row.status}`)
                                }}</span>
                            </td>
                            <td class="hidden text-xs md:table-cell">{{ when(row.created_at) }}</td>
                            <td class="hidden text-xs md:table-cell">{{ bytes(row.file_size) }}</td>
                            <td class="text-xs">{{ when(row.expires_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <p class="mt-4 text-xs text-ink-3">{{ t('admin.dataRequests.history') }}</p>
    </template>
</template>
