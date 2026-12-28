<script setup>
/** Money rows are never deleted. They are voided, with a reason. */
import { useForm } from '@inertiajs/vue3';
import Field from './Field.vue';
import Fold from './Fold.vue';

const props = defineProps({ url: String });
const form = useForm({ reason: '' });
const submit = () => form.post(props.url, { preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <Fold :label="t('void')" danger>
        <form class="space-y-3" @submit.prevent="submit">
            <Field v-model="form.reason" :label="t('void_reason')" :error="form.errors.reason" required />
            <button class="btn-quiet" :disabled="form.processing">{{ t('void') }}</button>
        </form>
    </Fold>
</template>
