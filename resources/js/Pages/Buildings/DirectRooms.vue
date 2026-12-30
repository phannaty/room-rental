<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day } from '../../lib/format';
import { locale } from '../../lib/i18n';

const props = defineProps({ building: Object, types: Array, today: String, rooms: Array });
const both = ['electricity', 'water'];
const direct = reactive(Object.fromEntries(props.rooms.map((room) => [room.id, Object.fromEntries(both.map((type) => [type, room.meters[type].direct]))])));
const form = useForm({ starts_on: props.today });

// Send only what changed, so two people at work do not undo each other.
const changes = computed(() =>
    props.rooms.flatMap((room) =>
        props.types.filter((type) => direct[room.id][type] !== room.meters[type].direct).map((type) => ({ room: room.id, type, direct: direct[room.id][type] })),
    ),
);
const submit = () => form.transform((data) => ({ ...data, changes: changes.value })).put(`/buildings/${props.building.id}/direct-rooms`);
</script>

<template>
    <AppLayout :title="t('direct_rooms')" :back="`/buildings/${building.id}`">
        <p class="-mt-3 mb-5 text-soft">{{ building.name }}</p>
        <p v-if="!types.length" class="panel">{{ t('no_meter_prices') }}</p>
        <p v-else-if="!rooms.length" class="panel text-soft">{{ t('no_rooms') }}</p>
        <form v-else class="max-w-lg space-y-4" @submit.prevent="submit">
            <p>{{ t('direct_rooms_help') }}</p>
            <template v-for="type in both" :key="type">
                <fieldset v-if="types.includes(type)" class="panel">
                    <legend class="sr-only">{{ t(`${type}_tick`) }}</legend>
                    <h2 class="mb-3 text-lg" aria-hidden="true">{{ t(`${type}_tick`) }}</h2>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="room in rooms"
                            :key="room.id"
                            class="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border bg-white px-3 py-2"
                            :class="direct[room.id][type] ? 'border-accent ring-1 ring-accent' : 'border-edge'"
                        >
                            <input v-model="direct[room.id][type]" type="checkbox" class="size-5 shrink-0 accent-accent" />
                            <span class="min-w-0">
                                <span class="block font-title font-bold">{{ room.number }}</span>
                                <span class="block truncate text-sm text-soft">{{ room.renter ?? t('vacant') }}</span>
                                <span v-if="room.meters[type].later" class="block text-sm text-soft">{{ t('price_later', { date: day(room.meters[type].later, locale()) }) }}</span>
                            </span>
                        </label>
                    </div>
                </fieldset>
                <p v-else class="panel text-soft">{{ t('direct_whole_building', { meter: t(type) }) }}</p>
            </template>
            <Field v-if="changes.length" v-model="form.starts_on" :label="t('prices_from')" :error="form.errors.starts_on" :help="t('direct_from_help')" type="date" required />
            <p v-if="form.errors.changes" role="alert" class="font-semibold text-danger">{{ form.errors.changes }}</p>
            <button class="btn w-full" :disabled="form.processing || !changes.length">{{ t('save') }}</button>
        </form>
    </AppLayout>
</template>
