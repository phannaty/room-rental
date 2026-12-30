<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import GuestLayout from '../../Layouts/GuestLayout.vue';

const form = useForm({ phone: '', password: '', remember: true });
const submit = () => form.post('/login', { onError: () => form.reset('password') });
</script>

<template>
    <GuestLayout :title="t('log_in')" hide-title>
        <form class="space-y-4" @submit.prevent="submit">
            <Field v-model="form.phone" :label="t('phone')" :error="form.errors.phone" type="tel" autocomplete="username" placeholder="012 345 678" required />
            <Field v-model="form.password" :label="t('password')" :error="form.errors.password" type="password" autocomplete="current-password" required />
            <div class="flex flex-wrap items-center justify-between gap-x-4">
                <label class="flex min-h-11 items-center gap-2">
                    <input v-model="form.remember" type="checkbox" class="size-5 accent-accent" /> {{ t('remember') }}
                </label>
                <Link href="/forgot-password" class="inline-flex min-h-11 items-center text-soft hover:text-ink hover:underline">{{ t('forgot_link') }}</Link>
            </div>
            <button class="btn w-full" :disabled="form.processing">{{ t('log_in') }}</button>
        </form>
        <p class="mt-6 text-center">{{ t('no_login_yet') }} <Link href="/register" class="link">{{ t('register') }}</Link></p>
    </GuestLayout>
</template>
