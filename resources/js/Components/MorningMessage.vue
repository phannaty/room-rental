<script setup>
import { router } from '@inertiajs/vue3';

defineProps({ morning: Object });
const save = (on) => router.put('/profile/morning', { on }, { preserveScroll: true });
</script>

<template>
    <section class="panel mb-5 max-w-lg space-y-4">
        <h2 class="text-lg">{{ t('morning') }}</h2>
        <p>{{ t('morning_help') }}</p>
        <p v-if="!morning.connected" class="text-soft">{{ t('morning_connect') }}</p>
        <template v-else>
            <p class="font-semibold">{{ t(morning.on ? 'morning_on' : 'morning_off') }}</p>
            <button type="button" class="btn-quiet" @click="save(!morning.on)">{{ t(morning.on ? 'morning_turn_off' : 'morning_turn_on') }}</button>
        </template>
    </section>
</template>
