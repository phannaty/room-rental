<script setup>
/** Signed papers from every lease of this renter. They are added on the lease, so each paper stays with its room. */
import { Link } from '@inertiajs/vue3';
import { dateTime } from '../lib/format';
import { locale } from '../lib/i18n';

defineProps({ agreements: Array });
</script>

<template>
    <section class="panel">
        <h2 class="text-lg">{{ t('signed_agreements') }}</h2>
        <p class="mb-2 text-sm text-soft">{{ t('files_private') }}</p>
        <ul class="divide-y divide-line">
            <li v-for="lease in agreements" :key="lease.lease" class="py-3">
                <p class="font-semibold">{{ lease.room }}</p>
                <p v-for="file in lease.files" :key="file.id" class="flex flex-wrap items-center justify-between gap-x-4">
                    <a :href="`/documents/${file.id}`" target="_blank" rel="noopener" class="link py-2">{{ t('document_contract') }}</a>
                    <span class="text-sm text-soft">{{ dateTime(file.at, locale()) }}</span>
                </p>
                <template v-if="!lease.files.length">
                    <p class="text-sm" :class="lease.status === 'active' ? 'font-semibold text-repair' : 'text-soft'">{{ t('no_agreement') }}</p>
                    <Link :href="`/leases/${lease.lease}`" class="link inline-block py-2">{{ t('add_on_lease') }}</Link>
                </template>
            </li>
        </ul>
    </section>
</template>
