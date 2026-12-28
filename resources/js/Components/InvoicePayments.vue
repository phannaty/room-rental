<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { day, money } from '../lib/format';
import { locale, t } from '../lib/i18n';
import Choices from './Choices.vue';
import Field from './Field.vue';
import Fold from './Fold.vue';
import VoidForm from './VoidForm.vue';

const props = defineProps({ invoice: Object, payments: Array, deposit: Object, today: String });
const open = computed(() => !props.invoice.void_reason && props.invoice.status !== 'paid');
const hasDeposit = computed(() => Object.values(props.deposit).some((amount) => amount > 0));
const methods = computed(() => ['cash', 'khqr', ...(hasDeposit.value ? ['deposit'] : [])]);

// Most renters pay everything at once, so the full amount is already filled in.
const all = (currency) => (currency === 'USD' ? (props.invoice.left.usd / 100).toFixed(2).replace('.00', '') : String(props.invoice.left.khr));
const form = useForm({ method: 'cash', currency: 'USD', amount: all('USD'), paid_on: props.today, reference: '', checked: false, same_transfer: false });
watch(() => form.currency, (currency) => (form.amount = all(currency)));

const submit = () =>
    form.post(`/invoices/${props.invoice.id}/payments`, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.amount = all('USD');
        },
    });
</script>

<template>
    <section class="panel print:hidden">
        <h2 class="mb-2 text-lg">{{ t('payments') }}</h2>
        <ul v-if="payments.length" class="mb-3 divide-y divide-line">
            <li v-for="payment in payments" :key="payment.id" class="py-3">
                <p :class="{ 'text-soft line-through': payment.void_reason }">
                    <strong>{{ money(payment.amount, payment.currency) }}</strong> · {{ t(`method_${payment.method}`) }}
                </p>
                <p v-if="payment.reference" class="text-sm">{{ t('reference') }}: {{ payment.reference }}</p>
                <p class="text-sm text-soft">{{ day(payment.paid_on, locale()) }}<template v-if="payment.by"> · {{ payment.by }}</template></p>
                <p v-if="payment.void_reason" class="text-sm text-soft">{{ t('voided_because', { reason: payment.void_reason }) }}</p>
                <VoidForm v-else :url="`/payments/${payment.id}/void`" />
            </li>
        </ul>
        <p v-else class="mb-3 text-soft">{{ t('no_payments') }}</p>
        <Fold v-if="open" :label="t('record_payment')">
            <form class="space-y-4" @submit.prevent="submit">
                <Choices v-model="form.method" :label="t('payment_method')" :error="form.errors.method" :options="methods.map((value) => ({ value, label: t(`method_${value}`) }))" />
                <Choices v-model="form.currency" columns :label="t('currency')" :error="form.errors.currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
                <Field v-model="form.amount" :label="t('amount')" :error="form.errors.amount" :help="t('part_payment_help')" inputmode="decimal" required />
                <Field v-model="form.paid_on" :label="t('paid_on')" :error="form.errors.paid_on" type="date" :max="today" required />
                <template v-if="form.method === 'khqr'">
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
                <button class="btn" :disabled="form.processing">{{ t('save_payment') }}</button>
            </form>
        </Fold>
    </section>
</template>
