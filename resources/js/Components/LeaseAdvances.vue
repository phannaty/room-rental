<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { both, day, money } from '../lib/format';
import { locale, t } from '../lib/i18n';
import Choices from './Choices.vue';
import Field from './Field.vue';
import Fold from './Fold.vue';
import VoidForm from './VoidForm.vue';

const props = defineProps({ lease: Object, advances: Array, balance: Object, hasRate: Boolean, today: String });
const left = computed(() => ({ usd: props.balance.USD ?? 0, khr: props.balance.KHR ?? 0 }));
const types = computed(() => [props.lease.status !== 'ended' && 'received', (left.value.usd > 0 || left.value.khr > 0) && 'refunded'].filter(Boolean));
const form = useForm({ type: types.value[0], method: 'cash', amount: '', currency: 'USD', happened_on: props.today, reference: '', checked: false, same_transfer: false, note: '' });
const submit = () => form.post(`/leases/${props.lease.id}/advances`, { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <section v-if="types.length || advances.length" class="panel">
        <h2 class="text-lg">{{ t('advance') }}</h2>
        <p class="text-sm text-soft">{{ t('advance_help') }}</p>
        <p class="mt-1 mb-2">{{ t('advance_left') }}: <strong>{{ both(left) }}</strong></p>
        <ul v-if="advances.length" class="mb-3 divide-y divide-line">
            <li v-for="entry in advances" :key="entry.id" class="py-3">
                <p :class="{ 'text-soft line-through': entry.void_reason }">
                    {{ t(`advance_${entry.type}`) }}: <strong>{{ entry.type === 'received' ? '+' : '−' }}{{ money(entry.amount, entry.currency) }}</strong>
                    <template v-if="entry.method"> · {{ t(`method_${entry.method}`) }}</template>
                </p>
                <p v-if="entry.reference" class="text-sm">{{ t('reference') }}: {{ entry.reference }}</p>
                <p v-if="entry.note" class="text-sm">{{ entry.note }}</p>
                <p class="text-sm text-soft">{{ day(entry.happened_on, locale()) }}<template v-if="entry.by"> · {{ entry.by }}</template></p>
                <p v-if="entry.void_reason" class="text-sm text-soft">{{ t('voided_because', { reason: entry.void_reason }) }}</p>
                <VoidForm v-else-if="entry.type !== 'used'" :url="`/advances/${entry.id}/void`" />
            </li>
        </ul>
        <p v-if="!hasRate" class="text-sm font-semibold text-repair">{{ t('expense_needs_rate') }}</p>
        <Fold v-else-if="types.length" :label="t('add_advance')">
            <form class="space-y-4" @submit.prevent="submit">
                <Choices v-model="form.type" :label="t('entry_type')" :error="form.errors.type" :options="types.map((value) => ({ value, label: t(`advance_${value}`), help: t(`deposit_${value}_help`) }))" />
                <Choices v-if="form.type === 'received'" v-model="form.method" :label="t('payment_method')" :error="form.errors.method" :options="['cash', 'khqr'].map((value) => ({ value, label: t(`method_${value}`) }))" />
                <Choices v-model="form.currency" columns :label="t('currency')" :error="form.errors.currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
                <Field v-model="form.amount" :label="t('amount')" :error="form.errors.amount" inputmode="decimal" autocomplete="off" required />
                <Field v-model="form.happened_on" :label="t('date')" :error="form.errors.happened_on" type="date" :max="today" required />
                <template v-if="form.type === 'received' && form.method === 'khqr'">
                    <Field v-model="form.reference" :label="t('reference')" :error="form.errors.reference" :help="t('reference_help')" autocomplete="off" required />
                    <div>
                        <label class="flex min-h-11 items-center gap-3"><input v-model="form.checked" type="checkbox" class="size-5 shrink-0 accent-accent" /> {{ t('money_arrived') }}</label>
                        <p v-if="form.errors.checked" role="alert" class="text-sm font-semibold text-danger">{{ form.errors.checked }}</p>
                    </div>
                    <div v-if="form.errors.same_transfer || form.same_transfer" class="rounded-lg bg-repair-wash p-3 text-repair">
                        <p v-if="form.errors.same_transfer" role="alert" class="font-semibold">{{ form.errors.same_transfer }}</p>
                        <label class="mt-1 flex min-h-11 items-center gap-3"><input v-model="form.same_transfer" type="checkbox" class="size-5 shrink-0 accent-accent" /> {{ t('same_transfer') }}</label>
                    </div>
                </template>
                <Field v-model="form.note" :label="t('note')" :error="form.errors.note" optional maxlength="255" />
                <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
            </form>
        </Fold>
    </section>
</template>
