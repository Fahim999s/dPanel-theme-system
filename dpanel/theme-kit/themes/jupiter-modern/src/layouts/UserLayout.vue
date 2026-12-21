<script setup>
import JupiterShell from './JupiterShell.vue';
</script>

<template>
    <JupiterShell
        sector-label="Client Portal"
        sector-icon="bi-person-workspace"
        sector-badge-class="border-emerald-400/35 bg-emerald-500/15 text-emerald-200"
        active-pill-class="bg-emerald-500/20 text-emerald-200 border-l-2 border-emerald-400"
    >
        <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
            <slot :name="slotName" v-bind="slotProps || {}" />
        </template>
    </JupiterShell>
</template>
