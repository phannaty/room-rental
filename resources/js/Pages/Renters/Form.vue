<script setup>
import { useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import SamePerson from '../../Components/SamePerson.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({ renter: Object });
const form = useForm({
    name: props.renter?.name ?? '',
    phone: props.renter?.phone ?? '',
    different_person: false,
    nationality: props.renter?.nationality ?? '',
    id_type: props.renter?.id_type ?? '',
    id_number: props.renter?.id_number ?? '',
});
const url = props.renter ? `/renters/${props.renter.id}` : '/renters';
const submit = () => (props.renter ? form.put(url) : form.post(url));
</script>

<template>
    <AppLayout :title="t(renter ? 'edit_renter' : 'add_renter')" :back="url">
        <form class="panel max-w-lg space-y-4" @submit.prevent="submit">
            <Field v-model="form.name" :label="t('name')" :error="form.errors.name" autocomplete="off" required />
            <Field v-model="form.phone" :label="t('phone')" :error="form.errors.phone" type="tel" autocomplete="off" placeholder="012 345 678" optional />
            <SamePerson :form="form" :phone="form.phone" />
            <Field v-model="form.nationality" :label="t('nationality')" :error="form.errors.nationality" autocomplete="off" optional />
            <Field :label="t('id_type')" :error="form.errors.id_type" optional>
                <template #default="{ id }">
                    <select :id="id" v-model="form.id_type" class="field">
                        <option value="">{{ t('choose') }}</option>
                        <option v-for="type in ['national_id', 'passport', 'other']" :key="type" :value="type">{{ t(`id_${type}`) }}</option>
                    </select>
                </template>
            </Field>
            <Field v-model="form.id_number" :label="t('id_number')" :error="form.errors.id_number" :help="t('id_number_help')" autocomplete="off" optional />
            <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
        </form>
    </AppLayout>
</template>
