<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({ staff: Array });
</script>

<template>
    <AppLayout :title="t('staff')">
        <template #actions>
            <Link href="/staff/create" class="btn">{{ t('add_staff') }}</Link>
        </template>
        <ul class="divide-y divide-line rounded-xl border border-line bg-white">
            <li v-for="member in staff" :key="member.id" class="flex items-center justify-between gap-3 p-4">
                <div class="min-w-0">
                    <p class="font-title font-bold">{{ member.name }} <span v-if="member.is_me" class="font-sans font-normal text-soft">({{ t('you') }})</span></p>
                    <p class="text-sm text-soft">{{ t(`role_${member.role}`) }} · {{ member.phone }}</p>
                    <p v-if="member.role === 'caretaker'" class="text-sm">{{ member.buildings.join(', ') || t('no_assigned') }}</p>
                    <p v-if="member.status !== 'active'" class="text-sm font-semibold text-repair">{{ t(`member_${member.status}`) }}</p>
                </div>
                <Link v-if="!member.is_me" :href="`/staff/${member.id}/edit`" class="btn-quiet shrink-0">{{ t('edit') }}</Link>
            </li>
        </ul>
    </AppLayout>
</template>
