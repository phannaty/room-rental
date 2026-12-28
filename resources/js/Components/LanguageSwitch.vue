<script setup>
import { router, usePage } from '@inertiajs/vue3';

const page = usePage();

function change() {
    const language = page.props.locale === 'km' ? 'en' : 'km';
    router.post('/language', { language }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (document.documentElement.lang = language),
    });
}
</script>

<template>
    <button type="button" class="min-h-11 px-2 font-semibold" @click="change">
        <span v-if="page.props.locale === 'km'" lang="en">English</span>
        <span v-else lang="km">ខ្មែរ</span>
    </button>
</template>
