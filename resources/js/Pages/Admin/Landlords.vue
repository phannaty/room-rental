<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day } from '../../lib/format';
import { locale, t } from '../../lib/i18n';

const props = defineProps({ totals: Object, landlords: Array, q: String, newer: String, older: String });
const search = ref(props.q);
</script>

<template>
    <AppLayout :title="t('landlords')">
        <p class="mb-4 text-soft">
            {{ t('landlords_count', { count: totals.all }) }}
            <strong v-if="totals.suspended" class="text-danger">· {{ t('suspended_count', { count: totals.suspended }) }}</strong>
        </p>
        <form role="search" class="mb-4 flex gap-2" @submit.prevent="router.get('/admin', search ? { q: search } : {})">
            <input v-model="search" type="search" class="field" :placeholder="t('search_landlords')" :aria-label="t('search_landlords')" />
            <button class="btn-quiet shrink-0">{{ t('search') }}</button>
        </form>
        <ul v-if="landlords.length" class="divide-y divide-line rounded-xl border border-line bg-white">
            <li v-for="landlord in landlords" :key="landlord.id">
                <Link :href="`/admin/landlords/${landlord.id}`" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-4 hover:bg-wash">
                    <span>
                        <span class="block font-title font-bold">{{ landlord.name }}</span>
                        <span v-for="owner in landlord.owners" :key="owner.phone" class="block text-sm">{{ owner.name }} · {{ owner.phone }}</span>
                    </span>
                    <span class="text-sm sm:text-right">
                        <strong v-if="landlord.suspended" class="block text-danger">{{ t('suspended') }}</strong>
                        <span class="block">{{ landlord.plan }}<template v-if="landlord.free_until"> · {{ t('free_until') }} {{ day(landlord.free_until, locale()) }}</template></span>
                        <span class="block text-soft">{{ landlord.room_limit === null ? t('plan_usage_unlimited', { used: landlord.rooms }) : t('plan_usage', { used: landlord.rooms, limit: landlord.room_limit }) }}</span>
                    </span>
                </Link>
            </li>
        </ul>
        <p v-else class="panel text-soft">{{ t('no_landlords') }}</p>
        <div class="mt-4 flex justify-between">
            <Link v-if="newer" :href="newer" class="btn-quiet">← {{ t('previous') }}</Link><span v-else />
            <Link v-if="older" :href="older" class="btn-quiet">{{ t('next') }} →</Link>
        </div>
    </AppLayout>
</template>
