<script setup>
import { statusName } from '../lib/invoice';

defineProps({ status: String });
const looks = { paid: 'bg-wash text-ink', part: 'bg-repair-wash text-repair', unpaid: 'bg-wash text-ink', overdue: 'bg-white text-danger ring-1 ring-danger' };
</script>

<template>
    <span class="inline-block rounded-md px-2 py-0.5 text-sm font-semibold" :class="looks[status]">{{ statusName(status) }}</span>
</template>
