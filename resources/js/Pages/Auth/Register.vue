<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import GuestLayout from '../../Layouts/GuestLayout.vue';

const form = useForm({ name: '', business: '', phone: '', password: '', password_confirmation: '' });
const submit = () => form.post('/register', { onError: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <GuestLayout :title="t('register')">
        <form class="space-y-4" @submit.prevent="submit">
            <Field v-model="form.name" :label="t('your_name')" :error="form.errors.name" autocomplete="name" required />
            <Field v-model="form.business" :label="t('business_name')" :error="form.errors.business" autocomplete="organization" required />
            <Field v-model="form.phone" :label="t('phone')" :error="form.errors.phone" type="tel" autocomplete="username" placeholder="012 345 678" required />
            <Field v-model="form.password" :label="t('password')" :error="form.errors.password" :help="t('password_hint')" type="password" autocomplete="new-password" required />
            <Field v-model="form.password_confirmation" :label="t('password_again')" type="password" autocomplete="new-password" required />
            <button class="btn w-full" :disabled="form.processing">{{ t('register') }}</button>
        </form>
        <p class="mt-6 text-center">{{ t('have_login') }} <Link href="/login" class="link">{{ t('log_in') }}</Link></p>
    </GuestLayout>
</template>
