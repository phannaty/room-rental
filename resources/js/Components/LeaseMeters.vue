<script setup>
import { useForm } from '@inertiajs/vue3';
import { day } from '../lib/format';
import { locale } from '../lib/i18n';
import Choices from './Choices.vue';
import Field from './Field.vue';
import Fold from './Fold.vue';
import VoidForm from './VoidForm.vue';

const props = defineProps({ lease: Object, readings: Array, today: String, canManage: Boolean });
const latest = props.lease.ended_on ?? props.today;
const form = useForm({ type: 'electricity', value: '', read_on: latest, new_meter: false });
const submit = () => form.post(`/leases/${props.lease.id}/readings`, { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <section class="panel">
        <h2 class="mb-2 text-lg">{{ t('meters') }}</h2>
        <ul v-if="readings.length" class="mb-3 divide-y divide-line">
            <li v-for="reading in readings" :key="reading.id" class="py-3">
                <p :class="{ 'text-soft line-through': reading.void_reason }">
                    {{ t(reading.type) }}: <strong>{{ reading.value.toLocaleString('en-US') }}</strong> {{ t(`unit_${reading.type}`) }}
                </p>
                <p class="text-sm text-soft">{{ day(reading.read_on, locale()) }}<template v-if="reading.is_start"> · {{ t('start_reading') }}</template></p>
                <p v-if="reading.void_reason" class="text-sm text-soft">{{ t('voided_because', { reason: reading.void_reason }) }}</p>
                <VoidForm v-else-if="canManage" :url="`/readings/${reading.id}/void`" />
            </li>
        </ul>
        <p v-else class="mb-3 text-soft">{{ t('no_readings') }}</p>
        <Fold v-if="canManage" :label="t('add_reading')">
            <form class="space-y-4" @submit.prevent="submit">
                <Choices v-model="form.type" columns :label="t('meter')" :error="form.errors.type" :options="['electricity', 'water'].map((value) => ({ value, label: t(value) }))" />
                <Field v-model="form.value" :label="t('meter_number')" :error="form.errors.value" inputmode="numeric" required />
                <Field v-model="form.read_on" :label="t('read_on')" :error="form.errors.read_on" type="date" :max="latest" required />
                <label class="flex min-h-11 items-center gap-3">
                    <input v-model="form.new_meter" type="checkbox" class="size-5 shrink-0 accent-accent" />
                    <span>{{ t('new_meter') }}<span class="block text-sm text-soft">{{ t('new_meter_help') }}</span></span>
                </label>
                <button class="btn" :disabled="form.processing">{{ t('save') }}</button>
            </form>
        </Fold>
    </section>
</template>
