<script setup>
import { ref } from 'vue';
import { saveInvoice } from '../lib/invoiceFile';

const props = defineProps({ page: Object });
const busy = ref(false);
const failed = ref(false);

async function save(kind) {
    busy.value = true;
    failed.value = false;
    try {
        await saveInvoice(props.page, kind);
    } catch (error) {
        console.error(error);
        failed.value = true;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section class="panel">
        <h2 class="mb-2 text-lg">{{ t('download_title') }}</h2>
        <p class="mb-3 text-soft">{{ t('download_help') }}</p>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn-quiet" :disabled="busy" @click="save('image')">{{ t('download_image') }}</button>
            <button type="button" class="btn-quiet" :disabled="busy" @click="save('pdf')">{{ t('download_pdf') }}</button>
        </div>
        <p v-if="failed" role="alert" class="mt-2 text-sm font-semibold text-danger">{{ t('download_failed') }}</p>
    </section>
</template>
