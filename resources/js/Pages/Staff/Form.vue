<script setup>
import { useForm } from '@inertiajs/vue3';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({ member: Object, buildings: Array });
const form = useForm({
    name: '',
    phone: '',
    password: '',
    role: props.member?.role ?? 'caretaker',
    buildings: props.member?.buildings ?? [],
    active: props.member ? props.member.status !== 'inactive' : true,
});
const submit = () => (props.member ? form.put(`/staff/${props.member.id}`) : form.post('/staff'));
</script>

<template>
    <AppLayout :title="t(member ? 'edit_staff' : 'add_staff')" back="/staff">
        <form class="panel max-w-lg space-y-4" @submit.prevent="submit">
            <p v-if="member"><span class="block font-title text-lg font-bold">{{ member.name }}</span><span class="text-soft">{{ member.phone }}</span></p>
            <template v-else>
                <Field v-model="form.name" :label="t('name')" :error="form.errors.name" autocomplete="off" required />
                <Field v-model="form.phone" :label="t('phone')" :error="form.errors.phone" type="tel" autocomplete="off" placeholder="012 345 678" required />
                <Field v-model="form.password" :label="t('temp_password')" :error="form.errors.password" :help="t('temp_password_help')" autocomplete="off" required />
            </template>

            <Choices
                v-model="form.role"
                :label="t('role')"
                :error="form.errors.role"
                :options="['caretaker', 'manager', 'owner'].map((role) => ({ value: role, label: t(`role_${role}`), help: t(`role_${role}_help`) }))"
            />

            <fieldset v-if="form.role === 'caretaker'">
                <legend class="font-semibold">{{ t('their_buildings') }}</legend>
                <label v-for="building in buildings" :key="building.id" class="flex min-h-11 items-center gap-3">
                    <input v-model="form.buildings" type="checkbox" :value="building.id" class="size-5 accent-accent" /> {{ building.name }}
                </label>
                <p v-if="!buildings.length" class="text-soft">{{ t('no_buildings') }}</p>
            </fieldset>

            <label v-if="member" class="flex min-h-11 items-center gap-3 border-t border-line pt-4">
                <input v-model="form.active" type="checkbox" class="size-5 accent-accent" /> {{ t('can_log_in') }}
            </label>
            <button class="btn" :disabled="form.processing">{{ t(member ? 'save' : 'add_staff') }}</button>
        </form>
    </AppLayout>
</template>
