<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { dateTime } from '../lib/format';
import { locale } from '../lib/i18n';

const props = defineProps({ invoice: Object, telegram: Object });
const form = useForm({});
const send = () => form.post(`/invoices/${props.invoice.id}/telegram`, { preserveScroll: true });
</script>

<template>
    <section class="panel print:hidden">
        <h2 class="mb-2 text-lg">Telegram</h2>
        <template v-if="telegram.connected">
            <p v-if="telegram.sent_at" class="mb-2 text-sm text-soft">{{ t('last_sent', { date: dateTime(telegram.sent_at, locale()) }) }}</p>
            <p v-if="telegram.reminded_at" class="mb-2 text-sm text-soft">{{ t('last_reminded', { date: dateTime(telegram.reminded_at, locale()) }) }}</p>
            <button type="button" class="btn-quiet" :disabled="form.processing" @click="send">{{ t(telegram.sent_at ? 'send_again' : 'send_telegram') }}</button>
            <p v-if="form.errors.telegram" role="alert" class="mt-2 text-sm font-semibold text-danger">{{ form.errors.telegram }}</p>
        </template>
        <template v-else>
            <p class="mb-2 text-soft">{{ t('telegram_not_yet') }}</p>
            <Link :href="`/renters/${telegram.renter}`" class="link">{{ t('connect_telegram') }}</Link>
        </template>
    </section>
</template>
