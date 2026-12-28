<script setup>
import { computed } from 'vue';

const props = defineProps({ rented: Number, vacant: Number, repair: Number });
// The same looks as the room plates: navy is rented, an outline is vacant, orange is in repair.
const parts = computed(() => [
    { name: 'rented', count: props.rented, look: 'bg-ink' },
    { name: 'vacant', count: props.vacant, look: 'bg-white ring-1 ring-inset ring-edge' },
    { name: 'repair', count: props.repair, look: 'bg-repair' },
].filter((part) => part.count > 0));
</script>

<template>
    <span class="flex h-2 gap-0.5" aria-hidden="true">
        <span v-for="part in parts" :key="part.name" class="rounded-full" :class="part.look" :style="{ flex: part.count }" />
    </span>
</template>
