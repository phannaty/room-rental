<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import InvoiceList from '../../Components/InvoiceList.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day } from '../../lib/format';
import { locale } from '../../lib/i18n';

const props = defineProps({ building: Object, has_rate: Boolean, waiting: Array, invoices: Array, newer: String, older: String });
const page = usePage();
const ready = computed(() => props.waiting.filter((lease) => !lease.problem).length);
</script>

<template>
    <AppLayout :title="t('invoices')" :back="`/buildings/${building.id}`">
        <template v-if="ready" #actions>
            <button type="button" class="btn" @click="router.post(`/buildings/${building.id}/invoices`)">{{ t('make_invoices', { count: ready }) }}</button>
        </template>
        <p class="-mt-3 mb-5 text-soft">{{ building.name }}</p>
        <p v-if="page.props.errors.invoices" role="alert" class="mb-4 font-semibold text-danger">{{ page.props.errors.invoices }}</p>
        <p v-if="!has_rate" class="mb-4 rounded-lg bg-repair-wash px-4 py-3 font-semibold text-repair">
            {{ t('rate_missing') }} <Link v-if="page.props.account.can_manage_account" href="/settings" class="link">{{ t('nav_settings') }}</Link>
        </p>

        <template v-if="waiting.length">
            <h2 class="mb-2 text-lg">{{ t('next_invoices') }}</h2>
            <ul class="mb-6 divide-y divide-line rounded-xl border border-line bg-white">
                <li v-for="lease in waiting" :key="lease.id" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-4">
                    <span>
                        <Link :href="`/leases/${lease.id}`" class="link">{{ lease.room }} · {{ lease.renter }}</Link>
                        <span class="block text-sm text-soft">{{ day(lease.period.from, locale()) }} – {{ day(lease.period.to, locale()) }}</span>
                    </span>
                    <span class="text-sm font-semibold" :class="{ 'text-repair': ['needs_reading', 'needs_rate'].includes(lease.problem), 'text-soft': lease.problem === 'not_due' }">{{ t(`invoice_${lease.problem ?? 'ready'}`) }}</span>
                </li>
            </ul>
        </template>

        <h2 class="mb-2 text-lg">{{ t('made_invoices') }}</h2>
        <InvoiceList v-if="invoices.length" :invoices="invoices" />
        <p v-else class="panel text-soft">{{ t('no_invoices') }}</p>
        <div class="mt-4 flex justify-between">
            <Link v-if="newer" :href="newer" class="btn-quiet">← {{ t('newer') }}</Link><span v-else />
            <Link v-if="older" :href="older" class="btn-quiet">{{ t('older') }} →</Link>
        </div>
    </AppLayout>
</template>
