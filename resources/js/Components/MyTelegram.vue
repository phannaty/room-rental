<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { onMounted, onUnmounted } from 'vue';
import { t } from '../lib/i18n';
import Field from './Field.vue';

const props = defineProps({ telegram: Object });
const form = useForm({ telegram_password: '' });
const connect = () => form.post('/profile/telegram', { preserveScroll: true, onFinish: () => form.reset() });
const remove = () => confirm(t('my_telegram_remove_sure')) && router.delete('/profile/telegram', { preserveScroll: true });

// They press Start in Telegram and come back here: show the new state.
const refresh = () => !document.hidden && props.telegram.link && router.reload({ only: ['telegram', 'morning'] });
onMounted(() => document.addEventListener('visibilitychange', refresh));
onUnmounted(() => document.removeEventListener('visibilitychange', refresh));
</script>

<template>
    <section id="telegram" class="panel mb-5 max-w-lg space-y-4">
        <h2 class="text-lg">{{ t('my_telegram') }}</h2>
        <template v-if="telegram.link">
            <p>{{ t('my_telegram_link_help') }}</p>
            <a :href="telegram.link" target="_blank" rel="noopener noreferrer" class="btn">{{ t('my_telegram_open') }}</a>
        </template>
        <template v-else-if="telegram.connected">
            <p>{{ t('my_telegram_on') }}</p>
            <button type="button" class="btn-quiet" @click="remove">{{ t('my_telegram_remove') }}</button>
        </template>
        <form v-else class="space-y-4" @submit.prevent="connect">
            <p>{{ t('my_telegram_why') }}</p>
            <Field v-model="form.telegram_password" :label="t('current_password')" :error="form.errors.telegram_password" type="password" autocomplete="current-password" required />
            <button class="btn-quiet" :disabled="form.processing">{{ t('my_telegram_connect') }}</button>
        </form>
    </section>
</template>
