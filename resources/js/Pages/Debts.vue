<script setup>
import InvoiceList from '../Components/InvoiceList.vue';
import AppLayout from '../Layouts/AppLayout.vue';
import { money } from '../lib/format';

defineProps({ summary: Object, invoices: Array });
</script>

<template>
    <AppLayout :title="t('debts')" back="/">
        <template v-if="invoices.length">
            <div class="panel mb-4">
                <p>{{ t('renters_owe') }}</p>
                <p class="font-title text-2xl font-bold">{{ money(summary.usd, 'USD') }}</p>
                <p>{{ t('or') }} <strong>{{ money(summary.khr, 'KHR') }}</strong></p>
                <p class="mt-1 text-sm">
                    {{ t('unpaid_count', { count: summary.count }) }}
                    <strong v-if="summary.overdue" class="text-danger">· {{ t('overdue_count', { count: summary.overdue }) }}</strong>
                </p>
            </div>
            <InvoiceList :invoices="invoices" />
        </template>
        <p v-else class="panel text-soft">{{ t('no_debts') }}</p>
    </AppLayout>
</template>
