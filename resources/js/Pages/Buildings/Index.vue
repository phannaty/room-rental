<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import { money } from '../../lib/format';

defineProps({ buildings: Array, usage: Object, owed: Object });
const canManage = usePage().props.account.can_manage_property;
</script>

<template>
    <AppLayout :title="t('buildings')">
        <template v-if="canManage" #actions>
            <Link href="/buildings/create" class="btn">{{ t('add_building') }}</Link>
        </template>

        <div v-if="usage" class="mb-5">
            <p class="mb-1 text-soft">
                {{ usage.limit === null ? t('plan_usage_unlimited', usage) : t('plan_usage', usage) }}
            </p>
            <div v-if="usage.limit !== null" class="h-2 overflow-hidden rounded-full bg-line" aria-hidden="true">
                <div class="h-full rounded-full bg-accent" :style="{ width: `${Math.min(100, (usage.used / usage.limit) * 100)}%` }" />
            </div>
        </div>

        <Link v-if="owed?.count" href="/debts" class="panel mb-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 hover:border-accent">
            <span>
                <span class="block">{{ t('renters_owe') }}</span>
                <span class="block font-title text-xl font-bold">{{ money(owed.usd, 'USD') }}</span>
                <span class="block text-sm">{{ t('or') }} {{ money(owed.khr, 'KHR') }}</span>
            </span>
            <span class="text-sm">
                <span class="block">{{ t('unpaid_count', { count: owed.count }) }}</span>
                <strong v-if="owed.overdue" class="block text-danger">{{ t('overdue_count', { count: owed.overdue }) }}</strong>
            </span>
        </Link>

        <ul v-if="buildings.length" class="grid gap-3 sm:grid-cols-2">
            <li v-for="building in buildings" :key="building.id">
                <Link :href="`/buildings/${building.id}`" class="panel flex h-full items-center gap-4 hover:border-accent">
                    <span class="plate flex h-16 min-w-16 items-center justify-center px-3 text-2xl" aria-hidden="true">{{ building.active + building.repair }}</span>
                    <span class="min-w-0">
                        <span class="block font-title text-lg font-bold">{{ building.name }}</span>
                        <span v-if="building.address" class="block text-sm text-soft">{{ building.address }}</span>
                        <span class="block text-sm">
                            {{ t('rooms_count', { count: building.active + building.repair }) }}
                            <span v-if="building.vacant">· {{ t('vacant_count', { count: building.vacant }) }}{{ ' ' }}</span>
                            <span v-if="building.repair" class="font-semibold text-repair">· {{ t('repair_count', { count: building.repair }) }}</span>
                        </span>
                    </span>
                </Link>
            </li>
        </ul>
        <div v-else class="panel text-center">
            <p class="font-title text-lg font-bold">{{ t('no_buildings') }}</p>
            <p class="text-soft">{{ canManage ? t('no_buildings_help') : t('no_buildings_caretaker') }}</p>
        </div>
    </AppLayout>
</template>
