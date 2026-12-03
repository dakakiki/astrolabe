<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/AppIcon.vue';
import FormField from '@/components/FormField.vue';
import { useForm } from '@/composables/useForm';
import http from '@/lib/http';
import { claimEmail } from '@/lib/freemius';
import { legalUrl, versionsOf } from '@/lib/legal';
import { safeRedirect } from '@/router/guard';
import { useAuthStore } from '@/stores/auth';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const token = typeof route.query.invitation === 'string' ? route.query.invitation : '';
// Where the account was made for (a plan bought on the website, B2): back there once verified.
const redirect = safeRedirect(route.query.redirect);
const back = redirect ? { redirect } : {};
// The address that plan was paid with: the account is made with it, so the plan finds it.
const paidWith = claimEmail(redirect);

const form = useForm({
    name: '',
    email: paidWith,
    workspace_name: '',
    password: '',
    password_confirmation: '',
});

/*
 * The server says whether accounts are by invitation ("invite" mode) and, for
 * the link in the invitation email, whether it still works and for which
 * address. With open registration a link that no longer works is simply ignored.
 */
const mode = ref(null);
const invitation = ref(null);
const invited = computed(() => invitation.value?.status === 'valid');
const loadFailed = ref(false);
// The Terms, the DPA and the privacy policy in force, accepted in exactly these versions (Phase 8c).
const legal = ref([]);
const acceptTerms = ref(false);

onMounted(async () => {
    try {
        const { data } = await http.get('/auth/registration', { params: token ? { invitation: token } : {} });
        mode.value = data.data.mode;
        invitation.value = data.data.invitation;
        legal.value = data.data.legal ?? [];

        if (invitation.value?.status === 'valid') {
            form.data.email = invitation.value.email;
        }
    } catch {
        loadFailed.value = true;
    }
});

/** Why the form is not shown: no link, or a link that no longer works. */
const blocked = computed(() => {
    if (mode.value !== 'invite') {
        return null;
    }

    return invitation.value?.status === 'valid' ? null : (invitation.value?.status ?? 'missing');
});

async function submit() {
    await form
        .submit((data) =>
            auth.register({
                ...data,
                invitation: token || undefined,
                accept_terms: acceptTerms.value,
                legal: versionsOf(legal.value),
                // The account starts in the browser's time zone and the current language.
                timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
                locale: locale.value,
            }),
        )
        .catch(() => {});

    if (auth.isAuthenticated) {
        router.replace({ name: 'verify-email', query: back });
    } else if (form.errors.value.accept_terms) {
        // A document may have changed while the form was open: show the current versions.
        acceptTerms.value = false;
        await reloadLegal();
    }
}

async function reloadLegal() {
    try {
        const { data } = await http.get('/legal');
        legal.value = data.data;
    } catch {
        // The form keeps the versions it had; the server will say so again.
    }
}
</script>

<template>
    <h2>{{ t('auth.register.title') }}</h2>

    <p v-if="loadFailed" class="notice n-warn">{{ t('errors.generic') }}</p>

    <template v-else-if="mode === null">
        <div class="sub">{{ t('common.loading') }}</div>
    </template>

    <template v-else-if="blocked">
        <div class="notice n-info mb-4">
            {{ t(`auth.register.invitation.${blocked}`) }}
        </div>
    </template>

    <template v-else>
        <div class="sub">
            {{ invited ? t('auth.register.invitedSub') : t('auth.register.sub') }}
        </div>

        <form novalidate @submit.prevent="submit">
            <p v-if="form.errors.value.invitation" class="notice n-warn mb-4" role="alert">
                {{ form.errors.value.invitation }}
            </p>
            <p v-if="form.errors.value.registration" class="notice n-warn mb-4" role="alert">
                {{ form.errors.value.registration }}
            </p>
            <FormField v-slot="{ id, aria }" :label="t('auth.fields.name')" :error="form.errors.value.name">
                <input :id="id" v-model="form.data.name" v-bind="aria" class="input" autocomplete="name" required />
            </FormField>
            <FormField
                v-slot="{ id, aria }"
                :label="t('auth.fields.email')"
                :error="form.errors.value.email"
                :hint="
                    invited
                        ? t('auth.register.emailFromInvitation')
                        : paidWith
                          ? t('auth.register.emailFromPurchase')
                          : null
                "
            >
                <input
                    :id="id"
                    v-model="form.data.email"
                    v-bind="aria"
                    class="input"
                    type="email"
                    autocomplete="email"
                    :readonly="invited"
                    required
                />
            </FormField>
            <FormField
                v-slot="{ id, aria }"
                :label="`${t('auth.fields.practiceName')} (${t('common.optional')})`"
                :error="form.errors.value.workspace_name"
                :hint="t('auth.register.practiceHint')"
            >
                <input
                    :id="id"
                    v-model="form.data.workspace_name"
                    v-bind="aria"
                    class="input"
                    autocomplete="organization"
                />
            </FormField>
            <FormField
                v-slot="{ id, aria }"
                :label="t('auth.fields.password')"
                :error="form.errors.value.password"
                :hint="t('auth.register.passwordHint')"
            >
                <input
                    :id="id"
                    v-model="form.data.password"
                    v-bind="aria"
                    class="input"
                    type="password"
                    autocomplete="new-password"
                    required
                />
            </FormField>
            <FormField v-slot="{ id, aria }" :label="t('auth.fields.passwordConfirmation')">
                <input
                    :id="id"
                    v-model="form.data.password_confirmation"
                    v-bind="aria"
                    class="input"
                    type="password"
                    autocomplete="new-password"
                    required
                />
            </FormField>
            <div class="field">
                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="acceptTerms"
                        type="checkbox"
                        class="mt-1"
                        :aria-invalid="Boolean(form.errors.value.accept_terms)"
                        aria-describedby="accept-terms-error"
                    />
                    <i18n-t keypath="auth.register.acceptTerms" tag="span">
                        <template #terms>
                            <a :href="legalUrl('terms')" target="_blank" rel="noopener">{{
                                t('legal.documents.terms')
                            }}</a>
                        </template>
                        <template #dpa>
                            <a :href="legalUrl('dpa')" target="_blank" rel="noopener">{{ t('legal.documents.dpa') }}</a>
                        </template>
                        <template #privacy>
                            <a :href="legalUrl('privacy')" target="_blank" rel="noopener">{{
                                t('legal.documents.privacy')
                            }}</a>
                        </template>
                    </i18n-t>
                </label>
                <div v-if="form.errors.value.accept_terms" id="accept-terms-error" class="error" role="alert">
                    {{ form.errors.value.accept_terms }}
                </div>
            </div>
            <button
                class="btn btn-primary w-full"
                type="submit"
                :disabled="form.processing.value || !acceptTerms"
                v-tip="t('tips.auth.register.submit')"
            >
                <AppIcon name="register" />
                {{ t('auth.register.submit') }}
            </button>
        </form>
    </template>

    <div class="auth-alt">
        {{ t('auth.register.haveAccount') }}
        <RouterLink :to="{ name: 'login', query: back }">{{ t('auth.register.login') }}</RouterLink>
    </div>
</template>
