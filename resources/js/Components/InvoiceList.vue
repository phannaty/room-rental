<script setup>
import { Link } from '@inertiajs/vue3';
import { day, money } from '../lib/format';
import { locale } from '../lib/i18n';
import InvoiceStatus from './InvoiceStatus.vue';

defineProps({ invoices: Array });
</script>

<template>
    <ul class="divide-y divide-line rounded-xl border border-line bg-white">
        <li v-for="invoice in invoices" :key="invoice.id">
            <Link :href="`/invoices/${invoice.id}`" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-4 hover:bg-wash" :class="{ 'text-soft': invoice.void_reason }">
                <span>
                    <span class="block font-title font-bold">{{ invoice.renter }}</span>
                    <span class="block text-sm">{{ invoice.code }} · {{ invoice.room }}</span>
                    <span class="block text-sm text-soft">{{ day(invoice.period_from, locale()) }} – {{ day(invoice.period_to, locale()) }}</span>
                </span>
                <span v-if="invoice.void_reason" class="text-sm font-semibold">{{ t('voided') }}</span>
                <span v-else class="sm:text-right">
                    <InvoiceStatus :status="invoice.status" />
                    <template v-if="invoice.status === 'paid'">
                        <span class="block font-semibold">{{ money(invoice.total_usd, 'USD') }}</span>
                        <span class="block text-sm">{{ money(invoice.total_khr, 'KHR') }}</span>
                    </template>
                    <template v-else>
                        <span class="block font-semibold">{{ money(invoice.left.usd, 'USD') }}</span>
                        <span class="block text-sm">{{ money(invoice.left.khr, 'KHR') }}</span>
                        <span class="block text-sm text-soft">{{ t('due_on') }}: {{ day(invoice.due_on, locale()) }}</span>
                    </template>
                </span>
            </Link>
        </li>
    </ul>
</template>
