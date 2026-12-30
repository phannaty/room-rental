<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { money } from '../../lib/format';
import { t } from '../../lib/i18n';

const props = defineProps({ building: Object, rooms: Array, prices: Object });
const canManage = usePage().props.account.can_manage_property;

// Like looking at the building: floors in order, doors in a row.
const floors = computed(() => {
    const groups = new Map();
    for (const room of props.rooms) {
        if (!groups.has(room.floor)) groups.set(room.floor, []);
        groups.get(room.floor).push(room);
    }

    return [...groups].sort(([a], [b]) => (a ?? 999) - (b ?? 999));
});

const floorName = (floor) =>
    floor === null ? t('floor_none') : floor === 0 ? t('floor_ground') : t('floor_n', { n: floor });
</script>

<template>
    <AppLayout :title="building.name" back="/">
        <template v-if="canManage" #actions>
            <div class="flex gap-2">
                <Link :href="`/buildings/${building.id}/edit`" class="btn-quiet">{{ t('edit') }}</Link>
                <Link :href="`/buildings/${building.id}/rooms/create`" class="btn">{{ t('add_rooms') }}</Link>
            </div>
        </template>

        <p class="-mt-3 mb-6 text-soft">
            <span v-if="building.address" class="block">{{ building.address }}</span>
            {{ t('billing_summary', { day: building.billing_day, due: building.due_days }) }}
        </p>

        <section v-if="prices" class="panel mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p v-for="type in ['electricity', 'water']" :key="type">
                    {{ t(type) }}:
                    <strong>{{ prices[type] ? t('price_per', { price: money(prices[type].amount, prices[type].currency), unit: t(`unit_${type}`) }) : t(`${type}_direct`) }}</strong>
                </p>
            </div>
            <Link :href="`/buildings/${building.id}/edit`" class="btn-quiet">{{ t('change_prices') }}</Link>
        </section>

        <div v-if="rooms.length" class="mb-6 flex flex-wrap gap-2">
            <Link :href="`/buildings/${building.id}/readings`" class="btn-quiet">{{ t('read_meters') }}</Link>
            <Link v-if="canManage" :href="`/buildings/${building.id}/invoices`" class="btn-quiet">{{ t('invoices') }}</Link>
            <Link v-if="canManage" :href="`/buildings/${building.id}/direct-rooms`" class="btn-quiet">{{ t('direct_rooms') }}</Link>
        </div>

        <section v-for="[floor, list] in floors" :key="floor" class="mb-7">
            <h2 class="mb-2">{{ floorName(floor) }}</h2>
            <ul class="grid grid-cols-3 gap-3 sm:grid-cols-6">
                <li v-for="room in list" :key="room.id">
                    <Link :href="`/rooms/${room.id}`" class="block rounded-lg text-center hover:opacity-85">
                        <span
                            class="plate flex h-16 items-center justify-center truncate px-2"
                            :class="[
                                room.number.length > 5 ? 'text-base' : 'text-2xl',
                                { 'plate-vacant': room.status === 'active' && !room.renter, 'plate-repair': room.status === 'repair', 'plate-retired': room.status === 'retired' },
                            ]"
                            >{{ room.number }}</span
                        >
                        <span class="mt-1 block truncate text-sm" :class="room.renter ? 'font-semibold' : 'text-soft'">{{ room.renter ?? (room.status === 'active' ? t('vacant') : '') }}</span>
                        <span class="block text-sm">{{ money(room.rent, room.currency) }}</span>
                        <span v-if="room.status !== 'active'" class="block text-sm font-semibold" :class="room.status === 'repair' ? 'text-repair' : 'text-soft'">
                            {{ t(`status_${room.status}`) }}
                        </span>
                    </Link>
                </li>
            </ul>
        </section>

        <div v-if="!rooms.length" class="panel text-center">
            <p class="font-title text-lg font-bold">{{ t('no_rooms') }}</p>
            <p v-if="canManage" class="text-soft">{{ t('no_rooms_help') }}</p>
        </div>
    </AppLayout>
</template>
