<script setup>
import GuestLayout from '../Layouts/GuestLayout.vue';

defineProps({ status: Number });
</script>

<template>
    <GuestLayout :title="t(`error_${status}_title`)">
        <p class="mb-5">{{ t(`error_${status}_text`) }}</p>
        <!-- A full page load, so the app starts fresh. -->
        <a href="/" class="btn w-full">{{ t('go_home') }}</a>
    </GuestLayout>
</template>
