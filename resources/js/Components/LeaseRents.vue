<script setup>
import { useForm } from '@inertiajs/vue3';
import { day, money } from '../lib/format';
import { locale } from '../lib/i18n';
import Field from './Field.vue';
import Fold from './Fold.vue';
import VoidForm from './VoidForm.vue';

const props = defineProps({ lease: Object, rents: Array, canManage: Boolean });
const form = useForm({ amount: '', starts_on: '' });
const submit = () => form.post(`/leases/${props.lease.id}/rents`, { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <section class="panel">
        <h2 class="mb-2 text-lg">{{ t('rent_history') }}</h2>
        <ul v-if="rents.length" class="mb-3 divide-y divide-line">
            <li v-for="rent in rents" :key="rent.id" class="py-3">
                <p :class="{ 'text-soft line-through': rent.void_reason }">
                    <strong>{{ money(rent.amount, lease.currency) }}</strong> {{ t('from_date', { date: day(rent.starts_on, locale()) }) }}
                </p>
                <p v-if="rent.void_reason" class="text-sm text-soft">{{ t('voided_because', { reason: rent.void_reason }) }}</p>
                <VoidForm v-if="canManage && rent.can_void" :url="`/rents/${rent.id}/void`" />
            </li>
        </ul>
        <p v-else class="text-soft">{{ t('rent_starts_with_lease') }}</p>
        <Fold v-if="canManage && lease.status === 'active'" :label="t('change_rent')">
            <form class="space-y-4" @submit.prevent="submit">
                <Field v-model="form.amount" :label="`${t('new_rent')} (${lease.currency})`" :error="form.errors.amount" inputmode="decimal" required />
                <Field v-model="form.starts_on" :label="t('applies_from')" :error="form.errors.starts_on" type="date" required />
                <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
            </form>
        </Fold>
    </section>
</template>
