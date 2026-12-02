<script setup>
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import { useToastStore } from '@/stores/toast';

const { t } = useI18n();
const toast = useToastStore();
</script>

<template>
    <div class="toast-host" role="status" aria-live="polite">
        <div
            v-for="item in toast.toasts"
            :key="item.id"
            class="toast"
            :class="{ 'is-error': item.kind === 'error', 'flex flex-wrap items-center gap-x-3 gap-y-2': item.action }"
            @click="toast.dismiss(item.id)"
        >
            <template v-if="item.action">
                <span class="min-w-0 flex-1">{{ item.message }}</span>
                <!-- A refusal from the plan (B1) leads to where a plan is chosen. -->
                <RouterLink :to="item.action" class="btn btn-sm" v-tip="t('tips.subscription.open')"
                    ><AppIcon name="plan" />{{ t('subscription.open') }}</RouterLink
                >
            </template>
            <template v-else>{{ item.message }}</template>
        </div>
    </div>
</template>
