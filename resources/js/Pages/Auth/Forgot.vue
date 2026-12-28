<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import GuestLayout from '../../Layouts/GuestLayout.vue';

defineProps({ ready: Boolean });
const form = useForm({ phone: '' });
</script>

<template>
    <GuestLayout :title="t('forgot_title')">
        <form v-if="ready" class="space-y-4" @submit.prevent="form.post('/forgot-password')">
            <p>{{ t('forgot_help') }}</p>
            <Field v-model="form.phone" :label="t('phone')" :error="form.errors.phone" type="tel" autocomplete="username" placeholder="012 345 678" required />
            <button class="btn w-full" :disabled="form.processing">{{ t('forgot_send') }}</button>
            <p class="text-sm text-soft">{{ t('forgot_not_connected') }}</p>
        </form>
        <p v-else>{{ t('forgot_not_ready') }}</p>
        <p class="mt-6 text-center"><Link href="/login" class="link">{{ t('back_to_login') }}</Link></p>
    </GuestLayout>
</template>
