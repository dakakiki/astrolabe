<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import PaymentForm from '@/components/PaymentForm.vue';
import { formatDateTime } from '@/lib/datetime';
import http from '@/lib/http';
import { useAuthStore } from '@/stores/auth';

/**
 * Records or corrects a payment on a page of its own (docs/spec/02, "Plaćanja"), as every add
 * and edit form: from the payments page's "Record payment" (any client, or the one the list is
 * filtered to: ?client=), a consultation waiting on payment (?consultation=) or a row's Edit.
 * Saving or cancelling goes back to the list as it was left.
 */
const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const paymentId = computed(() => (route.params.id ? Number(route.params.id) : null));

const payment = ref(null);
const consultation = ref(null);
const client = ref(null);
const loaded = ref(false);
const notFound = ref(false);

onMounted(async () => {
    try {
        if (paymentId.value) {
            payment.value = (await http.get(`/payments/${paymentId.value}`)).data.data;
        } else if (Number(route.query.consultation)) {
            consultation.value = (await http.get(`/consultations/${Number(route.query.consultation)}`)).data.data;
            client.value = consultation.value.client ?? null;
        } else if (Number(route.query.client)) {
            const found = (await http.get(`/clients/${Number(route.query.client)}`)).data.data;
            client.value = { id: found.id, full_name: found.full_name };
        }
    } catch {
        notFound.value = true;
    }
    loaded.value = true;
});

// Whom and what the payment is for, under the title: the list beside the form showed it before.
const about = computed(() => {
    const c = consultation.value;
    if (!c) return client.value?.full_name ?? '';
    const title = c.title ?? c.service?.name ?? t('consultations.untitled');
    const date = c.starts_at
        ? formatDateTime(c.starts_at, locale.value, auth.user?.timezone, { dateStyle: 'medium' })
        : null;

    return [c.client?.full_name, title, date].filter(Boolean).join(' · ');
});

/** Back to the payments list, with its tab and client as they were when the form opened. */
function back() {
    if (window.history.state?.back?.startsWith('/payments')) {
        router.back();
    } else {
        router.push({ name: 'payments.index' });
    }
}
</script>

<template>
    <div class="page-head">
        <nav class="eyebrow crumbs" :aria-label="t('common.breadcrumb')">
            <RouterLink :to="{ name: 'payments.index' }">{{ t('payments.title') }}</RouterLink>
        </nav>
        <h1>{{ paymentId ? t('payments.form.editTitle') : t('payments.form.newTitle') }}</h1>
        <div v-if="about" class="sub">{{ about }}</div>
    </div>

    <p v-if="notFound" class="text-ink-3">{{ t('notFound.title') }}</p>
    <!-- As narrow as the form needs, under the other forms' max-w-4xl -->
    <div v-else-if="loaded" class="max-w-2xl">
        <PaymentForm
            :payment="payment"
            :consultation="consultation"
            :client="client"
            closable
            page
            @saved="back"
            @cancel="back"
        />
    </div>
</template>
