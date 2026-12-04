<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/AppIcon.vue';
import FormField from '@/components/FormField.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import { useForm } from '@/composables/useForm';
import { ANNOUNCEMENT_TONES, announcementStateTone, announcementTone, linkParts } from '@/lib/announcements';
import { formatDateTime, toLocalInput } from '@/lib/datetime';
import http from '@/lib/http';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

/**
 * Admin → Announcements: a banner for every astrologer in the app — maintenance, news —
 * from a start (now when empty) until an end (until removed when empty). Times on the
 * operator's own clock. A person who closed it does not see it again, also after a change.
 */
const { t, locale } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();

const BLANK = { message: '', tone: 'info', starts_at: '', ends_at: '' };

const announcements = ref(null);
const meta = ref(null);
const editing = ref(null);
const form = useForm({ ...BLANK });

const zone = computed(() => auth.user?.timezone || 'UTC');
const maxLength = computed(() => meta.value?.max_length ?? 500);
const when = (iso) => (iso ? formatDateTime(iso, locale.value, zone.value) : '');

async function load(page = 1) {
    try {
        const { data } = await http.get('/admin/announcements', { params: { page } });
        announcements.value = data.data;
        meta.value = data.meta;
    } catch {
        toast.error(t('errors.generic'));
    }
}

