<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import Field from '../Components/Field.vue';
import AppLayout from '../Layouts/AppLayout.vue';
import { day, money, monthYear } from '../lib/format';
import { locale, t } from '../lib/i18n';

const props = defineProps({ month: String, this_month: String, to: String, over: Boolean, building: String, buildings: Array, summary: Object, owed: Array, vacant: Array });

function move(step) {
    const [year, month] = props.month.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1 + step, 1)).toISOString().slice(0, 7);
}
const url = (month, building = props.building, path = '/report') => `${path}?month=${month}${building ? `&building=${building}` : ''}`;
const next = computed(() => move(1));

/** "$120 + 40,000 ៛": the two currencies are never mixed. */
const both = (row) => [(row.usd || !row.khr) && money(row.usd, 'USD'), row.khr && money(row.khr, 'KHR')].filter(Boolean).join(' + ');
const billed = computed(() => props.summary.billed.parts.map((part) => ({ label: part.type === 'charge' ? t('other_charges') : t(`line_${part.type}`), text: both(part) })));
const received = computed(() => ['cash', 'khqr'].map((method) => ({ label: t(`method_${method}`), text: both(props.summary.received[method]) })));
</script>

<template>
    <AppLayout :title="t('monthly_report')" back="/">
        <template #actions>
            <!-- A file, not a page, so a normal link. -->
            <a :href="url(month, building, '/report/download')" class="btn print:hidden">{{ t('download_excel') }}</a>
        </template>

        <div class="mb-4 flex items-center justify-between gap-2">
            <Link :href="url(move(-1))" class="btn-quiet print:hidden" :aria-label="t('month_before')">←</Link>
            <p class="text-center font-title text-xl font-bold" aria-live="polite">{{ monthYear(month, locale()) }}</p>
            <Link v-if="next <= this_month" :href="url(next)" class="btn-quiet print:hidden" :aria-label="t('month_after')">→</Link>
            <span v-else class="w-12" />
        </div>
        <Field v-if="buildings.length > 1" :label="t('building')" class="mb-4">
            <template #default="{ id }">
                <select :id="id" :value="building" class="field" @change="router.get(url(month, $event.target.value))">
                    <option value="">{{ t('all_buildings') }}</option>
                    <option v-for="item in buildings" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
            </template>
        </Field>
        <p v-if="!over" class="mt-4 mb-4 rounded-lg bg-repair-wash px-4 py-3 font-semibold text-repair">{{ t('month_not_over') }}</p>

        <div class="mt-4 grid items-start gap-4 sm:grid-cols-2">
            <section v-for="part in [{ key: 'billed', rows: billed }, { key: 'received', rows: received }]" :key="part.key" class="panel">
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
                <p v-if="part.key === 'received' && (summary.deposit.usd || summary.deposit.khr)" class="mt-2 rounded-lg bg-wash px-3 py-2 text-sm">
                    {{ t('report_deposit', { amount: both(summary.deposit) }) }}
                </p>
            </section>

            <section class="panel">
                <h2 class="text-lg">{{ t('report_owed') }}</h2>
                <p class="text-sm text-soft">{{ t('report_on_day', { date: day(to, locale()) }) }}. {{ t('report_owed_help') }}</p>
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
