<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import LeaseStatus from '../../Components/LeaseStatus.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day, money } from '../../lib/format';
import { locale } from '../../lib/i18n';

defineProps({ building: Object, room: Object, leases: Array, can_lease: Boolean });
const canManage = usePage().props.account.can_manage_property;
</script>

<template>
    <AppLayout :title="t('room', { number: room.number })" :back="`/buildings/${building.id}`">
        <template v-if="canManage" #actions>
            <div class="flex gap-2">
                <Link :href="`/rooms/${room.id}/edit`" class="btn-quiet">{{ t('edit') }}</Link>
                <Link v-if="can_lease" :href="`/rooms/${room.id}/leases/create`" class="btn">{{ t('new_lease') }}</Link>
            </div>
        </template>

        <p class="-mt-3 mb-6 text-soft">
            <span class="block">{{ building.name }}</span>
            {{ t('usual_rent', { rent: money(room.rent, room.currency) }) }}
            <span v-if="room.status !== 'active'" class="font-semibold text-repair">· {{ t(`status_${room.status}`) }}</span>
            <span v-else-if="!room.occupied" class="font-semibold">· {{ t('vacant') }}</span>
            <span v-for="type in room.direct" :key="type" class="block">{{ t(type) }}: {{ t(`${type}_direct`) }}</span>
        </p>

        <h2 class="mb-2 text-lg">{{ t('leases') }}</h2>
        <ul v-if="leases.length" class="divide-y divide-line rounded-xl border border-line bg-white">
            <li v-for="lease in leases" :key="lease.id">
                <Link :href="`/leases/${lease.id}`" class="flex flex-wrap items-center justify-between gap-2 p-4 hover:bg-wash">
                    <span>
                        <span class="block font-title font-bold">{{ lease.renter }}</span>
                        <span class="text-sm text-soft">{{ day(lease.starts_on, locale()) }} – {{ day(lease.ended_on ?? lease.ends_on, locale()) || t('no_end') }}</span>
                    </span>
                    <LeaseStatus :status="lease.status" />
                </Link>
            </li>
        </ul>
        <p v-else class="panel text-soft">{{ t('no_leases') }}</p>
    </AppLayout>
</template>
