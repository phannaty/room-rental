<script setup>
/** Without Telegram, a forgotten password needs help from Serei. "Later" hides this on this device for a week. */
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const KEY = 'telegram_reminder_later';
const WEEK = 7 * 24 * 60 * 60 * 1000;

function hidden() {
    try {
        return Date.now() - Number(localStorage.getItem(KEY)) < WEEK;
    } catch {
        return false; // Storage can be blocked. Then it simply shows again.
    }
}

const show = ref(!hidden());

function later() {
    show.value = false;
    try {
        localStorage.setItem(KEY, Date.now());
    } catch {
        // Hidden until the next visit.
    }
}
</script>

<template>
    <section v-if="show" class="panel mb-4">
        <h2 class="mb-1 text-lg">{{ t('my_telegram_connect') }}</h2>
        <p class="mb-3">{{ t('my_telegram_why') }}</p>
        <div class="flex flex-wrap gap-2">
            <Link href="/profile#telegram" class="btn-quiet">{{ t('my_telegram_connect') }}</Link>
            <button type="button" class="link min-h-11 px-3" @click="later">{{ t('later') }}</button>
        </div>
    </section>
</template>
