<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import PracticeExportCard from '@/components/PracticeExportCard.vue';
import { formatDateTime } from '@/lib/datetime';
import { billingMessage } from '@/lib/freemius';
import http from '@/lib/http';
import { deletionNeedsPlan, PLAN_ROUTE } from '@/lib/subscription';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

/**
 * The closing screen of a practice scheduled for deletion (Phase 8b): when it
 * goes, and — for the owner — cancelling and downloading an export. Every
 * other screen leads here until the deletion is cancelled or carried out.
 *
 * A deletion scheduled because the practice stayed read-only without a plan
 * (B1) is called off only by a plan: the owner is offered Plan & billing,
 * which stays open while the practice is closing (B2), instead of "Cancel".
 */
const { t, locale } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const router = useRouter();

const busy = ref(false);
const needsPlan = computed(() => deletionNeedsPlan(auth.workspace));

const deletesOn = computed(() =>
    auth.workspace?.deletion
        ? formatDateTime(auth.workspace.deletion.deletes_at, locale.value, auth.user?.timezone || 'UTC', {
              dateStyle: 'long',
          })
        : '',
);

async function cancel() {
    busy.value = true;

    try {
        const { data } = await http.delete('/workspace/deletion');
        auth.workspace = data.data;
        toast.success(t('practiceDeletion.cancelled'));
        router.push({ name: 'dashboard' });
    } catch (error) {
        // 409: only a plan calls off this deletion — the server says so.
        toast.error(error?.response?.status === 409 ? billingMessage(error, t('errors.generic')) : t('errors.generic'));
    } finally {
        busy.value = false;
    }
}

async function signOut() {
    await auth.logout();
    router.push({ name: 'login' });
}
</script>

<template>
    <div class="eyebrow text-danger">{{ t('practiceDeletion.eyebrow') }}</div>
    <h2>{{ t('practiceDeletion.title', { practice: auth.workspace?.name, date: deletesOn }) }}</h2>
    <p class="sub">{{ needsPlan ? t('subscription.unpaidDeletion.intro') : t('practiceDeletion.intro') }}</p>

    <template v-if="auth.isOwner">
        <template v-if="needsPlan">
            <p class="mb-3 font-medium text-ink">{{ t('subscription.unpaidDeletion.title') }}</p>
            <RouterLink
                :to="PLAN_ROUTE"
                class="btn btn-primary mb-5 w-full"
                v-tip="t('tips.subscription.unpaidDeletion.choose')"
            >
                <AppIcon name="plan" />{{ t('subscription.unpaidDeletion.choose') }}
            </RouterLink>
        </template>
        <template v-else>
            <p class="mb-3">{{ t('practiceDeletion.ownerHint') }}</p>
            <button
                class="btn btn-primary mb-5 w-full"
                type="button"
                :disabled="busy"
                @click="cancel"
                v-tip="t('tips.practiceDeletion.cancel')"
            >
                <AppIcon name="reset" />
                {{ t('practiceDeletion.cancel') }}
            </button>
        </template>
        <PracticeExportCard class="mb-5" />
    </template>
    <p v-else class="mb-5 text-ink-3">
        {{ needsPlan ? t('subscription.unpaidDeletion.memberHint') : t('practiceDeletion.memberHint') }}
    </p>

    <button class="btn btn-ghost w-full" type="button" @click="signOut" v-tip="t('tips.practiceDeletion.signOut')">
        <AppIcon name="signOut" />{{ t('practiceDeletion.signOut') }}
    </button>
</template>
