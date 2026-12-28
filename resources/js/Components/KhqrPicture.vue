<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { shrinkPhoto } from '../lib/photo';

const props = defineProps({ currency: String, saved: Boolean });
const form = useForm({ file: null });
const version = ref(Date.now()); // The address stays the same, so this shows the new picture.
const url = `/khqr/${props.currency}`;

async function upload(event) {
    form.file = await shrinkPhoto(event.target.files[0]);
    event.target.value = '';
    if (form.file) form.post(url, { preserveScroll: true, onSuccess: () => (version.value = Date.now()) });
}
</script>

<template>
    <div>
        <h3 class="mb-2 font-semibold">KHQR · {{ t(currency.toLowerCase()) }}</h3>
        <img v-if="saved" :src="`${url}?v=${version}`" :alt="`KHQR ${currency}`" class="mb-2 max-h-64 rounded-lg border border-line" />
        <div class="flex flex-wrap gap-2">
            <label class="btn-quiet cursor-pointer focus-within:outline-2">
                {{ t(saved ? 'change_picture' : 'add_picture') }}
                <input type="file" accept="image/*" class="sr-only" :disabled="form.processing" @change="upload" />
            </label>
            <button v-if="saved" type="button" class="btn-danger" @click="router.delete(url, { preserveScroll: true })">{{ t('remove') }}</button>
        </div>
        <p v-if="form.errors.file" role="alert" class="mt-1 text-sm font-semibold text-danger">{{ form.errors.file }}</p>
    </div>
</template>
