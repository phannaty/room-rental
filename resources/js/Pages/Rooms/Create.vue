<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({ building: Object });
const form = useForm({ from: '', to: '', floor: '', rent: '', currency: usePage().props.account.currency });
const submit = () => form.post(`/buildings/${props.building.id}/rooms`);
</script>

<template>
    <AppLayout :title="t('add_rooms')" :back="`/buildings/${building.id}`">
        <form class="panel max-w-lg space-y-4" @submit.prevent="submit">
            <p class="font-semibold text-soft">{{ building.name }}</p>
            <div class="grid grid-cols-2 gap-4">
                <Field v-model="form.from" :label="t('first_room')" :error="form.errors.from" placeholder="101" required />
                <Field v-model="form.to" :label="t('last_room')" :error="form.errors.to" :help="t('last_room_help')" placeholder="110" />
            </div>
            <Field v-model="form.floor" :label="t('floor')" :error="form.errors.floor" type="number" optional />
            <Choices v-model="form.currency" columns :label="t('currency')" :error="form.errors.currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
            <Field v-model="form.rent" :label="t('rent_month')" :error="form.errors.rent" inputmode="decimal" :placeholder="form.currency === 'USD' ? '50' : '200000'" required />
            <button class="btn" :disabled="form.processing">{{ t('add_rooms') }}</button>
        </form>
    </AppLayout>
</template>
