<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import GuestLayout from '../../Layouts/GuestLayout.vue';

defineProps({ phone: String, minutes: Number });
const form = useForm({ code: '', password: '', password_confirmation: '' });
</script>

<template>
    <GuestLayout :title="t('reset_title')">
        <form class="space-y-4" @submit.prevent="form.post('/forgot-password/code')">
            <p>{{ t('reset_sent', { phone, minutes }) }}</p>
            <Field v-model="form.code" :label="t('reset_code')" :error="form.errors.code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required />
            <Field v-model="form.password" :label="t('new_password')" :error="form.errors.password" :help="t('password_hint')" type="password" autocomplete="new-password" required />
            <Field v-model="form.password_confirmation" :label="t('password_again')" type="password" autocomplete="new-password" required />
            <button class="btn w-full" :disabled="form.processing">{{ t('reset_save') }}</button>
            <p class="text-sm text-soft">{{ t('forgot_not_connected') }}</p>
        </form>
        <p class="mt-6 text-center"><Link href="/forgot-password" class="link">{{ t('reset_again') }}</Link></p>
    </GuestLayout>
</template>
