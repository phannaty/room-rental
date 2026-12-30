<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import MonthBar from '../Components/MonthBar.vue';
import AppLayout from '../Layouts/AppLayout.vue';
import { both, day, money } from '../lib/format';
import { locale, t } from '../lib/i18n';

const props = defineProps({ month: String, this_month: String, to: String, over: Boolean, building: String, buildings: Array, summary: Object, owed: Array, vacant: Array });

const file = computed(() => `/report/download?month=${props.month}${props.building ? `&building=${props.building}` : ''}`);

const billed = computed(() => props.summary.billed.parts.map((part) => ({ label: part.type === 'charge' ? t('other_charges') : t(`line_${part.type}`), text: both(part) })));
const spent = computed(() => props.summary.expenses.parts.map((part) => ({ label: t(`expense_${part.type}`), text: both(part) })));
const received = computed(() => ['cash', 'khqr'].map((method) => ({ label: t(`method_${method}`), text: both(props.summary.received[method]) })));
const notes = computed(() =>
    [
        ['report_early', props.summary.received.early],
        ['report_deposit', props.summary.deposit],
        ['report_advance', props.summary.advance],
    ]
        .filter(([, sum]) => sum.usd || sum.khr)
        .map(([key, sum]) => t(key, { amount: both(sum) })),
);
const result = computed(() => [
    { label: t('report_received'), sign: '+', usd: props.summary.received.worth.usd },
    { label: t('report_kept'), sign: '+', usd: props.summary.kept.worth?.usd ?? 0 },
    ...(props.summary.refunded.worth.khr ? [{ label: t('report_refunded'), sign: '−', usd: props.summary.refunded.worth.usd }] : []),
    { label: t('expenses'), sign: '−', usd: props.summary.expenses.worth.usd },
]);
</script>

<template>
    <AppLayout :title="t('monthly_report')" back="/">
        <template #actions>
            <!-- A file, not a page, so a normal link. -->
            <a :href="file" class="btn print:hidden">{{ t('download_excel') }}</a>
        </template>

        <MonthBar path="/report" :month="month" :this-month="this_month" :building="building" :buildings="buildings" />
        <p v-if="!over" class="mt-4 mb-4 rounded-lg bg-repair-wash px-4 py-3 font-semibold text-repair">{{ t('month_not_over') }}</p>

        <div class="mt-4 grid items-start gap-4 sm:grid-cols-2">
            <section v-for="part in [{ key: 'billed', rows: billed }, { key: 'received', rows: received }, { key: 'expenses', rows: spent }]" :key="part.key" class="panel">
                <h2 class="text-lg">{{ t(`report_${part.key}`) }}</h2>
                <p class="text-sm text-soft">{{ t(`report_${part.key}_help`) }}</p>
                <p class="mt-2 font-title text-2xl font-bold">{{ both(summary[part.key]) }}</p>
                <p v-if="summary[part.key].khr" class="text-sm">{{ t('all_together', { amount: money(summary[part.key].worth.usd, 'USD') }) }}</p>
                <dl class="mt-3 divide-y divide-line border-t border-line">
                    <div v-for="row in part.rows" :key="row.label" class="flex justify-between gap-4 py-2">
                        <dt>{{ row.label }}</dt>
                        <dd class="text-right font-semibold tabular-nums">{{ row.text }}</dd>
                    </div>
                </dl>
                <template v-if="part.key === 'received'">
                    <p v-for="note in notes" :key="note" class="mt-2 rounded-lg bg-wash px-3 py-2 text-sm">{{ note }}</p>
                </template>
            </section>

            <section class="panel">
                <h2 class="text-lg">{{ t(summary.profit?.usd < 0 ? 'loss' : 'profit') }}</h2>
                <p class="text-sm text-soft">{{ t('profit_help') }}</p>
                <template v-if="summary.profit">
                    <p class="mt-2 font-title text-2xl font-bold" :class="{ 'text-danger': summary.profit.usd < 0 }">{{ money(Math.abs(summary.profit.usd), 'USD') }}</p>
                    <p class="text-sm">{{ t('or') }} {{ money(Math.abs(summary.profit.khr), 'KHR') }}</p>
                    <dl class="mt-3 divide-y divide-line border-t border-line">
                        <div v-for="row in result" :key="row.label" class="flex justify-between gap-4 py-2">
                            <dt>{{ row.label }}</dt>
                            <dd class="shrink-0 text-right font-semibold tabular-nums">{{ row.sign }} {{ money(row.usd, 'USD') }}</dd>
                        </div>
                    </dl>
                </template>
                <p v-else class="mt-2 font-semibold text-repair">{{ t('profit_needs_rate') }}</p>
                <p v-if="building" class="mt-2 rounded-lg bg-wash px-3 py-2 text-sm">{{ t('expenses_one_building') }}</p>
                <Link :href="`/expenses?month=${month}${building ? `&building=${building}` : ''}`" class="link mt-2 inline-flex min-h-11 items-center print:hidden">{{ t('expenses') }} →</Link>
            </section>

            <section class="panel">
                <h2 class="text-lg">{{ t('report_owed') }}</h2>
                <p class="text-sm text-soft">{{ t('report_on_day', { date: day(to, locale()) }) }}<span class="block">{{ t('report_owed_help') }}</span></p>
                <p class="mt-2 font-title text-2xl font-bold">{{ money(summary.owed.usd, 'USD') }}</p>
                <p v-if="summary.owed.khr" class="text-sm">{{ t('or') }} {{ money(summary.owed.khr, 'KHR') }}</p>
                <ul v-if="owed.length" class="mt-3 divide-y divide-line border-t border-line">
                    <li v-for="invoice in owed" :key="invoice.id">
                        <Link :href="`/invoices/${invoice.id}`" class="flex items-center justify-between gap-4 py-2 hover:underline">
                            <span class="min-w-0"><strong class="block">{{ invoice.renter }}</strong><span class="block text-sm text-soft">{{ invoice.code }} · {{ invoice.room }}</span></span>
                            <strong class="shrink-0">{{ money(invoice.left.usd, 'USD') }}</strong>
                        </Link>
                    </li>
                </ul>
            </section>

            <section class="panel">
                <h2 class="text-lg">{{ t('report_rooms') }}</h2>
                <p class="text-sm text-soft">{{ t('report_on_day', { date: day(to, locale()) }) }}</p>
                <p class="mt-2 font-title text-2xl font-bold">{{ t('rented_count', { count: summary.rooms.rented }) }}</p>
                <p class="text-sm">
                    {{ t('vacant_count', { count: summary.rooms.vacant }) }}
                    <span v-if="summary.rooms.repair" class="font-semibold text-repair">· {{ t('repair_count', { count: summary.rooms.repair }) }}</span>
                </p>
                <div v-for="group in vacant" :key="group.building" class="mt-3 border-t border-line pt-3">
                    <p class="mb-2 text-sm font-semibold">{{ group.building }}</p>
                    <div class="flex flex-wrap gap-2">
                        <Link v-for="room in group.rooms" :key="room.id" :href="`/rooms/${room.id}`" class="plate plate-vacant inline-flex min-h-11 min-w-14 items-center justify-center px-3">{{ room.number }}</Link>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
