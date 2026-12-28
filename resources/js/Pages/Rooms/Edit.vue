<script setup>
import { useForm } from '@inertiajs/vue3';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({ building: Object, room: Object });
const form = useForm({
    number: props.room.number,
    floor: props.room.floor ?? '',
    rent: props.room.rent,
    currency: props.room.currency,
    status: props.room.status,
});
const submit = () => form.put(`/rooms/${props.room.id}`);
</script>

<template>
    <AppLayout :title="t('room', { number: room.number })" :back="`/buildings/${building.id}`">
        <form class="panel max-w-lg space-y-4" @submit.prevent="submit">
            <p class="font-semibold text-soft">{{ building.name }}</p>
            <div class="grid grid-cols-2 gap-4">
                <Field v-model="form.number" :label="t('room_number')" :error="form.errors.number" required />
                <Field v-model="form.floor" :label="t('floor')" :error="form.errors.floor" type="number" />
            </div>
            <Choices v-model="form.currency" columns :label="t('currency')" :error="form.errors.currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
            <Field v-model="form.rent" :label="t('rent_month')" :error="form.errors.rent" inputmode="decimal" required />
            <Choices
                v-model="form.status"
                :label="t('status')"
                :error="form.errors.status"
                :options="[
                    { value: 'active', label: t('status_active') },
                    { value: 'repair', label: t('status_repair') },
                    { value: 'retired', label: t('status_retired'), help: t('retired_help') },
                ]"
            />
            <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
        </form>
    </AppLayout>
</template>
