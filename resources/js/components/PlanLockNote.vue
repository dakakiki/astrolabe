<script setup>
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import { PLAN_ROUTE } from '@/lib/subscription';
import { useAuthStore } from '@/stores/auth';

/**
 * A feature the practice's plan does not include (B1, docs/spec/07: "a feature the plan lacks
 * is shown with the plan's mark and leads to Billing"). `reason` is featureLock()'s: 'plan'
 * says `message`, 'readOnly' that the practice is read-only. The owner gets the way to
 * Plan & billing; anyone else learns that the owner chooses the plan.
 */
defineProps({
    reason: { type: String, required: true },
    message: { type: String, required: true },
});

const { t } = useI18n();
const auth = useAuthStore();
</script>

<template>
    <div class="notice n-info flex-wrap items-center">
        <AppIcon name="locked" />
        <span class="min-w-0 flex-1">
            {{ reason === 'readOnly' ? t('subscription.locks.readOnly') : message }}
            <template v-if="!auth.isOwner">{{ t('subscription.banner.askOwner') }}</template>
        </span>
        <RouterLink v-if="auth.isOwner" :to="PLAN_ROUTE" class="btn btn-sm" v-tip="t('tips.subscription.open')">
            <AppIcon name="plan" />
            {{ t('subscription.open') }}
        </RouterLink>
    </div>
</template>
