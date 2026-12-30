<script setup>
import { Head } from '@inertiajs/vue3';
import logo from '../../images/serei-logo.png';
import LanguageSwitch from '../Components/LanguageSwitch.vue';
import ServerError from '../Components/ServerError.vue';
import { t } from '../lib/i18n';

// hideTitle: the button already says it. The title stays for screen readers.
defineProps({ title: String, hideTitle: Boolean });

// The brand puts one word of a large title in blue.
const nameParts = () => t('app_name').split(t('app_name_accent'));
</script>

<template>
    <Head :title="title" />
    <div class="mx-auto flex min-h-dvh max-w-sm flex-col px-5 py-4">
        <header class="flex items-center justify-between">
            <img :src="logo" alt="Serei" width="640" height="215" class="h-auto w-28" />
            <LanguageSwitch class="-mr-2" />
        </header>
        <main class="my-auto py-8">
            <p class="mb-6 font-title text-4xl leading-snug font-bold">{{ nameParts()[0] }}<span class="text-accent">{{ t('app_name_accent') }}</span>{{ nameParts()[1] }}</p>
            <h1 :class="hideTitle ? 'sr-only' : 'mb-4 text-xl'">{{ title }}</h1>
            <ServerError />
            <slot />
        </main>
    </div>
</template>
