<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { dateTime } from '../lib/format';
import { locale, t } from '../lib/i18n';
import { shrinkPhoto } from '../lib/photo';

const props = defineProps({ documents: Array, url: String, title: String, add: String, missing: String, canDelete: { type: Boolean, default: true } });
const form = useForm({ file: null });

async function send(event) {
    const input = event.target;
    if (!input.files[0]) return;
    form.file = await shrinkPhoto(input.files[0]);
    form.post(props.url, { preserveScroll: true, onFinish: () => (input.value = '') });
}
const remove = (document) => window.confirm(t('delete_file_confirm')) && router.delete(`/documents/${document.id}`, { preserveScroll: true });
</script>

<template>
    <section class="panel">
        <h2 class="text-lg">{{ title }}</h2>
        <p class="mb-3 text-sm text-soft">{{ t('files_private') }}</p>
        <ul v-if="documents.length" class="mb-3 divide-y divide-line">
            <li v-for="document in documents" :key="document.id" class="flex flex-wrap items-center justify-between gap-x-4">
                <a :href="`/documents/${document.id}`" target="_blank" rel="noopener" class="link py-2">{{ t(`document_${document.kind}`) }}</a>
                <span class="text-sm text-soft">{{ dateTime(document.at, locale()) }}</span>
                <button v-if="canDelete" type="button" class="btn-danger" @click="remove(document)">{{ t('delete') }}</button>
            </li>
        </ul>
        <p v-else-if="missing" class="mb-3 rounded-lg bg-repair-wash px-3 py-2 text-sm font-semibold text-repair">{{ missing }}</p>
        <label class="btn-quiet cursor-pointer focus-within:border-accent" :class="{ 'opacity-60': form.processing }">
            {{ form.processing ? t('sending') : add }}
            <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only" :disabled="form.processing" @change="send" />
        </label>
        <p v-if="form.errors.file" class="mt-1 text-sm font-semibold text-danger">{{ form.errors.file }}</p>
    </section>
</template>
