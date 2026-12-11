<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, RouterView } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const auth = useAuthStore();

// Availability and Booking (Phase 9b) sit with the other things that shape the working day.
// Plan & billing (B1) is the owner's alone: members never see it.
const ALL_SECTIONS = [
    'profile',
    'practice',
    'subscription',
    'branding',
    'chart',
    'regional',
    'notifications',
    'availability',
    'booking',
    'security',
    'data',
];
const OWNER_ONLY = ['subscription'];
// A practice scheduled for deletion reaches only Plan & billing here (B2: a plan keeps it).
const OPEN_WHILE_CLOSING = ['subscription'];
const sections = computed(() =>
    ALL_SECTIONS.filter(
        (section) =>
            (auth.isOwner || !OWNER_ONLY.includes(section)) &&
            (!auth.workspace?.deletion || OPEN_WHILE_CLOSING.includes(section)),
    ),
);
const sectionIcons = {
    profile: 'profile',
    practice: 'practice',
    subscription: 'plan',
    branding: 'branding',
    chart: 'chart',
    regional: 'timezone',
    notifications: 'notificationsOn',
    availability: 'availability',
    booking: 'booking',
    security: 'security',
    data: 'data',
};
</script>

<template>
    <div class="page-head">
        <div class="eyebrow">{{ t('settings.eyebrow') }}</div>
        <h1>{{ t('settings.title') }}</h1>
        <div class="sub">{{ t('settings.sub') }}</div>
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-[220px_minmax(0,1fr)]">
        <div>
            <!-- The sections stay in view under the top bar (56px) as a long section scrolls -->
            <nav class="card subnav p-2 md:sticky md:top-[72px]" :aria-label="t('settings.title')">
                <RouterLink v-for="section in sections" :key="section" :to="{ name: `settings.${section}` }">
                    <AppIcon :name="sectionIcons[section]" />{{ t(`settings.sections.${section}`) }}
                </RouterLink>
            </nav>
        </div>
        <div class="max-w-3xl space-y-4">
            <RouterView />
        </div>
    </div>
</template>
