<script setup>
/** A problem with the whole request, not with one field. See App\Support\ErrorPage. */
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';

const page = usePage();
// The error page has its own words.
const problem = computed(() => (page.component === 'Error' ? null : page.props.errors?.server));

// The button may be far below, so bring the message into view each time.
const box = ref(null);
const show = () => box.value?.scrollIntoView({ block: 'center' });
onMounted(show);
watch(() => page.props.errors, show, { flush: 'post' });
</script>

<template>
    <p v-if="problem" ref="box" role="alert" class="mb-4 rounded-lg bg-repair-wash px-4 py-3 font-semibold text-repair print:hidden">{{ t(`error_${problem}_text`) }}</p>
</template>
