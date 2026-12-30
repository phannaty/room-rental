<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { day } from '../lib/format';
import { locale } from '../lib/i18n';
import Field from './Field.vue';
import Fold from './Fold.vue';
import RenterPicker from './RenterPicker.vue';

const props = defineProps({ lease: Object, occupants: Array, renters: Array, today: String, canManage: Boolean });
const add = useForm({ renter: '', new_name: '', new_phone: '', different_person: false, moved_in: props.today > props.lease.starts_on ? props.today : props.lease.starts_on });
const submit = () => add.post(`/leases/${props.lease.id}/occupants`, { preserveScroll: true, onSuccess: () => add.reset() });
const report = (person) => router.post(`/occupants/${person.id}/report`, { reported_on: props.today }, { preserveScroll: true });
const leave = (person) => router.post(`/occupants/${person.id}/leave`, { moved_out: props.today }, { preserveScroll: true });
</script>

<template>
    <section class="panel">
        <h2 class="mb-2 text-lg">{{ t('people') }}</h2>
        <ul class="mb-3 divide-y divide-line">
            <li v-for="person in occupants" :key="person.id" class="py-3">
                <Link v-if="canManage || !person.moved_out" :href="`/renters/${person.renter}`" class="link">{{ person.name }}</Link>
                <span v-else class="font-semibold">{{ person.name }}</span>
                <span v-if="person.is_main" class="text-sm text-soft"> · {{ t('main_renter') }}</span>
                <span v-if="person.phone" class="block text-sm">{{ person.phone }}</span>
                <span class="block text-sm text-soft">
                    {{ t('moved_in') }}: {{ day(person.moved_in, locale()) }}
                    <template v-if="person.moved_out"> · {{ t('moved_out') }}: {{ day(person.moved_out, locale()) }}</template>
                </span>
                <span class="block text-sm" :class="person.reported_on ? 'text-soft' : 'font-semibold text-repair'">
                    {{ person.reported_on ? t('reported', { date: day(person.reported_on, locale()) }) : t('not_reported') }}
                </span>
                <span v-if="canManage && !person.moved_out && lease.status !== 'ended'" class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                    <button v-if="!person.reported_on" type="button" class="btn-quiet" @click="report(person)">{{ t('mark_reported') }}</button>
                    <button v-if="!person.is_main" type="button" class="btn-danger" @click="leave(person)">{{ t(lease.status === 'draft' ? 'remove' : 'moved_out_today') }}</button>
                </span>
            </li>
        </ul>
        <Fold v-if="canManage && lease.status !== 'ended'" :label="t('add_person')">
            <form class="space-y-4" @submit.prevent="submit">
                <RenterPicker :form="add" :renters="renters" :label="t('renter')" />
                <Field v-model="add.moved_in" :label="t('moved_in')" :error="add.errors.moved_in" type="date" :min="lease.starts_on" required />
                <button class="btn" :disabled="add.processing">{{ t('add_person') }}</button>
            </form>
        </Fold>
    </section>
</template>
