<script setup>
import JupiterShell from './JupiterShell.vue';
</script>

<template>
    <JupiterShell
        sector-label="Admin Console"
        sector-icon="bi-shield-lock-fill"
        sector-badge-class="border-cyan-400/35 bg-cyan-500/15 text-cyan-200"
        active-pill-class="bg-indigo-500/25 text-cyan-200 border-l-2 border-cyan-400"
    >
        <template v-for="(_, slotName) in $slots" #[slotName]="slotProps">
            <slot :name="slotName" v-bind="slotProps || {}" />
        </template>
    </JupiterShell>
</template>
