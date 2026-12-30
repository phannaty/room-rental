<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import Documents from '../../Components/Documents.vue';
import LeaseStatus from '../../Components/LeaseStatus.vue';
import RenterAgreements from '../../Components/RenterAgreements.vue';
import RenterTelegram from '../../Components/RenterTelegram.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { day } from '../../lib/format';
import { locale } from '../../lib/i18n';

defineProps({ renter: Object, stays: Array, agreements: Array, documents: Array, telegram: Object });
const { can_manage_property: canManage, can_manage_account: isOwner } = usePage().props.account;
</script>

<template>
    <AppLayout :title="renter.name" back="/renters">
        <template v-if="canManage" #actions>
            <Link :href="`/renters/${renter.id}/edit`" class="btn-quiet">{{ t('edit') }}</Link>
        </template>
        <div class="max-w-lg space-y-4">
            <section class="panel">
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3">
                    <div><dt class="text-sm text-soft">{{ t('phone') }}</dt><dd class="font-semibold"><a v-if="renter.phone" :href="`tel:${renter.phone.replace(/\s/g, '')}`" class="link">{{ renter.phone }}</a><template v-else>{{ t('no_phone') }}</template></dd></div>
                    <div v-if="renter.nationality"><dt class="text-sm text-soft">{{ t('nationality') }}</dt><dd class="font-semibold">{{ renter.nationality }}</dd></div>
                    <div v-if="renter.id_number"><dt class="text-sm text-soft">{{ t(`id_${renter.id_type}`) }}</dt><dd class="font-semibold">{{ renter.id_number }}</dd></div>
                </dl>
            </section>
            <section class="panel">
                <h2 class="mb-2 text-lg">{{ t('rooms_lived') }}</h2>
                <ul v-if="stays.length" class="divide-y divide-line">
                    <li v-for="stay in stays" :key="stay.id" class="flex flex-wrap items-center justify-between gap-2 py-3">
                        <span>
                            <Link :href="`/leases/${stay.lease}`" class="link">{{ stay.room }}</Link>
                            <span class="block text-sm text-soft">{{ day(stay.moved_in, locale()) }} – {{ day(stay.moved_out, locale()) || t('now') }}</span>
                        </span>
                        <LeaseStatus :status="stay.status" />
                    </li>
                </ul>
                <p v-else class="text-soft">{{ t('no_room_now') }}</p>
            </section>
            <RenterTelegram v-if="telegram" :renter="renter" :telegram="telegram" />
            <RenterAgreements v-if="agreements.length" :agreements="agreements" />
            <Documents v-if="canManage" :documents="documents" :url="`/renters/${renter.id}/documents`" :title="t('id_photos')" :add="t('add_id_photo')" />
            <p v-if="isOwner"><Link :href="`/renters/${renter.id}/merge`" class="link">{{ t('merge_link') }}</Link></p>
        </div>
    </AppLayout>
</template>
