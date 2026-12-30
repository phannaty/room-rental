<script setup>
import { computed } from 'vue';
import InvoiceDownload from '../../Components/InvoiceDownload.vue';
import InvoicePayments from '../../Components/InvoicePayments.vue';
import InvoiceStatus from '../../Components/InvoiceStatus.vue';
import InvoiceTelegram from '../../Components/InvoiceTelegram.vue';
import VoidForm from '../../Components/VoidForm.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day, money } from '../../lib/format';
import { locale } from '../../lib/i18n';
import { lineDetail, lineName, rateNote, toPay } from '../../lib/invoice';

const props = defineProps({ business: Object, invoice: Object, lines: Array, payments: Array, deposit: Object, today: String, khqr: Array, telegram: Object });

const pay = computed(() => toPay(props.invoice));

const print = () => window.print();
</script>

<template>
    <AppLayout :title="invoice.code" :back="`/leases/${invoice.lease}`">
        <template #actions>
            <button type="button" class="btn-quiet print:hidden" @click="print">{{ t('print') }}</button>
        </template>
        <article class="panel max-w-lg print:max-w-none print:border-0 print:p-0">
            <p v-if="invoice.void_reason" role="status" class="mb-4 rounded-lg border-2 border-danger px-4 py-2 font-semibold text-danger">{{ t('voided_because', { reason: invoice.void_reason }) }}</p>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-title text-xl font-bold">{{ business.name }}</p>
                <InvoiceStatus v-if="!invoice.void_reason" :status="invoice.status" />
            </div>
            <p v-if="business.phone" class="text-sm">{{ business.phone }}</p>

            <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 border-t border-line pt-4">
                <div><dt class="text-sm text-soft">{{ t('renter') }}</dt><dd class="font-semibold">{{ invoice.renter }}</dd></div>
                <div><dt class="text-sm text-soft">{{ t('room_label') }}</dt><dd class="font-semibold">{{ invoice.room }}</dd></div>
                <div class="col-span-2"><dt class="text-sm text-soft">{{ t('period') }}</dt><dd class="font-semibold">{{ day(invoice.period_from, locale()) }} – {{ day(invoice.period_to, locale()) }}</dd></div>
                <div><dt class="text-sm text-soft">{{ t('issued_on') }}</dt><dd class="font-semibold">{{ day(invoice.issued_on, locale()) }}</dd></div>
                <div><dt class="text-sm text-soft">{{ t('due_on') }}</dt><dd class="font-semibold">{{ day(invoice.due_on, locale()) }}</dd></div>
            </dl>

            <ul class="mt-4 divide-y divide-line border-y border-line">
                <li v-for="line in lines" :key="line.id" class="flex justify-between gap-4 py-3">
                    <span class="min-w-0"><span class="block font-semibold">{{ lineName(line) }}</span><span class="block text-sm text-soft">{{ lineDetail(line) }}</span></span>
                    <span class="shrink-0 font-semibold tabular-nums">{{ money(line.amount, line.currency) }}</span>
                </li>
            </ul>

            <div class="mt-4 rounded-lg bg-ink px-4 py-3 text-white print:border print:border-ink print:bg-white print:text-ink">
                <p>{{ pay.label }}</p>
                <p class="font-title text-2xl font-bold">{{ money(pay.usd, 'USD') }}</p>
                <p>{{ t('or') }} <span class="font-title text-xl font-bold">{{ money(pay.khr, 'KHR') }}</span></p>
                <p v-if="pay.partly" class="mt-1 text-sm">{{ t('invoice_total') }}: {{ money(invoice.total_usd, 'USD') }} {{ t('or') }} {{ money(invoice.total_khr, 'KHR') }}</p>
            </div>
            <p class="mt-2 text-sm text-soft">{{ rateNote(invoice) }}</p>
            <div v-if="khqr.length && !pay.paid && !invoice.void_reason" class="mt-4 border-t border-line pt-4">
                <p class="mb-2 font-semibold">{{ t('scan_to_pay') }}</p>
                <div class="grid grid-cols-2 gap-3">
                    <figure v-for="currency in khqr" :key="currency">
                        <img :src="`/khqr/${currency}`" :alt="`KHQR ${currency}`" class="max-h-72 w-full rounded-lg border border-line object-contain" />
                        <figcaption class="mt-1 text-center text-sm">{{ t(currency.toLowerCase()) }}</figcaption>
                    </figure>
                </div>
            </div>
        </article>
        <div class="mt-4 max-w-lg space-y-4 print:hidden">
            <InvoiceDownload v-if="!invoice.void_reason" :page="{ business, invoice, lines, khqr }" />
            <InvoicePayments :invoice="invoice" :payments="payments" :deposit="deposit" :today="today" />
            <InvoiceTelegram v-if="telegram.ready && !invoice.void_reason" :invoice="invoice" :telegram="telegram" />
            <VoidForm v-if="invoice.can_void && !payments.some((payment) => !payment.void_reason && payment.method !== 'advance')" :url="`/invoices/${invoice.id}/void`" /></div>
    </AppLayout>
</template>
