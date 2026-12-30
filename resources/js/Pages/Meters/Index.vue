<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day } from '../../lib/format';
import { locale } from '../../lib/i18n';

const props = defineProps({ building: Object, types: Array, direct: Array, today: String, rooms: Array });
const blank = () => props.rooms.map((room) => ({ lease: room.lease, electricity: '', water: '' }));
const form = useForm({ read_on: props.today, readings: blank() });
const submit = () => form.post(`/buildings/${props.building.id}/readings`, { onSuccess: () => (form.readings = blank()) });

// Show the units used, so a typing mistake is easy to see.
const used = computed(() =>
    props.rooms.map((room, i) =>
        Object.fromEntries(
            room.types.map((type) => {
                const value = form.readings[i]?.[type];
                const last = room.last[type];

                return [type, last && /^\d+$/.test(value) ? Number(value) - last.value : null];
            }),
        ),
    ),
);
</script>

<template>
    <AppLayout :title="t('read_meters')" :back="`/buildings/${building.id}`">
        <p class="-mt-3 mb-5 text-soft">{{ building.name }}</p>
        <p v-if="!types.length" class="panel">{{ t('no_meter_prices') }}</p>
        <p v-else-if="!rooms.length && !direct.length" class="panel text-soft">{{ t('no_rented_rooms') }}</p>
        <p v-if="types.length && direct.length" class="mb-4 max-w-lg text-soft">{{ t('direct_not_listed', { rooms: direct.join(', ') }) }}</p>
        <form v-if="types.length && rooms.length" class="max-w-lg space-y-4" @submit.prevent="submit">
            <Field v-model="form.read_on" :label="t('read_on')" :error="form.errors.read_on" type="date" :max="today" required />
            <p v-if="form.errors.readings" role="alert" class="font-semibold text-danger">{{ form.errors.readings }}</p>
            <section v-for="(room, i) in rooms" :key="room.lease" class="panel">
                <h2 class="mb-3 flex items-center gap-3 text-lg">
                    <span class="plate flex h-11 min-w-14 items-center justify-center px-3">{{ room.number }}</span> {{ room.renter }}
                </h2>
                <div class="grid grid-cols-2 gap-4">
                    <div v-for="type in room.types" :key="type">
                        <Field v-model="form.readings[i][type]" :label="`${t(type)} (${t(`unit_${type}`)})`" :error="form.errors[`readings.${i}.${type}`]" inputmode="numeric" autocomplete="off" />
                        <p class="mt-1 text-sm text-soft">
                            <template v-if="room.last[type]">{{ t('last_reading', { value: room.last[type].value.toLocaleString('en-US'), date: day(room.last[type].read_on, locale()) }) }}</template>
                            <template v-else>{{ t('first_reading') }}</template>
                        </p>
                        <p v-if="used[i][type] !== null" class="text-sm font-semibold" :class="{ 'text-danger': used[i][type] < 0 }">{{ t('used', { count: used[i][type].toLocaleString('en-US') }) }}</p>
                    </div>
                </div>
            </section>
            <button class="btn w-full" :disabled="form.processing">{{ t('save_readings') }}</button>
        </form>
    </AppLayout>
</template>
