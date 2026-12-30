<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Field from '../Components/Field.vue';
import MorningMessage from '../Components/MorningMessage.vue';
import MyTelegram from '../Components/MyTelegram.vue';
import AppLayout from '../Layouts/AppLayout.vue';

defineProps({ telegram: Object, morning: Object });
const user = computed(() => usePage().props.user);
const details = useForm({ name: user.value.name });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const changePassword = () => password.put('/profile/password', { preserveScroll: true, onFinish: () => password.reset() });
</script>

<template>
    <AppLayout :title="t('profile')">
        <p v-if="user.must_change_password" class="mb-4 max-w-lg rounded-lg bg-repair-wash px-4 py-3 font-semibold text-repair">{{ t('must_change') }}</p>
        <form v-else class="panel mb-5 max-w-lg space-y-4" @submit.prevent="details.put('/profile')">
            <Field v-model="details.name" :label="t('name')" :error="details.errors.name" autocomplete="name" required />
            <p><span class="block font-semibold">{{ t('phone') }}</span>{{ user.phone }}</p>
            <button class="btn" :disabled="details.processing">{{ t('save') }}</button>
        </form>
        <form class="panel mb-5 max-w-lg space-y-4" @submit.prevent="changePassword">
            <h2 class="text-lg">{{ t('change_password') }}</h2>
            <Field v-model="password.current_password" :label="t('current_password')" :error="password.errors.current_password" type="password" autocomplete="current-password" required />
            <Field v-model="password.password" :label="t('new_password')" :error="password.errors.password" :help="t('password_hint')" type="password" autocomplete="new-password" required />
            <Field v-model="password.password_confirmation" :label="t('password_again')" type="password" autocomplete="new-password" required />
            <button class="btn-quiet" :disabled="password.processing">{{ t('change_password') }}</button>
        </form>
        <MyTelegram v-if="telegram && !user.must_change_password" :telegram="telegram" />
        <MorningMessage v-if="morning && !user.must_change_password" :morning="morning" />
    </AppLayout>
</template>
