<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/AppIcon.vue';
import { announcementTone, linkParts } from '@/lib/announcements';
import http from '@/lib/http';

/**
 * The operator's announcements (Admin → Announcements) above every screen of the app. Read
 * again every few minutes and when the tab comes back, so a new one appears without a
 * reload. Closing one closes it for this person on every device.
 */
const { t } = useI18n();

const POLL_MS = 5 * 60_000;

const announcements = ref([]);
let timer = null;

async function load() {
    if (document.visibilityState === 'hidden') return;

    try {
        const { data } = await http.get('/announcements');
        announcements.value = data.data;
    } catch {
        // A banner is never worth an error message; the next round tries again.
    }
}

async function dismiss(announcement) {
    announcements.value = announcements.value.filter((shown) => shown.id !== announcement.id);

    try {
        await http.post(`/announcements/${announcement.id}/dismissal`);
    } catch {
        // Gone for now; it comes back with the next round if the server did not keep it.
    }
}

onMounted(() => {
    load();
    timer = window.setInterval(load, POLL_MS);
    document.addEventListener('visibilitychange', load);
});

onBeforeUnmount(() => {
    window.clearInterval(timer);
    document.removeEventListener('visibilitychange', load);
});
</script>

<template>
    <div
        v-for="announcement in announcements"
        :key="announcement.id"
        class="notice mb-4 items-start"
        :class="announcementTone(announcement.tone)"
        role="status"
    >
        <AppIcon name="announcement" class="mt-0.5 shrink-0" />
        <p class="min-w-0 flex-1 whitespace-pre-line">
            <template v-for="(part, index) in linkParts(announcement.message)" :key="index">
                <a v-if="part.href" :href="part.href" target="_blank" rel="noopener noreferrer" class="underline">{{
                    part.text
                }}</a>
                <template v-else>{{ part.text }}</template>
            </template>
        </p>
        <button
            type="button"
            class="btn btn-ghost btn-sm -my-1 shrink-0"
            :aria-label="t('announcements.close')"
            @click="dismiss(announcement)"
            v-tip="t('tips.announcements.close')"
        >
            <AppIcon name="close" />
        </button>
    </div>
</template>
