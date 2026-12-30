<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import RenterPicker from '../../Components/RenterPicker.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({ room: Object, lease: Object, defaults: Object, renters: Array });
const start = props.lease ?? props.defaults;
const form = useForm({
    renter: props.renters.length ? '' : 'new',
    new_name: '',
    new_phone: '',
    different_person: false,
    starts_on: start.starts_on,
    ends_on: start.ends_on ?? '',
    rent: start.rent,
    currency: start.currency,
    is_special: start.is_special ?? false,
    certified_on: start.certified_on ?? '',
    rent_locked_until: start.rent_locked_until ?? '',
    vehicles: start.vehicles ?? 0,
});
// A running lease keeps its rent and start date. Rent changes have their own history.
const running = computed(() => props.lease?.status === 'active');
const submit = () => (props.lease ? form.put(`/leases/${props.lease.id}`) : form.post(`/rooms/${props.room.id}/leases`));
</script>

<template>
    <AppLayout :title="t(lease ? 'edit_lease' : 'new_lease')" :back="lease ? `/leases/${lease.id}` : `/rooms/${room.id}`">
        <form class="panel max-w-lg space-y-4" @submit.prevent="submit">
            <p v-if="form.errors.lease" role="alert" class="font-semibold text-danger">{{ form.errors.lease }}</p>
            <p class="font-semibold text-soft">{{ room.title }}</p>
            <p v-if="lease" class="font-title text-lg font-bold">{{ lease.renter }}</p>
            <RenterPicker v-else :form="form" :renters="renters" :label="t('main_renter')" />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <Field v-if="!running" v-model="form.starts_on" :label="t('starts_on')" :error="form.errors.starts_on" type="date" required />
                <Field v-model="form.ends_on" :label="t('ends_on')" :error="form.errors.ends_on" type="date" optional />
            </div>
            <template v-if="!running">
                <Choices v-model="form.currency" columns :label="t('currency')" :error="form.errors.currency" :options="[{ value: 'USD', label: t('usd') }, { value: 'KHR', label: t('khr') }]" />
                <Field v-model="form.rent" :label="t('rent_month')" :error="form.errors.rent" inputmode="decimal" required />
                <label class="flex min-h-11 items-center gap-3">
                    <input v-model="form.is_special" type="checkbox" class="size-5 shrink-0 accent-accent" />
                    <span>{{ t('is_special') }}<span class="block text-sm text-soft">{{ t('is_special_help') }}</span></span>
                </label>
                <Field v-if="form.is_special" v-model="form.rent_locked_until" :label="t('rent_locked_until')" :error="form.errors.rent_locked_until" type="date" required />
            </template>
            <Field v-if="running" v-model="form.vehicles" :label="t('vehicles')" :error="form.errors.vehicles" type="number" min="0" max="50" required />
            <Field v-model="form.certified_on" :label="t('certified_on')" :error="form.errors.certified_on" type="date" optional />

            <button class="btn" :disabled="form.processing">{{ t(lease ? 'save' : 'save_draft') }}</button>
            <p v-if="!lease" class="text-sm text-soft">{{ t('draft_help') }}</p>
        </form>
    </AppLayout>
</template>
