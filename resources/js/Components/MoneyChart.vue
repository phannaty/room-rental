<script setup>
import { computed, ref } from 'vue';
import { money, monthName, shortDollars } from '../lib/format';
import { locale, t } from '../lib/i18n';

const props = defineProps({ months: Array });
const open = ref(null);
const top = computed(() => Math.max(...props.months.map((month) => month.usd), 1));
// The box of the first and last bar must stay inside the card.
const place = (i) => (i === 0 ? 'left-0' : i === props.months.length - 1 ? 'right-0' : 'left-1/2 -translate-x-1/2');
const label = (month) => `${monthName(month.month, locale())} ${month.month.slice(0, 4)}: ${money(month.usd, 'USD')}, ${t('payments_count', { count: month.count })}`;
</script>

<template>
    <!-- Every amount is written on its bar. Hover, tap or Tab shows the exact numbers. -->
    <ul class="flex h-52 border-b border-line">
        <li v-for="(month, i) in months" :key="month.month" class="relative flex-1">
            <button
                type="button"
                class="group flex size-full flex-col items-center justify-end"
                :aria-label="label(month)"
                @mouseenter="open = i"
                @mouseleave="open = null"
                @focus="open = i"
                @blur="open = null"
                @click="open = i"
            >
                <span class="mb-1 text-sm font-semibold tabular-nums">{{ shortDollars(month.usd) }}</span>
                <span class="w-6 rounded-t bg-accent group-hover:opacity-80" :style="{ height: `${(month.usd / top) * 78}%` }" />
            </button>
            <div v-if="open === i" class="pointer-events-none absolute top-0 z-10 w-max rounded-lg border border-line bg-white px-3 py-2 text-sm shadow-md" :class="place(i)" aria-hidden="true">
                <strong class="block text-base">{{ money(month.usd, 'USD') }}</strong>
                <span class="block">{{ t('or') }} {{ money(month.khr, 'KHR') }}</span>
                <span class="block text-soft">{{ t('payments_count', { count: month.count }) }}</span>
            </div>
        </li>
    </ul>
    <div class="flex pt-2 text-center text-sm text-soft" aria-hidden="true">
        <span v-for="month in months" :key="month.month" class="flex-1">{{ monthName(month.month, locale()) }}</span>
    </div>
</template>
