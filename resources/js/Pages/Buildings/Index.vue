<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import MoneyChart from '../../Components/MoneyChart.vue';
import RoomBar from '../../Components/RoomBar.vue';
import TelegramReminder from '../../Components/TelegramReminder.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day, money } from '../../lib/format';
import { locale, t } from '../../lib/i18n';

const props = defineProps({ buildings: Array, usage: Object, owed: Object, dashboard: Object, remind_telegram: Boolean });
const account = usePage().props.account;
const canManage = account.can_manage_property;

const sum = (key) => props.buildings.reduce((total, building) => total + building[key], 0);
const rooms = computed(() => {
    const [active, vacant, repair] = [sum('active'), sum('vacant'), sum('repair')];

    return { total: active + repair, rented: active - vacant, vacant, repair };
});
const thisMonth = computed(() => props.dashboard.received.at(-1));
const hasMoney = computed(() => props.dashboard.received.some((month) => month.count > 0));

const setup = computed(() => {
    const steps = props.dashboard?.setup;
    if (!steps) return null;
    const building = steps.building && `/buildings/${steps.building}`;

    return [
        { label: 'setup_rooms', done: steps.rooms, href: building ? `${building}/rooms/create` : '/buildings/create' },
        { label: 'setup_rate', done: steps.rate, href: account.can_manage_account ? '/settings' : null },
        { label: 'setup_prices', done: steps.prices, href: building ? `${building}/edit` : null },
        { label: 'setup_lease', done: steps.lease, href: steps.rooms ? building : null },
    ];
});

const todo = computed(() => {
    const { to_bill: toBill, ending, deposits, advances } = props.dashboard;

    return [
        props.owed.overdue && { key: 'overdue', href: '/debts', text: t('todo_overdue', { count: props.owed.overdue }), urgent: true },
        ...toBill.map((building) => ({ key: building.id, href: `/buildings/${building.id}/invoices`, text: t('todo_bill', building) })),
        ...ending.leases.map((lease) => ({
            key: lease.id,
            href: `/leases/${lease.id}`,
            text: t(lease.past ? 'todo_ended' : 'todo_ending', { renter: lease.renter, room: lease.room, date: day(lease.ends_on, locale()) }),
        })),
        ...[...deposits.leases.map((lease) => ({ ...lease, text: 'todo_deposit' })), ...advances.leases.map((lease) => ({ ...lease, text: 'todo_advance' }))].map((lease) => ({
            key: lease.text + lease.id,
            href: `/leases/${lease.id}`,
            text: t(lease.text, {
                renter: lease.renter,
                room: lease.room,
                amount: lease.held.map((part) => money(part.amount, part.currency)).join(' + '),
                date: day(lease.ended_on, locale()),
            }),
        })),
    ].filter(Boolean);
});
const moreEnding = computed(() => props.dashboard.ending.count - props.dashboard.ending.leases.length);
const moreAdvances = computed(() => props.dashboard.advances.count - props.dashboard.advances.leases.length);
const moreDeposits = computed(() => props.dashboard.deposits.count - props.dashboard.deposits.leases.length);
</script>

