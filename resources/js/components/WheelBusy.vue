<script setup>
/**
 * "Calculating…" over a chart wheel while it is calculated again (another house system, another
 * moment for the transits): a small pill in the middle of the dimmed wheel, so the card's head
 * keeps its place and does not wrap. Put it inside the `.wheel-wrap` and give that `is-busy`.
 * Screen readers hear the same words from a live region that is always there.
 */
defineProps({
    busy: { type: Boolean, default: false },
    label: { type: String, required: true },
});
</script>

<template>
    <span class="sr-only" role="status">{{ busy ? label : '' }}</span>
    <div v-if="busy" class="wheel-busy" aria-hidden="true">
        <span class="wheel-busy-pill"><span class="spinner"></span>{{ label }}</span>
    </div>
</template>
