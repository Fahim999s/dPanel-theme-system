<script setup>
import JupiterShell from './JupiterShell.vue';
</script>

<template>
    <JupiterShell
        sector-label="Reseller Hub"
        sector-icon="bi-briefcase-fill"
        sector-badge-class="border-amber-400/35 bg-amber-500/15 text-amber-200"
        active-pill-class="bg-violet-500/25 text-amber-200 border-l-2 border-amber-400"
    >
        <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
            <slot :name="slotName" v-bind="slotProps || {}" />
        </template>
    </JupiterShell>
</template>
