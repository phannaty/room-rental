<script setup>
import { Head } from '@inertiajs/vue3';
import logo from '../../images/serei-logo.png';
import LanguageSwitch from '../Components/LanguageSwitch.vue';
import ServerError from '../Components/ServerError.vue';
import { t } from '../lib/i18n';

defineProps({ title: String });

// The brand puts one word of a large title in blue.
const nameParts = () => t('app_name').split(t('app_name_accent'));
</script>

<template>
    <Head :title="title" />
    <div class="mx-auto flex min-h-dvh max-w-md flex-col px-4 py-4">
        <div class="self-end"><LanguageSwitch /></div>
        <main class="my-auto py-6">
            <div class="mb-8">
                <img :src="logo" alt="Serei" width="640" height="215" class="mb-5 h-auto w-2/5" />
                <p class="font-title text-5xl leading-snug font-bold">{{ nameParts()[0] }}<span class="text-accent">{{ t('app_name_accent') }}</span>{{ nameParts()[1] }}</p>
                <p class="mt-1 text-lg">{{ t('tagline') }}</p>
            </div>
            <div class="panel">
                <h1 class="mb-4 text-2xl">{{ title }}</h1>
                <ServerError />
                <slot />
            </div>
        </main>
    </div>
</template>
