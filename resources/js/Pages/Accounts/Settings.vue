<script setup>
import { useForm } from '@inertiajs/vue3';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import KhqrPicture from '../../Components/KhqrPicture.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({ business: Object, khqr: Object });
const form = useForm({ ...props.business, phone: props.business.phone ?? '', exchange_rate: props.business.exchange_rate ?? '' });
</script>

<template>
    <AppLayout :title="t('settings')">
        <form class="panel max-w-lg space-y-4" @submit.prevent="form.put('/settings')">
            <Field v-model="form.name" :label="t('business_name')" :error="form.errors.name" required />
            <Field v-model="form.phone" :label="t('phone')" :error="form.errors.phone" type="tel" optional />
            <div>
                <Choices v-model="form.language" columns :label="t('business_language')" :error="form.errors.language" :options="['km', 'en'].map((value) => ({ value, label: t(`language_${value}`) }))" />
                <p class="mt-1 text-sm text-soft">{{ t('business_language_help') }}</p>
            </div>
            <Choices v-model="form.invoice_currency" columns :label="t('invoice_currency')" :error="form.errors.invoice_currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
            <Field v-model="form.exchange_rate" :label="t('exchange_rate')" :error="form.errors.exchange_rate" :help="t('exchange_rate_help')" inputmode="numeric" />
            <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
        </form>
        <section class="panel mt-4 max-w-lg">
            <h2 class="text-lg">{{ t('khqr_pictures') }}</h2>
            <p class="mb-4 text-sm text-soft">{{ t('khqr_help') }}</p>
            <div class="grid gap-6 sm:grid-cols-2">
                <KhqrPicture v-for="(saved, currency) in khqr" :key="currency" :currency="currency" :saved="saved" />
            </div>
        </section>
    </AppLayout>
</template>