<template>
    <AppLayout :title="t('nav_home')">
        <template v-if="canManage" #actions>
            <Link href="/buildings/create" class="btn">{{ t('add_building') }}</Link>
        </template>

        <section v-if="setup" class="panel mb-4">
            <h2 class="mb-2 text-lg">{{ t('setup_title') }}</h2>
            <ol class="divide-y divide-line">
                <li v-for="(step, i) in setup" :key="step.label" class="flex min-h-12 items-center gap-3 py-1">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full font-semibold" :class="step.done ? 'bg-ink text-white' : 'border border-edge'" aria-hidden="true">{{ step.done ? '✓' : i + 1 }}</span>
                    <span v-if="step.done" class="text-soft">{{ t(step.label) }} <span class="sr-only">({{ t('setup_done') }})</span></span>
                    <Link v-else-if="step.href" :href="step.href" class="link inline-flex min-h-11 items-center">{{ t(step.label) }}</Link>
                    <span v-else>{{ t(step.label) }}</span>
                </li>
            </ol>
        </section>

        <TelegramReminder v-if="remind_telegram" />

        <div v-if="rooms.total" class="mb-4 grid gap-3" :class="dashboard && 'sm:grid-cols-2'">
            <div class="panel">
                <p class="text-soft">{{ t('rooms_rented') }}</p>
                <p class="font-title text-2xl font-bold">{{ t('rented_of', rooms) }}</p>
                <RoomBar class="my-2" v-bind="rooms" />
                <p class="text-sm">
                    {{ t('vacant_count', { count: rooms.vacant }) }}
                    <span v-if="rooms.repair" class="font-semibold text-repair">· {{ t('repair_count', { count: rooms.repair }) }}</span>
                </p>
            </div>
            <template v-if="dashboard">
                <Link href="/debts" class="panel hover:border-accent">
                    <span class="block text-soft">{{ t('renters_owe') }}</span>
                    <span class="block font-title text-2xl font-bold">{{ money(owed.usd, 'USD') }}</span>
                    <template v-if="owed.count">
                        <span class="block text-sm">{{ t('or') }} {{ money(owed.khr, 'KHR') }}</span>
                        <span class="block text-sm">
                            {{ t('unpaid_count', { count: owed.count }) }}
                            <strong v-if="owed.overdue" class="text-danger">· {{ t('overdue_count', { count: owed.overdue }) }}</strong>
                        </span>
                    </template>
                    <span v-else class="block text-sm">{{ t(hasMoney ? 'nothing_owed' : 'nothing_owed_yet') }}</span>
                </Link>
                <div class="panel">
                    <p class="text-soft">{{ t('received_this_month') }}</p>
                    <p class="font-title text-2xl font-bold">{{ money(thisMonth.usd, 'USD') }}</p>
                    <p v-if="thisMonth.khr" class="text-sm">{{ t('or') }} {{ money(thisMonth.khr, 'KHR') }}</p>
                    <p class="text-sm">{{ t('payments_count', { count: thisMonth.count }) }}</p>
                </div>
                <div class="panel">
                    <p class="text-soft">{{ t('rent_all_month') }}</p>
                    <p class="font-title text-2xl font-bold">
                        <span v-if="dashboard.rent.usd || !dashboard.rent.khr">{{ money(dashboard.rent.usd, 'USD') }}</span>
                        <span v-if="dashboard.rent.usd && dashboard.rent.khr"> + </span>
                        <span v-if="dashboard.rent.khr" class="whitespace-nowrap">{{ money(dashboard.rent.khr, 'KHR') }}</span>
                    </p>
                    <p class="text-sm">{{ t('rent_all_help') }}</p>
                </div>
            </template>
        </div>

        <template v-if="dashboard && !setup">
            <section class="panel mb-4">
                <h2 class="mb-1 text-lg">{{ t('to_do') }}</h2>
                <ul v-if="todo.length" class="divide-y divide-line">
                    <li v-for="item in todo" :key="item.key">
                        <Link :href="item.href" class="flex min-h-12 items-center justify-between gap-3 py-2 font-semibold hover:underline" :class="item.urgent && 'text-danger'">
                            {{ item.text }} <span aria-hidden="true">→</span>
                        </Link>
                    </li>
                    <li v-if="moreEnding > 0" class="py-3 text-soft">{{ t('todo_more_ending', { count: moreEnding }) }}</li>
                    <li v-if="moreDeposits > 0" class="py-3 text-soft">{{ t('todo_more_deposits', { count: moreDeposits }) }}</li>
                    <li v-if="moreAdvances > 0" class="py-3 text-soft">{{ t('todo_more_advances', { count: moreAdvances }) }}</li>
                </ul>
                <p v-else class="text-soft">{{ t('todo_none') }}</p>
            </section>
        </template>

        <h2 v-if="buildings.length" class="mt-6 mb-3 text-xl">{{ t('buildings') }}</h2>
        <ul v-if="buildings.length" class="mb-6 grid gap-3 sm:grid-cols-2">
            <li v-for="building in buildings" :key="building.id">
                <Link :href="`/buildings/${building.id}`" class="panel flex h-full items-center gap-4 hover:border-accent">
                    <span class="plate flex h-16 min-w-16 items-center justify-center px-3 text-2xl" aria-hidden="true">{{ building.active + building.repair }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-title text-lg font-bold">{{ building.name }}</span>
                        <span v-if="building.address" class="block text-sm text-soft">{{ building.address }}</span>
                        <RoomBar class="my-1.5" :rented="building.active - building.vacant" :vacant="building.vacant" :repair="building.repair" />
                        <span class="block text-sm">
                            {{ t('rented_count', { count: building.active - building.vacant }) }}
                            <span v-if="building.vacant">· {{ t('vacant_count', { count: building.vacant }) }}{{ ' ' }}</span>
                            <span v-if="building.repair" class="font-semibold text-repair">· {{ t('repair_count', { count: building.repair }) }}</span>
                        </span>
                    </span>
                </Link>
            </li>
        </ul>
        <div v-else class="panel mb-4 text-center">
            <p class="font-title text-lg font-bold">{{ t('no_buildings') }}</p>
            <p class="text-soft">{{ canManage ? t('no_buildings_help') : t('no_buildings_caretaker') }}</p>
        </div>

        <template v-if="dashboard && !setup">
            <section class="panel mb-4">
                <div class="flex flex-wrap items-center justify-between gap-x-4">
                    <h2 class="text-lg">{{ t('money_received') }}</h2>
                    <span class="flex flex-wrap gap-x-4">
                        <Link href="/expenses" class="link inline-flex min-h-11 items-center">{{ t('expenses') }} →</Link>
                        <Link href="/report" class="link inline-flex min-h-11 items-center">{{ t('monthly_report') }} →</Link>
                    </span>
                </div>
                <template v-if="hasMoney">
                    <p class="mb-4 text-sm text-soft">{{ t('money_received_help') }}</p>
                    <MoneyChart :months="dashboard.received" />
                </template>
                <p v-else class="text-soft">{{ t('no_money_yet') }}</p>
            </section>

            <section v-if="dashboard.payments.length" class="panel mb-4">
                <h2 class="mb-1 text-lg">{{ t('latest_payments') }}</h2>
                <ul class="divide-y divide-line">
                    <li v-for="payment in dashboard.payments" :key="payment.id">
                        <Link :href="payment.lease ? `/leases/${payment.lease}` : `/invoices/${payment.invoice}`" class="flex items-center justify-between gap-3 py-3 hover:underline">
                            <span class="min-w-0">
                                <strong class="block">{{ payment.renter }}</strong>
                                <span class="block text-sm text-soft">{{ payment.room }}</span>
                            </span>
                            <span class="shrink-0 text-right">
                                <strong class="block">{{ money(payment.amount, payment.currency) }}</strong>
                                <span class="block text-sm text-soft">{{ day(payment.paid_on, locale()) }}</span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>
        </template>

        <div v-if="usage" class="mt-5">
            <p class="mb-1 text-sm text-soft">{{ usage.limit === null ? t('plan_usage_unlimited', usage) : t('plan_usage', usage) }}</p>
            <div v-if="usage.limit !== null" class="h-2 overflow-hidden rounded-full bg-line" aria-hidden="true">
                <div class="h-full rounded-full bg-accent" :style="{ width: `${Math.min(100, (usage.used / usage.limit) * 100)}%` }" />
            </div>
        </div>
    </AppLayout>
</template>
