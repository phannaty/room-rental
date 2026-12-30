<script setup>
import { router, useForm } from '@inertiajs/vue3';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import Fold from '../../Components/Fold.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { dateTime, day } from '../../lib/format';
import { locale, t } from '../../lib/i18n';

const props = defineProps({ landlord: Object, plans: Array, logs: Array });
const url = `/admin/landlords/${props.landlord.id}`;
const plan = useForm({ plan: props.landlord.plan_code });
const suspend = useForm({ reason: '' });
const reopen = useForm({});
const keep = { preserveScroll: true };
const limit = (option) => (option.room_limit === null ? t('no_limit') : t('up_to_rooms', { count: option.room_limit }));
</script>

<template>
    <AppLayout :title="landlord.name" back="/admin">
        <div class="max-w-lg space-y-4">
            <p v-if="landlord.suspended" role="status" class="rounded-lg border-2 border-danger px-4 py-2 font-semibold text-danger">{{ t('suspended') }}</p>
            <section class="panel">
                <p class="mb-3 text-sm text-soft">{{ t('open_business_help') }}</p>
                <button type="button" class="btn" @click="router.post(`${url}/open`)">{{ t('open_business') }}</button>
            </section>
            <section class="panel">
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3">
                    <div v-for="owner in landlord.owners" :key="owner.phone" class="col-span-2">
                        <dt class="text-sm text-soft">{{ t('role_owner') }}</dt>
                        <dd class="font-semibold">{{ owner.name }} · <a :href="`tel:${owner.phone.replace(/\s/g, '')}`" class="link">{{ owner.phone }}</a></dd>
                    </div>
                    <div v-if="landlord.phone"><dt class="text-sm text-soft">{{ t('business_phone') }}</dt><dd class="font-semibold">{{ landlord.phone }}</dd></div>
                    <div><dt class="text-sm text-soft">{{ t('buildings') }}</dt><dd class="font-semibold">{{ landlord.buildings }}</dd></div>
                    <div><dt class="text-sm text-soft">{{ t('nav_rooms') }}</dt><dd class="font-semibold">{{ landlord.rooms }}</dd></div>
                    <div><dt class="text-sm text-soft">{{ t('active_staff') }}</dt><dd class="font-semibold">{{ landlord.staff }}</dd></div>
                    <div v-if="landlord.free_until"><dt class="text-sm text-soft">{{ t('free_until') }}</dt><dd class="font-semibold">{{ day(landlord.free_until, locale()) }}</dd></div>
                    <div><dt class="text-sm text-soft">{{ t('joined') }}</dt><dd class="font-semibold">{{ dateTime(landlord.joined, locale()) }}</dd></div>
                    <div v-if="landlord.last_active"><dt class="text-sm text-soft">{{ t('last_change') }}</dt><dd class="font-semibold">{{ dateTime(landlord.last_active, locale()) }}</dd></div>
                </dl>
            </section>

            <form class="panel space-y-4" @submit.prevent="plan.put(`${url}/plan`, keep)">
                <Choices v-model="plan.plan" :label="t('plan')" :error="plan.errors.plan" :options="plans.map((option) => ({ value: option.code, label: option.name, help: limit(option) }))" />
                <p class="text-sm text-soft">{{ t('plan_help') }}</p>
                <button class="btn" :disabled="plan.processing || plan.plan === landlord.plan_code">{{ t('save') }}</button>
            </form>

            <section class="panel">
                <h2 class="mb-2 text-lg">{{ t('history') }}</h2>
                <ul class="divide-y divide-line">
                    <li v-for="log in logs" :key="log.id" class="py-3">
                        <p><strong>{{ log.user ?? t('system') }}</strong> {{ t(`admin_${log.action}`) }}</p>
                        <p v-if="log.after" class="text-sm"><template v-if="log.before">{{ log.before }} → </template>{{ log.after }}</p>
                        <p class="text-sm text-soft">{{ dateTime(log.at, locale()) }}</p>
                    </li>
                </ul>
            </section>

            <button v-if="landlord.suspended" type="button" class="btn" :disabled="reopen.processing" @click="reopen.post(`${url}/reopen`, keep)">{{ t('reopen') }}</button>
            <Fold v-else :label="t('suspend')" danger>
                <form class="space-y-4" @submit.prevent="suspend.post(`${url}/suspend`, { ...keep, onSuccess: () => suspend.reset() })">
                    <p>{{ t('suspend_help') }}</p>
                    <Field v-model="suspend.reason" :label="t('suspend_reason')" :error="suspend.errors.reason" :help="t('suspend_reason_help')" required />
                    <button class="btn-quiet" :disabled="suspend.processing">{{ t('suspend') }}</button>
                </form>
            </Fold>
        </div>
    </AppLayout>
</template>
