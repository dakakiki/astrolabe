<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import FormField from '@/components/FormField.vue';
import { useForm } from '@/composables/useForm';
import http from '@/lib/http';
import { safeRedirect } from '@/router/guard';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const route = useRoute();
const router = useRouter();

/*
 * An account made to claim a plan bought on the website (B2) has somewhere to go back to. The
 * emailed link usually opens in another tab; when this one is looked at again and the address
 * is confirmed by then, it goes on there (the guard sends a verified account to `redirect`).
 */
const redirect = safeRedirect(route.query.redirect);

async function goOnIfVerified() {
    if (document.visibilityState !== 'visible') return;

    await auth.load({ force: true }).catch(() => {});
    if (auth.isVerified) router.replace(redirect);
}

onMounted(() => {
    if (redirect) document.addEventListener('visibilitychange', goOnIfVerified);
});
onBeforeUnmount(() => document.removeEventListener('visibilitychange', goOnIfVerified));

const resend = useForm({});
const changingEmail = ref(false);
const emailForm = useForm({ email: auth.user?.email ?? '' });

async function sendAgain() {
    await resend
        .submit(() => http.post('/auth/email/verification-notification'))
        .then(() => toast.success(t('auth.verify.resent')))
        .catch(() => {});
}

// Unverified users cannot reach Settings, so a mistyped address is fixed here.
async function updateEmail() {
    await emailForm
        .submit(async (data) => {
            await http.put('/auth/user/profile-information', { email: data.email });
            await auth.load({ force: true });
        })
        .then(() => {
            changingEmail.value = false;
            toast.success(t('auth.verify.resent'));
        })
        .catch(() => {});
}

async function signOut() {
    await auth.logout();
    router.push({ name: 'login', query: redirect ? { redirect } : {} });
}
</script>

<template>
    <h2>{{ t('auth.verify.title') }}</h2>
    <div class="sub">{{ t('auth.verify.sub', { email: auth.user?.email }) }}</div>

    <button
        class="btn btn-primary w-full"
        type="button"
        :disabled="resend.processing.value"
        @click="sendAgain"
        v-tip="t('tips.auth.verify.resend')"
    >
        <AppIcon name="send" />
        {{ t('auth.verify.resend') }}
    </button>

    <div class="divider" />

    <form v-if="changingEmail" novalidate @submit.prevent="updateEmail">
        <FormField v-slot="{ id, aria }" :label="t('auth.fields.email')" :error="emailForm.errors.value.email">
            <input
                :id="id"
                v-model="emailForm.data.email"
                v-bind="aria"
                class="input"
                type="email"
                autocomplete="email"
                required
            />
        </FormField>
        <div class="form-actions">
            <button
                class="btn btn-ghost form-cancel"
                type="button"
                @click="changingEmail = false"
                v-tip="t('tips.common.cancel')"
            >
                <AppIcon name="cancel" />{{ t('common.cancel') }}
            </button>
            <button
                class="btn"
                type="submit"
                :disabled="emailForm.processing.value"
                v-tip="t('tips.auth.verify.updateEmail')"
            >
                <AppIcon name="send" />
                {{ t('auth.verify.updateEmail') }}
            </button>
        </div>
    </form>

    <div class="flex items-center justify-between text-xs text-ink-3">
        <span v-if="!changingEmail">
            {{ t('auth.verify.wrongAddress') }}
            <button type="button" class="cursor-pointer text-link underline" @click="changingEmail = true">
                {{ t('auth.verify.changeEmail') }}
            </button>
        </span>
        <button type="button" class="ml-auto cursor-pointer text-link underline" @click="signOut">
            {{ t('auth.verify.signOut') }}
        </button>
    </div>
</template>