function edit(announcement) {
    editing.value = announcement;
    form.reset({
        message: announcement.message,
        tone: announcement.tone,
        starts_at: toLocalInput(new Date(announcement.starts_at), zone.value),
        ends_at: announcement.ends_at ? toLocalInput(new Date(announcement.ends_at), zone.value) : '',
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function stopEditing() {
    editing.value = null;
    form.reset({ ...BLANK });
}

async function save() {
    await form
        .submit(async (data) => {
            const payload = {
                message: data.message,
                tone: data.tone,
                starts_at: data.starts_at || null,
                ends_at: data.ends_at || null,
                timezone: zone.value,
            };

            if (editing.value) {
                await http.put(`/admin/announcements/${editing.value.id}`, payload);
                toast.success(t('admin.announcements.saved'));
            } else {
                await http.post('/admin/announcements', payload);
                toast.success(t('admin.announcements.published'));
            }

            stopEditing();
            await load(meta.value?.current_page ?? 1);
        })
        .catch(() => {});
}

async function remove(announcement) {
    if (!window.confirm(t('admin.announcements.confirmRemove'))) return;

    try {
        await http.delete(`/admin/announcements/${announcement.id}`);
        toast.success(t('admin.announcements.removed'));
        if (editing.value?.id === announcement.id) stopEditing();
        await load(meta.value?.current_page ?? 1);
    } catch {
        toast.error(t('errors.generic'));
    }
}

onMounted(() => load());
</script>

<template>
    <div class="page-head">
        <div class="eyebrow">{{ t('admin.badge') }}</div>
        <h1>{{ t('admin.announcements.title') }}</h1>
        <div class="sub">{{ t('admin.announcements.sub') }}</div>
    </div>

    <section class="card mb-4">
        <div class="card-head">
            <h2>{{ editing ? t('admin.announcements.editTitle') : t('admin.announcements.newTitle') }}</h2>
        </div>
        <form class="card-body" novalidate @submit.prevent="save">
            <FormField
                v-slot="{ id, aria }"
                :label="t('admin.announcements.message')"
                :hint="t('admin.announcements.messageHint', { count: maxLength - form.data.message.length })"
                :error="form.errors.value.message"
            >
                <textarea
                    :id="id"
                    v-model="form.data.message"
                    v-bind="aria"
                    class="input"
                    rows="3"
                    :maxlength="maxLength"
                ></textarea>
            </FormField>

            <FormField v-slot="{ id, aria }" :label="t('admin.announcements.tone')" :error="form.errors.value.tone">
                <select :id="id" v-model="form.data.tone" v-bind="aria" class="input md:max-w-xs">
                    <option v-for="tone in ANNOUNCEMENT_TONES" :key="tone" :value="tone">
                        {{ t(`admin.announcements.tones.${tone}`) }}
                    </option>
                </select>
            </FormField>

            <div class="grid grid-cols-1 gap-x-3 md:grid-cols-2">
                <FormField
                    v-slot="{ id, aria }"
                    :label="t('admin.announcements.startsAt')"
                    :hint="t('admin.announcements.startsAtHint', { zone })"
                    :error="form.errors.value.starts_at"
                >
                    <input :id="id" v-model="form.data.starts_at" v-bind="aria" class="input" type="datetime-local" />
                </FormField>
                <FormField
                    v-slot="{ id, aria }"
                    :label="t('admin.announcements.endsAt')"
                    :hint="t('admin.announcements.endsAtHint')"
                    :error="form.errors.value.ends_at"
                >
                    <input :id="id" v-model="form.data.ends_at" v-bind="aria" class="input" type="datetime-local" />
                </FormField>
            </div>

            <div v-if="form.data.message.trim()" class="field">
                <div class="label">{{ t('admin.announcements.preview') }}</div>
                <div class="notice items-start" :class="announcementTone(form.data.tone)">
                    <AppIcon name="announcement" class="mt-0.5 shrink-0" />
                    <p class="min-w-0 flex-1 whitespace-pre-line">
                        <template v-for="(part, index) in linkParts(form.data.message.trim())" :key="index">
                            <span v-if="part.href" class="underline">{{ part.text }}</span>
                            <template v-else>{{ part.text }}</template>
                        </template>
                    </p>
                </div>
            </div>

            <div class="form-actions">
                <button
                    v-if="editing"
                    type="button"
                    class="btn btn-ghost form-cancel"
                    @click="stopEditing"
                    v-tip="t('tips.admin.announcements.cancelEdit')"
                >
                    <AppIcon name="cancel" />
                    {{ t('common.cancel') }}
                </button>
                <button
                    type="submit"
                    class="btn btn-primary"
                    :disabled="form.processing.value || !form.data.message.trim()"
                    v-tip="editing ? t('tips.admin.announcements.save') : t('tips.admin.announcements.publish')"
                >
                    <AppIcon :name="editing ? 'save' : 'send'" />
                    {{ editing ? t('admin.announcements.save') : t('admin.announcements.publish') }}
                </button>
            </div>
        </form>
    </section>

    <p v-if="announcements && announcements.length === 0" class="text-ink-3">{{ t('admin.announcements.empty') }}</p>
    <div v-else-if="announcements" class="space-y-3">
        <article v-for="announcement in announcements" :key="announcement.id" class="card">
            <div class="card-head flex-wrap">
                <span class="badge" :class="announcementStateTone(announcement.state)">{{
                    t(`admin.announcements.states.${announcement.state}`)
                }}</span>
                <span class="badge" :class="announcement.tone === 'warning' ? 'b-warn' : ''">{{
                    t(`admin.announcements.tones.${announcement.tone}`)
                }}</span>
                <span class="right flex gap-1">
                    <button
                        type="button"
                        class="btn btn-ghost btn-sm"
                        @click="edit(announcement)"
                        v-tip="t('tips.admin.announcements.edit')"
                    >
                        <AppIcon name="edit" />
                        {{ t('common.edit') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-ghost btn-sm text-danger"
                        @click="remove(announcement)"
                        v-tip="t('tips.admin.announcements.remove')"
                    >
                        <AppIcon name="delete" />
                        {{ t('admin.announcements.remove') }}
                    </button>
                </span>
            </div>
            <div class="card-body space-y-2">
                <p class="whitespace-pre-line">{{ announcement.message }}</p>
                <dl class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-ink-3">
                    <div>
                        <dt class="inline">{{ t('admin.announcements.shows') }}:</dt>
                        <dd class="ml-1 inline">
                            {{
                                announcement.ends_at
                                    ? t('admin.announcements.between', {
                                          start: when(announcement.starts_at),
                                          end: when(announcement.ends_at),
                                      })
                                    : t('admin.announcements.from', { start: when(announcement.starts_at) })
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="inline">{{ t('admin.announcements.closedBy') }}:</dt>
                        <dd class="ml-1 inline">{{ announcement.dismissed }}</dd>
                    </div>
                    <div v-if="announcement.author">
                        <dt class="inline">{{ t('admin.announcements.author') }}:</dt>
                        <dd class="ml-1 inline">{{ announcement.author.name }}</dd>
                    </div>
                </dl>
            </div>
        </article>
        <div v-if="meta && meta.last_page > 1" class="card">
            <PaginationBar :meta="meta" @page="load" />
        </div>
    </div>
    <p v-else class="text-ink-3">{{ t('admin.common.loading') }}</p>
</template>
