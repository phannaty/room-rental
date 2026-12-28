<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({ renters: Array, q: String, newer: String, older: String });
const canManage = usePage().props.account.can_manage_property;
const search = ref(props.q);
</script>

<template>
    <AppLayout :title="t('renters')">
        <template v-if="canManage" #actions>
            <Link href="/renters/create" class="btn">{{ t('add_renter') }}</Link>
        </template>
        <form role="search" class="mb-4 flex gap-2" @submit.prevent="router.get('/renters', search ? { q: search } : {})">
            <input v-model="search" type="search" class="field" :placeholder="t('search_renters')" :aria-label="t('search_renters')" />
            <button class="btn-quiet shrink-0">{{ t('search') }}</button>
        </form>
        <ul v-if="renters.length" class="divide-y divide-line rounded-xl border border-line bg-white">
            <li v-for="renter in renters" :key="renter.id">
                <Link :href="`/renters/${renter.id}`" class="block p-4 hover:bg-wash">
                    <span class="block font-title font-bold">{{ renter.name }}</span>
                    <span class="block text-sm text-soft">{{ renter.phone ?? t('no_phone') }}</span>
                    <span class="block text-sm">{{ renter.rooms.join(', ') || t('no_room_now') }}</span>
                </Link>
            </li>
        </ul>
        <p v-else class="panel text-soft">{{ t(q ? 'no_renters_found' : 'no_renters') }}</p>
        <div class="mt-4 flex justify-between">
            <Link v-if="newer" :href="newer" class="btn-quiet">← {{ t('previous') }}</Link><span v-else />
            <Link v-if="older" :href="older" class="btn-quiet">{{ t('next') }} →</Link>
        </div>
    </AppLayout>
</template>
