<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import { day, dateTime, monthYear } from '../lib/format';
import { locale, t } from '../lib/i18n';

defineProps({ logs: Array, newer: String, older: String });

// Show a stored code such as "repair" in the reader's language.
function show(action, field, value) {
    if (value === null || value === undefined || value === '') return t('empty_value');
    if (field === 'month') return monthYear(value, locale());
    if (field === 'language') return t(`language_${value}`);
    if (field === 'role') return t(`role_${value}`);
    if (['is_special', 'reminders', 'is_billed'].includes(field)) return t(Number(value) ? 'yes' : 'no');
    if (field === 'method') return t(`method_${value}`);
    if (field === 'basis') return t(`basis_${value}`);
    if (field === 'type') return t(/^(room_meter|meter_)/.test(action) ? value : `${action.startsWith('expense.') ? 'expense' : action.startsWith('advance_') ? 'advance' : 'deposit'}_${value}`);
    if (field === 'id_type') return t(`id_${value}`);
    if (/^\d{4}-\d\d-\d\d$/.test(value)) return day(value, locale());
    if (field === 'status' && action.startsWith('lease.')) return t(`lease_status_${value}`);
    if (field === 'status') return t(action.startsWith('room.') ? `status_${value}` : `member_${value}`);

    return value;
}

const changes = (log) =>
    (log.action.endsWith('.created') && !/^(deposit_entry|advance_entry|lease_rent|lease_charge|meter_reading|meter_price|room_meter|invoice|payment|expense)\./.test(log.action)) || log.action.endsWith('.deleted')
        ? []
        : Object.keys(log.after).map((field) => ({
              field,
              before: field in log.before ? show(log.action, field, log.before[field]) : null,
              after: show(log.action, field, log.after[field]),
          }));
</script>

<template>
    <AppLayout :title="t('activity')">
        <ul v-if="logs.length" class="divide-y divide-line rounded-xl border border-line bg-white">
            <li v-for="log in logs" :key="log.id" class="p-4">
                <p><strong>{{ log.user ?? t('system') }}</strong> {{ t(`action_${log.action}`) }} <strong>{{ log.label }}</strong></p>
                <p v-for="change in changes(log)" :key="change.field" class="text-sm">
                    {{ t(`field_${change.field}`) }}: <template v-if="change.before !== null">{{ change.before }} → </template>{{ change.after }}
                </p>
                <p class="text-sm text-soft">{{ dateTime(log.at, locale()) }}</p>
            </li>
        </ul>
        <p v-else class="panel text-soft">{{ t('no_activity') }}</p>
        <div class="mt-4 flex justify-between">
            <Link v-if="newer" :href="newer" class="btn-quiet">← {{ t('newer') }}</Link><span v-else />
            <Link v-if="older" :href="older" class="btn-quiet">{{ t('older') }} →</Link>
        </div>
    </AppLayout>
</template>
