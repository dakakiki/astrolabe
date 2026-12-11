<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { bookedInPortal, groupByDay, hasMoveRequest, monthShown, wallClock } from '@/lib/calendar';
import { serviceEdgeClass } from '@/lib/services';

/**
 * The month view: six weeks from Monday, up to three appointments a day and a
 * count of the rest beside the day's number. A day opens in the day view. Booking requests and what
 * was booked in the portal are marked as in the week (Phase 9b).
 * With `fit` (the height the page leaves for the calendar on a laptop) the six weeks share that
 * height, and a day shows as many appointments as its row has room for, at least one.
 */
const props = defineProps({
    days: { type: Array, required: true },
    /** Any day of the month shown; days of the months around it are dimmed. */
    month: { type: String, required: true },
    appointments: { type: Array, required: true },
    timeZone: { type: String, required: true },
    today: { type: String, required: true },
    conflicts: { type: Set, default: () => new Set() },
    selectedId: { type: Number, default: null },
    /** The calendar's height on a laptop, in px; none below 1024px. */
    fit: { type: Number, default: null },
});
const emit = defineEmits(['select', 'open-day']);

const { t, locale } = useI18n();

const shown = computed(() => monthShown(props.fit));

const byDay = computed(() =>
    Object.fromEntries(groupByDay(props.appointments, props.timeZone).map((group) => [group.date, group.appointments])),
);

const weekdays = computed(() =>
    props.days
        .slice(0, 7)
        .map((day) =>
            new Intl.DateTimeFormat(locale.value, { weekday: 'short', timeZone: 'UTC' }).format(
                new Date(`${day}T00:00:00Z`),
            ),
        ),
);

const pad = (value) => String(value).padStart(2, '0');
const clock = (appointment) => {
    const { minutes } = wallClock(appointment.starts_at, props.timeZone);
    return `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`;
};

// The event shows only the time and the name; a screen reader hears the rest.
const label = (appointment) =>
    appointment.moveOf
        ? t('calendar.moveTargetLabel', { time: clock(appointment), name: appointment.client?.full_name ?? '' })
        : [
              clock(appointment),
              appointment.client?.full_name,
              appointment.service?.name,
              hasMoveRequest(appointment)
                  ? t('appointments.moveRequestedBadge')
                  : appointment.status === 'scheduled'
                    ? null
                    : t(`appointmentStatuses.${appointment.status}`),
              bookedInPortal(appointment) ? t('calendar.portal') : null,
              props.conflicts.has(appointment.id) ? t('calendar.conflict') : null,
          ]
              .filter(Boolean)
              .join(', ');
</script>

<template>
    <div class="cal" :class="{ 'cal-month-fit': fit }">
        <div class="cal-head" style="grid-template-columns: repeat(7, minmax(0, 1fr))">
            <div v-for="name in weekdays" :key="name">{{ name }}</div>
        </div>
        <div class="cal-month">
            <div
                v-for="day in days"
                :key="day"
                class="cal-day"
                :class="{ 'is-outside': day.slice(0, 7) !== month.slice(0, 7), 'is-today': day === today }"
            >
                <div class="cal-day-top">
                    <button type="button" class="day-num" @click="emit('open-day', day)">
                        {{ Number(day.slice(8)) }}
                    </button>
                    <button
                        v-if="(byDay[day]?.length ?? 0) > shown"
                        type="button"
                        class="cal-more"
                        @click="emit('open-day', day)"
                    >
                        {{ t('calendar.more', { n: byDay[day].length - shown }) }}
                    </button>
                </div>
                <button
                    v-for="appointment in (byDay[day] ?? []).slice(0, shown)"
                    :key="appointment.id"
                    type="button"
                    class="cal-ev"
                    :class="[
                        serviceEdgeClass(appointment.service?.color),
                        {
                            'is-requested': appointment.status === 'requested',
                            'is-move-target': Boolean(appointment.moveOf),
                            'is-cancelled': appointment.status === 'cancelled',
                            'is-conflict': conflicts.has(appointment.id),
                            'is-selected': selectedId === (appointment.moveOf?.id ?? appointment.id),
                        },
                    ]"
                    :aria-label="label(appointment)"
                    :title="label(appointment)"
                    @click="emit('select', appointment.moveOf ?? appointment)"
                >
                    <span class="n"
                        >{{ clock(appointment) }}
                        <span v-if="bookedInPortal(appointment)" class="cal-src" aria-hidden="true">◇</span
                        >{{ appointment.client?.full_name }}</span
                    >
                </button>
            </div>
        </div>
    </div>
</template>
