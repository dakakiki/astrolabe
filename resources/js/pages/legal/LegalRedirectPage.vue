<script setup>
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';

import { legalUrl } from '@/lib/legal';

/**
 * The legal documents are read on the website (it shows the text this app serves). A link
 * to the app's own address (`/legal/terms?version=…#…`) opens there; the server does the
 * same for a full page load (`legal.website`).
 */
const { t } = useI18n();
const route = useRoute();

const target = computed(() =>
    legalUrl(route.params.document, {
        version: typeof route.query.version === 'string' ? route.query.version : null,
        hash: route.hash ? route.hash.slice(1) : null,
    }),
);

onMounted(() => window.location.replace(target.value));
</script>

<template>
    <main class="p-8 text-sm text-ink-2">
        <a :href="target">{{ t('legal.opening') }}</a>
    </main>
</template>
