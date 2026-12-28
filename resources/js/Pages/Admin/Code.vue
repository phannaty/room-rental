<script setup>
import { useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({ can_send: Boolean, waiting: Boolean, minutes: Number });
const form = useForm({ code: '' });
const ask = useForm({});
const check = () => form.post('/admin/code/check', { onError: () => form.reset() });
</script>

<template>
    <AppLayout :title="t('admin_code_title')">
        <section class="panel max-w-lg space-y-4">
            <template v-if="!can_send">
                <p class="font-semibold">{{ t('admin_code_connect') }}</p>
                <p>{{ t('admin_code_connect_help') }}</p>
                <code class="block rounded-lg bg-wash p-3 text-sm break-all select-all">php artisan user:admin "{{ $page.props.user.phone }}" --telegram</code>
            </template>
            <template v-else>
                <form v-if="waiting" class="space-y-4" @submit.prevent="check">
                    <p>{{ t('admin_code_sent', { minutes }) }}</p>
                    <Field v-model="form.code" :label="t('admin_code')" :error="form.errors.code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required />
                    <button class="btn" :disabled="form.processing">{{ t('admin_code_enter') }}</button>
                </form>
                <p v-else>{{ t('admin_code_why') }}</p>
                <p v-if="!waiting && form.errors.code" role="alert" class="text-sm font-semibold text-danger">{{ form.errors.code }}</p>
                <button type="button" :class="waiting ? 'btn-quiet' : 'btn'" :disabled="ask.processing" @click="ask.post('/admin/code', { onSuccess: () => form.clearErrors() })">{{ t(waiting ? 'admin_code_again' : 'admin_code_send') }}</button>
                <p v-if="ask.errors.code" role="alert" class="text-sm font-semibold text-danger">{{ ask.errors.code }}</p>
            </template>
        </section>
    </AppLayout>
</template>
