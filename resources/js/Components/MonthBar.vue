<script setup>
/** Choose the month, and one building or all of them. */
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { monthYear } from '../lib/format';
import { locale, t } from '../lib/i18n';
import Field from './Field.vue';

const props = defineProps({ path: String, month: String, thisMonth: String, building: String, buildings: Array });

function move(step) {
    const [year, month] = props.month.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1 + step, 1)).toISOString().slice(0, 7);
}
const url = (month, building = props.building) => `${props.path}?month=${month}${building ? `&building=${building}` : ''}`;
const next = computed(() => move(1));
</script>

<template>
    <div class="mb-4 flex items-center justify-between gap-2">
        <Link :href="url(move(-1))" class="btn-quiet print:hidden" :aria-label="t('month_before')">←</Link>
        <p class="text-center font-title text-xl font-bold" aria-live="polite">{{ monthYear(month, locale()) }}</p>
        <Link v-if="next <= thisMonth" :href="url(next)" class="btn-quiet print:hidden" :aria-label="t('month_after')">→</Link>
        <span v-else class="w-12" />
    </div>
    <div v-if="buildings.length > 1" class="mb-4">
        <Field :label="t('building')">
            <template #default="{ id }">
                <select :id="id" :value="building" class="field" @change="router.get(url(month, $event.target.value))">
                    <option value="">{{ t('all_buildings') }}</option>
                    <option v-for="item in buildings" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
            </template>
        </Field>
    </div>
</template>
