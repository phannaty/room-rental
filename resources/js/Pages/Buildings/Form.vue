<script setup>
import { router, useForm } from '@inertiajs/vue3';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { t } from '../../lib/i18n';

const props = defineProps({ building: Object });
const form = useForm({
    name: props.building?.name ?? '',
    address: props.building?.address ?? '',
    billing_day: props.building?.billing_day ?? 1,
    due_days: props.building?.due_days ?? 5,
    electricity_price: props.building?.electricity_price ?? '',
    electricity_currency: props.building?.electricity_currency ?? 'KHR',
    water_price: props.building?.water_price ?? '',
    water_currency: props.building?.water_currency ?? 'KHR',
});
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
                <Field v-model="form[`${type}_price`]" :label="t(`${type}_price`)" :error="form.errors[`${type}_price`]" :help="t('meter_price_help')" inputmode="decimal" optional />
                <Choices v-if="form[`${type}_price`]" v-model="form[`${type}_currency`]" columns :label="t('currency')" :error="form.errors[`${type}_currency`]" :options="[{ value: 'KHR', label: t('khr') }, { value: 'USD', label: t('usd') }]" />
            </fieldset>
            <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
        </form>
        <button v-if="building?.can_delete" type="button" class="btn-danger mt-4" @click="remove">{{ t('delete_building') }}</button>
    </AppLayout>
</template>
