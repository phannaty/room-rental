<script setup>
/** The renter opens a one-time link on their own phone. Staff can show it or copy it into a chat. */
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ renter: Object, telegram: Object });
const form = useForm({});
const copied = ref(false);
const url = `/renters/${props.renter.id}/telegram`;

async function copy() {
    try {
        await navigator.clipboard.writeText(props.telegram.link);
        copied.value = true;
    } catch {
        copied.value = false; // The link is on screen, so it can still be copied by hand.
    }
}
</script>

<template>
    <section class="panel">
        <h2 class="mb-2 text-lg">Telegram</h2>
        <template v-if="telegram.connected">
            <p class="mb-3">✓ {{ t('telegram_connected') }}</p>
            <button type="button" class="btn-danger" :disabled="form.processing" @click="form.delete(url, { preserveScroll: true })">{{ t('disconnect') }}</button>
        </template>
        <template v-else-if="telegram.link">
            <p class="mb-2">{{ t('telegram_link_help') }}</p>
            <p class="mb-3 rounded-lg bg-wash p-3 text-sm break-all select-all">{{ telegram.link }}</p>
            <button type="button" class="btn-quiet" @click="copy">{{ t(copied ? 'copied' : 'copy_link') }}</button>
        </template>
        <template v-else>
            <p class="mb-3 text-soft">{{ t('telegram_why') }}</p>
            <button type="button" class="btn-quiet" :disabled="form.processing" @click="form.post(url, { preserveScroll: true })">{{ t('make_telegram_link') }}</button>
        </template>
    </section>
</template>
