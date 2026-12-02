<script setup>
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/AppIcon.vue';
import FormField from '@/components/FormField.vue';
import http, { validationErrors } from '@/lib/http';
import { useToastStore } from '@/stores/toast';

/**
 * An account-help action in the admin (Phase 8c): says what will happen, asks
 * for a reason, and — when the server answers 423 — for the operator's password
 * again, then repeats the action. `open({ title, body, submit, icon, reasonRequired,
 * danger, choice, run })`, where `run(reason, chosen)` makes the request and `icon` names the
 * submit button's icon (lib/icons.js). `choice` — `{ name, label, options: [{ value, label }], value }`
 * — adds one pick-one question before the reason (the days of a trial extension, B1); a
 * validation error for `name` shows under it.
 */
const emit = defineEmits(['done']);

const { t } = useI18n();
const toast = useToastStore();

const dialog = ref(null);
const reasonInput = ref(null);
const passwordInput = ref(null);

const action = ref(null);
const reason = ref('');
const chosen = ref(null);
const password = ref('');
const needsPassword = ref(false);
const busy = ref(false);
const errors = ref({});

async function open(options) {
    action.value = options;
    reason.value = '';
    chosen.value = options.choice?.value ?? options.choice?.options?.[0]?.value ?? null;
    password.value = '';
    needsPassword.value = false;
    errors.value = {};
    dialog.value.showModal();
    await nextTick();
    reasonInput.value?.focus();
}

function close() {
    dialog.value.close();
}

async function submit() {
    busy.value = true;
    errors.value = {};

    try {
        if (needsPassword.value) {
            await http.post('/auth/user/confirm-password', { password: password.value });
        }

        const result = await action.value.run(reason.value.trim() || null, chosen.value);
        close();
        emit('done', result);
    } catch (error) {
        const status = error.response?.status;

        if (status === 423) {
            needsPassword.value = true;
            await nextTick();
            passwordInput.value?.focus();
        } else if (status === 422) {
            errors.value = validationErrors(error) ?? {};
        } else {
            toast.error(error.response?.data?.message ?? t('errors.generic'));
        }
    } finally {
        busy.value = false;
    }
}

defineExpose({ open });
</script>

<template>
    <dialog ref="dialog" class="dialog" aria-labelledby="admin-action-title">
        <form v-if="action" novalidate @submit.prevent="submit">
            <div class="card-head">
                <h2 id="admin-action-title" :class="{ 'text-danger': action.danger }">{{ action.title }}</h2>
            </div>
            <div class="card-body space-y-3">
                <p>{{ action.body }}</p>
                <fieldset v-if="action.choice" class="field">
                    <legend class="label">{{ action.choice.label }}</legend>
                    <div class="flex flex-wrap gap-x-4 gap-y-2">
                        <label
                            v-for="option in action.choice.options"
                            :key="option.value"
                            class="flex items-center gap-1.5 text-sm"
                        >
                            <input v-model="chosen" type="radio" name="admin-action-choice" :value="option.value" />
                            {{ option.label }}
                        </label>
                    </div>
                    <div v-if="errors[action.choice.name]" class="error">{{ errors[action.choice.name] }}</div>
                </fieldset>
                <FormField
                    v-slot="{ id, aria }"
                    :label="t('admin.common.reason')"
                    :hint="action.reasonRequired ? t('admin.common.reasonHint') : t('admin.common.reasonOptionalHint')"
                    :error="errors.reason"
                >
                    <textarea
                        :id="id"
                        ref="reasonInput"
                        v-model="reason"
                        v-bind="aria"
                        class="input"
                        rows="3"
                        maxlength="500"
                    />
                </FormField>
                <FormField
                    v-if="needsPassword"
                    v-slot="{ id, aria }"
                    :label="t('admin.common.password')"
                    :hint="t('admin.common.passwordHint')"
                    :error="errors.password"
                >
                    <input
                        :id="id"
                        ref="passwordInput"
                        v-model="password"
                        v-bind="aria"
                        class="input"
                        type="password"
                        autocomplete="current-password"
                    />
                </FormField>
                <div class="form-actions">
                    <button
                        type="button"
                        class="btn btn-ghost form-cancel"
                        v-tip="t('tips.common.cancel')"
                        @click="close"
                    >
                        <AppIcon name="cancel" />{{ t('common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        class="btn"
                        :class="action.danger ? 'btn-danger' : 'btn-primary'"
                        v-tip="t('tips.admin.actionSubmit')"
                        :disabled="busy || (action.reasonRequired && !reason.trim()) || (needsPassword && !password)"
                    >
                        <AppIcon :name="action.icon ?? 'confirm'" />
                        {{ action.submit }}
                    </button>
                </div>
            </div>
        </form>
    </dialog>
</template>
