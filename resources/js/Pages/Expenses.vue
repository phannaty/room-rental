<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import Choices from '../Components/Choices.vue';
import Field from '../Components/Field.vue';
import Fold from '../Components/Fold.vue';
import MonthBar from '../Components/MonthBar.vue';
import VoidForm from '../Components/VoidForm.vue';
import AppLayout from '../Layouts/AppLayout.vue';
import { both, day, money } from '../lib/format';
import { locale, t } from '../lib/i18n';
import { shrinkPhoto } from '../lib/photo';

const props = defineProps({ month: String, this_month: String, building: String, buildings: Array, today: String, has_rate: Boolean, types: Array, summary: Object, expenses: Array });
const canSetRate = usePage().props.account.can_manage_account;

const form = useForm({ type: 'repair', building: props.building || (props.buildings.length === 1 ? props.buildings[0].id : ''), currency: 'USD', amount: '', paid_on: props.today, note: '', receipt: null });
const pick = async (event) => (form.receipt = event.target.files[0] ? await shrinkPhoto(event.target.files[0]) : null);
const submit = () => form.post('/expenses', { preserveScroll: true, preserveState: 'errors' });
</script>

<template>
    <AppLayout :title="t('expenses')" back="/">
        <template #actions>
            <Link :href="`/report?month=${month}${building ? `&building=${building}` : ''}`" class="btn-quiet">{{ t('monthly_report') }}</Link>
        </template>

        <MonthBar path="/expenses" :month="month" :this-month="this_month" :building="building" :buildings="buildings" />
        <p v-if="building" class="mb-4 text-sm text-soft">{{ t('expenses_one_building') }}</p>

        <section class="panel mb-4">
            <p class="text-soft">{{ t('expenses_total') }}</p>
            <p class="font-title text-2xl font-bold">{{ both(summary) }}</p>
            <p v-if="summary.khr" class="text-sm">{{ t('all_together', { amount: money(summary.worth.usd, 'USD') }) }}</p>
            <dl v-if="summary.parts.length" class="mt-3 divide-y divide-line border-t border-line">
                <div v-for="part in summary.parts" :key="part.type" class="flex justify-between gap-4 py-2">
                    <dt>{{ t(`expense_${part.type}`) }}</dt>
                    <dd class="text-right font-semibold tabular-nums">{{ both(part) }}</dd>
                </div>
            </dl>
        </section>

        <section class="panel mb-4">
            <Fold v-if="has_rate" :label="t('add_expense')">
                <form class="space-y-4" @submit.prevent="submit">
                    <Field :label="t('expense_type')" :error="form.errors.type">
                        <template #default="{ id }">
                            <select :id="id" v-model="form.type" class="field">
                                <option v-for="type in types" :key="type" :value="type">{{ t(`expense_${type}`) }}</option>
                            </select>
                        </template>
                    </Field>
                    <Field :label="t('expense_for')" :error="form.errors.building">
                        <template #default="{ id }">
                            <select :id="id" v-model="form.building" class="field">
                                <option value="">{{ t('whole_business') }}</option>
                                <option v-for="item in buildings" :key="item.id" :value="item.id">{{ item.name }}</option>
                            </select>
                        </template>
                    </Field>
                    <Choices v-model="form.currency" columns :label="t('currency')" :error="form.errors.currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
                    <Field v-model="form.amount" :label="t('amount')" :error="form.errors.amount" inputmode="decimal" autocomplete="off" required />
                    <Field v-model="form.paid_on" :label="t('paid_on')" :error="form.errors.paid_on" type="date" :max="today" required />
                    <Field v-model="form.note" :label="t('note')" :error="form.errors.note" :optional="form.type !== 'other'" :required="form.type === 'other'" maxlength="255" />
                    <Field :label="t('receipt')" :error="form.errors.receipt" optional>
                        <template #default="{ id }">
                            <input :id="id" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="block w-full py-2" @change="pick" />
                        </template>
                    </Field>
                    <button class="btn" :disabled="form.processing">{{ form.processing ? t('sending') : t('save') }}</button>
                </form>
            </Fold>
            <p v-else>
                {{ t('expense_needs_rate') }}
                <Link v-if="canSetRate" href="/settings" class="link">{{ t('nav_settings') }}</Link>
            </p>
        </section>

        <ul v-if="expenses.length" class="panel divide-y divide-line">
            <li v-for="expense in expenses" :key="expense.id" class="py-3 first:pt-0 last:pb-0">
                <p class="flex justify-between gap-4" :class="{ 'text-soft line-through': expense.void_reason }">
                    <strong>{{ t(`expense_${expense.type}`) }}</strong>
                    <strong class="shrink-0 tabular-nums">{{ money(expense.amount, expense.currency) }}</strong>
                </p>
                <p v-if="expense.note" class="text-sm break-words">{{ expense.note }}</p>
                <p class="text-sm text-soft">{{ day(expense.paid_on, locale()) }} · {{ expense.building ?? t('whole_business') }}<template v-if="expense.by"> · {{ expense.by }}</template></p>
                <p v-if="expense.void_reason" class="text-sm text-soft">{{ t('voided_because', { reason: expense.void_reason }) }}</p>
                <a v-if="expense.receipt" :href="`/expenses/${expense.id}/receipt`" target="_blank" rel="noopener" class="link inline-flex min-h-11 items-center">{{ t('open_receipt') }}</a>
                <VoidForm v-if="!expense.void_reason" :url="`/expenses/${expense.id}/void`" />
            </li>
        </ul>
        <p v-else class="panel text-soft">{{ t('no_expenses') }}</p>
    </AppLayout>
</template>
