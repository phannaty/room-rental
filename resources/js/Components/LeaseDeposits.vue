<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { day, money } from '../lib/format';
import { locale, t } from '../lib/i18n';
import Choices from './Choices.vue';
import Field from './Field.vue';
import Fold from './Fold.vue';
import VoidForm from './VoidForm.vue';

const props = defineProps({ lease: Object, deposits: Array, balance: Object, today: String });
const types = computed(() => (props.lease.status === 'ended' ? ['refunded', 'deducted'] : ['received', 'deducted', 'refunded']));
const form = useForm({ type: types.value[0], amount: '', currency: props.lease.currency, happened_on: props.today, note: '' });
const submit = () => form.post(`/leases/${props.lease.id}/deposits`, { preserveScroll: true, onSuccess: () => form.reset() });
const held = computed(() => {
    const parts = Object.entries(props.balance).filter(([, amount]) => amount > 0);

    return parts.length ? parts.map(([currency, amount]) => money(amount, currency)).join(' + ') : money(0, props.lease.currency);
});
</script>

<template>
    <section class="panel">
        <h2 class="text-lg">{{ t('deposit') }}</h2>
        <p class="mb-2">{{ t('deposit_held') }}: <strong>{{ held }}</strong></p>
        <ul v-if="deposits.length" class="mb-3 divide-y divide-line">
            <li v-for="entry in deposits" :key="entry.id" class="py-3">
                <p :class="{ 'text-soft line-through': entry.void_reason }">
                    {{ t(`deposit_${entry.type}`) }}: <strong>{{ entry.type === 'received' ? '+' : '−' }}{{ money(entry.amount, entry.currency) }}</strong>
                </p>
                <p v-if="entry.note" class="text-sm">{{ entry.note }}</p>
                <p class="text-sm text-soft">{{ day(entry.happened_on, locale()) }}<template v-if="entry.by"> · {{ entry.by }}</template></p>
                <p v-if="entry.void_reason" class="text-sm text-soft">{{ t('voided_because', { reason: entry.void_reason }) }}</p>
                <VoidForm v-else :url="`/deposits/${entry.id}/void`" />
            </li>
        </ul>
        <Fold :label="t('add_entry')">
            <form class="space-y-4" @submit.prevent="submit">
                <Choices v-model="form.type" :label="t('entry_type')" :error="form.errors.type" :options="types.map((value) => ({ value, label: t(`deposit_${value}`), help: t(`deposit_${value}_help`) }))" />
                <Choices v-model="form.currency" columns :label="t('currency')" :error="form.errors.currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
                <Field v-model="form.amount" :label="t('amount')" :error="form.errors.amount" inputmode="decimal" required />
                <Field v-model="form.happened_on" :label="t('date')" :error="form.errors.happened_on" type="date" :max="today" required />
                <Field v-model="form.note" :label="t('note')" :error="form.errors.note" :optional="form.type !== 'deducted'" :required="form.type === 'deducted'" />
                <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
            </form>
        </Fold>
    </section>
</template>
