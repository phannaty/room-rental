<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import Documents from '../../Components/Documents.vue';
import Field from '../../Components/Field.vue';
import Fold from '../../Components/Fold.vue';
import InvoiceList from '../../Components/InvoiceList.vue';
import LeaseAdvances from '../../Components/LeaseAdvances.vue';
import LeaseCharges from '../../Components/LeaseCharges.vue';
import LeaseDeposits from '../../Components/LeaseDeposits.vue';
import LeaseMeters from '../../Components/LeaseMeters.vue';
import LeasePeople from '../../Components/LeasePeople.vue';
import LeaseRents from '../../Components/LeaseRents.vue';
import LeaseStatus from '../../Components/LeaseStatus.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day, money } from '../../lib/format';
import { locale, t } from '../../lib/i18n';

const props = defineProps({
    today: String, lease: Object, occupants: Array, rents: Array, charges: Array,
    deposits: Array, balance: Object, documents: Array, renters: Array,
    meters: Array, readings: Array, invoices: Array,
    advances: Array, advance_balance: Object, has_rate: Boolean,
});
const page = usePage();
const canManage = page.props.account.can_manage_property;
const url = `/leases/${props.lease.id}`;
const end = useForm({ ended_on: props.today, electricity: '', water: '' });
const start = useForm({ bills_from: props.lease.starts_on, electricity: '', water: '', vehicles: 0 });
const cancel = () => window.confirm(t('cancel_draft_confirm')) && router.delete(url);
</script>

<template>
    <AppLayout :title="lease.renter" :back="`/rooms/${lease.room.id}`">
        <template v-if="canManage && lease.status !== 'ended'" #actions>
            <div class="flex gap-2">
                <Link :href="`${url}/edit`" class="btn-quiet">{{ t('edit') }}</Link>
            </div>
        </template>

        <p v-if="page.props.errors.lease" role="alert" class="mb-4 rounded-lg bg-repair-wash px-4 py-3 font-semibold text-repair">{{ page.props.errors.lease }}</p>

        <div class="grid items-start gap-4 sm:grid-cols-2">
            <section class="panel sm:col-span-2">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg">{{ lease.room.title }}</h2>
                    <LeaseStatus :status="lease.status" />
                </div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-4">
                    <div><dt class="text-sm text-soft">{{ t('rent_month') }}</dt><dd class="font-semibold">{{ money(lease.rent_now, lease.currency) }}</dd></div>
                    <div><dt class="text-sm text-soft">{{ t('starts_on') }}</dt><dd class="font-semibold">{{ day(lease.starts_on, locale()) }}</dd></div>
                    <div><dt class="text-sm text-soft">{{ t('ends_on') }}</dt><dd class="font-semibold">{{ day(lease.ends_on, locale()) || t('no_end') }}</dd></div>
                    <div v-if="lease.status !== 'draft'"><dt class="text-sm text-soft">{{ t('vehicles') }}</dt><dd class="font-semibold">{{ lease.vehicles }}</dd></div>
                    <div v-if="lease.ended_on"><dt class="text-sm text-soft">{{ t('ended_on') }}</dt><dd class="font-semibold">{{ day(lease.ended_on, locale()) }}</dd></div>
                    <div v-if="lease.certified_on"><dt class="text-sm text-soft">{{ t('certified_on') }}</dt><dd class="font-semibold">{{ day(lease.certified_on, locale()) }}</dd></div>
                </dl>
                <p v-if="lease.is_special" class="mt-3 rounded-lg bg-wash px-3 py-2 text-sm">{{ t('special_note', { date: day(lease.rent_locked_until, locale()) }) }}</p>
                <p v-if="lease.status === 'draft'" class="mt-3 text-sm text-soft">{{ t('draft_help') }}</p>
            </section>

            <section v-if="canManage && lease.status === 'draft'" class="panel sm:col-span-2">
                <h2 class="text-lg">{{ t('move_in') }}</h2>
                <p class="mb-4 text-sm text-soft">{{ t('move_in_help') }}</p>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="start.post(`${url}/start`)">
                    <Field v-for="type in ['electricity', 'water']" :key="type" v-model="start[type]" :label="`${t(type)} (${t(`unit_${type}`)})`" :error="start.errors[type]" inputmode="numeric" autocomplete="off" :optional="!meters.includes(type)" :required="meters.includes(type)" />
                    <Field v-model="start.vehicles" :label="t('vehicles')" :error="start.errors.vehicles" type="number" min="0" max="50" required />
                    <Field v-model="start.bills_from" :label="t('bills_from')" :error="start.errors.bills_from" :help="t('bills_from_help')" type="date" :min="lease.starts_on" required />
                    <div><button class="btn" :disabled="start.processing">{{ t('start_lease') }}</button></div>
                </form>
            </section>

            <LeasePeople :lease="lease" :occupants="occupants" :renters="renters" :today="today" :can-manage="canManage" />
            <LeaseDeposits v-if="canManage" :lease="lease" :deposits="deposits" :balance="balance" :today="today" />
            <LeaseAdvances v-if="canManage" :lease="lease" :advances="advances" :balance="advance_balance" :has-rate="has_rate" :today="today" />
            <LeaseMeters v-if="lease.status !== 'draft'" :lease="lease" :readings="readings" :today="today" :can-manage="canManage" />
            <LeaseRents :lease="lease" :rents="rents" :can-manage="canManage" />
            <LeaseCharges :lease="lease" :charges="charges" :can-manage="canManage" />
            <Documents v-if="canManage" :documents="documents" :url="`${url}/documents`" :title="t('signed_agreements')" :add="t('add_contract')" :missing="lease.status === 'active' ? t('no_agreement') : ''" :can-delete="page.props.account.can_manage_account" />
        </div>

        <section v-if="canManage && lease.status !== 'draft'" class="mt-6">
            <h2 class="mb-2 text-lg">{{ t('invoices') }}</h2>
            <InvoiceList v-if="invoices.length" :invoices="invoices" />
            <p v-else class="panel text-soft">{{ t('no_invoices') }}</p>
        </section>

        <div v-if="canManage" class="mt-6">
            <button v-if="lease.status === 'draft'" type="button" class="btn-danger" @click="cancel">{{ t('cancel_draft') }}</button>
            <Fold v-if="lease.status === 'active'" :label="t('end_lease')" danger>
                <form class="max-w-lg space-y-4" @submit.prevent="end.post(`${url}/end`)">
                    <p>{{ t('end_lease_help') }}</p>
                    <Field v-model="end.ended_on" :label="t('ended_on')" :error="end.errors.ended_on" type="date" :max="today" required />
                    <Field v-for="type in ['electricity', 'water']" :key="type" v-model="end[type]" :label="`${t('last_number')}: ${t(type)} (${t(`unit_${type}`)})`" :error="end.errors[type]" inputmode="numeric" autocomplete="off" :optional="!meters.includes(type)" :required="meters.includes(type)" />
                    <button class="btn" :disabled="end.processing">{{ t('end_lease') }}</button>
                </form>
            </Fold>
        </div>
    </AppLayout>
</template>
