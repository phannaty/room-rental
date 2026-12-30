<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day } from '../../lib/format';
import { locale, t } from '../../lib/i18n';

const props = defineProps({ building: Object });
// A new building has no answer yet, so nobody forgets this question.
const billed = (type) => (props.building ? props.building[`${type}_price`] !== null : null);
const form = useForm({
    name: props.building?.name ?? '',
    address: props.building?.address ?? '',
    billing_day: props.building?.billing_day ?? 1,
    due_days: props.building?.due_days ?? 5,
    electricity_billed: billed('electricity'),
    electricity_price: props.building?.electricity_price ?? '',
    electricity_currency: props.building?.electricity_currency ?? 'KHR',
    water_billed: billed('water'),
    water_price: props.building?.water_price ?? '',
    water_currency: props.building?.water_currency ?? 'KHR',
    prices_from: props.building?.today ?? '',
});
// A new building has no old months, so its first prices need no date.
const newPrice = computed(
    () =>
        props.building &&
        ['electricity', 'water'].some((type) => {
            const price = form[`${type}_billed`] ? form[`${type}_price`] : '';

            return price !== (props.building[`${type}_price`] ?? '') || (price && form[`${type}_currency`] !== props.building[`${type}_currency`]);
        }),
);
const url = props.building ? `/buildings/${props.building.id}` : '/buildings';
const submit = () => (props.building ? form.put(url) : form.post(url));
const remove = () => window.confirm(t('delete_building_confirm')) && router.delete(url);
</script>

<template>
    <AppLayout :title="t(building ? 'edit_building' : 'add_building')" :back="building ? url : '/'">
        <form class="panel max-w-lg space-y-4" @submit.prevent="submit">
            <Field v-model="form.name" :label="t('building_name')" :error="form.errors.name" required />
            <Field v-model="form.address" :label="t('address')" :error="form.errors.address" optional />
            <div class="grid grid-cols-2 gap-4">
                <Field v-model="form.billing_day" :label="t('billing_day')" :error="form.errors.billing_day" :help="t('billing_day_help')" type="number" min="1" max="28" required />
                <Field v-model="form.due_days" :label="t('due_days')" :error="form.errors.due_days" type="number" min="0" max="30" required />
            </div>
            <fieldset v-for="type in ['electricity', 'water']" :key="type" class="space-y-3 border-t border-line pt-4">
                <Choices
                    v-model="form[`${type}_billed`]"
                    :label="t(`${type}_who`)"
                    :error="form.errors[`${type}_billed`]"
                    :options="[{ value: true, label: t('who_landlord'), help: t('who_landlord_help') }, { value: false, label: t(`${type}_direct`), help: t(`${type}_direct_help`) }]"
                />
                <Field v-if="form[`${type}_billed`]" v-model="form[`${type}_price`]" :label="t(`${type}_price`)" :error="form.errors[`${type}_price`]" inputmode="decimal" required />
                <p v-if="building?.[`${type}_later`]" class="text-sm text-soft">{{ t('price_later', { date: day(building[`${type}_later`], locale()) }) }}</p>
                <Choices v-if="form[`${type}_billed`] && form[`${type}_price`]" v-model="form[`${type}_currency`]" columns :label="t('currency')" :error="form.errors[`${type}_currency`]" :options="[{ value: 'KHR', label: t('khr') }, { value: 'USD', label: t('usd') }]" />
            </fieldset>
            <Field v-if="newPrice" v-model="form.prices_from" :label="t('prices_from')" :error="form.errors.prices_from" :help="t('prices_from_help')" type="date" required />
            <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
        </form>
        <button v-if="building?.can_delete" type="button" class="btn-danger mt-4" @click="remove">{{ t('delete_building') }}</button>
    </AppLayout>
</template>
