<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { day, money } from '../lib/format';
import { locale, t } from '../lib/i18n';
import Choices from './Choices.vue';
import Field from './Field.vue';
import Fold from './Fold.vue';

const props = defineProps({ lease: Object, charges: Array, canManage: Boolean });
const form = useForm({ name: '', amount: '', currency: props.lease.currency, basis: 'room' });
const submit = () => form.post(`/leases/${props.lease.id}/charges`, { preserveScroll: true, onSuccess: () => form.reset() });
const stop = (charge) => window.confirm(t('stop_charge_confirm')) && router.post(`/charges/${charge.id}/stop`, {}, { preserveScroll: true });
</script>

<template>
    <section class="panel">
        <h2 class="mb-2 text-lg">{{ t('charges') }}</h2>
        <ul v-if="charges.length" class="mb-3 divide-y divide-line">
            <li v-for="charge in charges" :key="charge.id" class="flex flex-wrap items-center justify-between gap-x-4 py-3">
                <p :class="{ 'text-soft': charge.stopped_on }">
                    {{ charge.name }}: <strong>{{ money(charge.amount, charge.currency) }}</strong> {{ t(`basis_${charge.basis}`) }}
                    <span v-if="charge.stopped_on" class="block text-sm">{{ t('stopped', { date: day(charge.stopped_on, locale()) }) }}</span>
                </p>
                <button v-if="canManage && !charge.stopped_on" type="button" class="btn-danger" @click="stop(charge)">{{ t(lease.status === 'draft' ? 'remove' : 'stop') }}</button>
            </li>
        </ul>
        <p v-else class="mb-3 text-soft">{{ t('no_charges') }}</p>
        <Fold v-if="canManage && lease.status !== 'ended'" :label="t('add_charge')">
            <form class="space-y-4" @submit.prevent="submit">
                <Field v-model="form.name" :label="t('charge_name')" :error="form.errors.name" :placeholder="t('charge_example')" required />
                <Choices v-model="form.currency" columns :label="t('currency')" :error="form.errors.currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
                <Field v-model="form.amount" :label="t('amount_month')" :error="form.errors.amount" inputmode="decimal" required />
                <Choices v-model="form.basis" :label="t('basis')" :error="form.errors.basis" :options="['room', 'person', 'vehicle'].map((value) => ({ value, label: t(`basis_${value}`) }))" />
                <button class="btn" :disabled="form.processing">{{ t('add_charge') }}</button>
            </form>
        </Fold>
    </section>
</template>
