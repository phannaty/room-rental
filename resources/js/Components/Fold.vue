<script setup>
/** A form that stays closed until it is needed, and closes again after saving. */
import { router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';

defineProps({ label: String, danger: Boolean });
const box = ref();
let stop;
// Inertia does not call this "success" when the form came back with errors.
onMounted(() => (stop = router.on('success', () => box.value && (box.value.open = false))));
onUnmounted(() => stop());
</script>

<template>
    <details ref="box">
        <summary class="cursor-pointer list-none [&::-webkit-details-marker]:hidden" :class="danger ? 'btn-danger' : 'btn-quiet'">{{ label }}</summary>
        <div class="mt-3 rounded-lg bg-wash p-4"><slot /></div>
    </details>
</template>
