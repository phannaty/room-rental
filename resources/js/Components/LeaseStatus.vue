<script setup>
defineProps({ status: String });
</script>

<template>
    <span
        class="inline-block rounded-full px-3 py-0.5 text-sm font-semibold"
        :class="{ active: 'bg-ink text-white', draft: 'bg-repair-wash text-repair', ended: 'border border-line text-soft' }[status]"
        >{{ t(`lease_status_${status}`) }}</span
    >
</template>
