<script setup>
import { router, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({ businesses: Array, can_create: Boolean });
const form = useForm({ name: '' });
const act = (business, action) => router.post(`/businesses/${business.id}/${action}`);
</script>

<template>
    <AppLayout :title="t('businesses')" back="/">
        <ul class="mb-6 max-w-lg space-y-3">
            <li v-for="business in businesses" :key="business.id" class="panel flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-title text-lg font-bold">{{ business.name }}</p>
                    <p class="text-soft">
                        {{ business.invited ? t('invited_as', { role: t(`role_${business.role}`) }) : t(`role_${business.role}`) }}
                    </p>
                </div>
                <p v-if="business.suspended" class="w-full rounded-lg bg-repair-wash px-3 py-2 text-sm font-semibold text-repair">{{ t('business_suspended') }}</p>
                <div v-else-if="business.invited" class="flex gap-2">
                    <button type="button" class="btn" @click="act(business, 'accept')">{{ t('accept') }}</button>
                    <button type="button" class="btn-quiet" @click="act(business, 'decline')">{{ t('decline') }}</button>
                </div>
                <span v-else-if="business.current" class="font-semibold"><span class="text-xl text-accent" aria-hidden="true">✓</span> {{ t('current') }}</span>
                <button v-else type="button" class="btn-quiet" @click="act(business, 'switch')">{{ t('open') }}</button>
            </li>
        </ul>
        <p v-if="!can_create" class="max-w-lg text-sm text-soft">{{ t('one_free_business') }}</p>
        <form v-else class="panel max-w-lg space-y-4" @submit.prevent="form.post('/businesses')">
            <h2 class="text-lg">{{ t('new_business') }}</h2>
            <Field v-model="form.name" :label="t('business_name')" :error="form.errors.name" required />
            <button class="btn-quiet" :disabled="form.processing">{{ t('create') }}</button>
        </form>
    </AppLayout>
</template>
