<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LanguageSwitch from '../Components/LanguageSwitch.vue';
import ServerError from '../Components/ServerError.vue';

defineProps({ title: String, back: String });

const page = usePage();
const account = computed(() => page.props.account);
const links = computed(() => {
    if (page.props.user.must_change_password) return [];

    return [
        // Inside a business the admin link is in the header, because this bar is full.
        !account.value && page.props.user.is_admin && { href: '/admin', label: 'landlords', match: /^\/admin/ },
        account.value && { href: '/', label: 'nav_home', match: /^\/($|\?|buildings|rooms|leases|invoices|debts|report|expenses)/ },
        account.value && { href: '/renters', label: 'nav_renters', match: /^\/renters/ },
        account.value?.can_manage_account && { href: '/staff', label: 'nav_staff', match: /^\/staff/ },
        account.value?.can_manage_account && { href: '/activity', label: 'nav_activity', match: /^\/activity/ },
        account.value?.can_manage_account && { href: '/settings', label: 'nav_settings', match: /^\/settings/ },
        { href: '/profile', label: 'nav_profile', match: /^\/profile/ },
    ].filter(Boolean);
});
</script>

<template>
    <Head :title="title" />
    <div class="min-h-dvh pb-24 sm:pb-10">
        <header class="bg-ink text-white print:hidden">
            <div class="mx-auto flex max-w-4xl items-center justify-between gap-3 px-4 py-2">
                <Link v-if="!page.props.user.must_change_password" href="/businesses" class="flex min-h-11 min-w-0 flex-col justify-center py-1" :aria-label="t('switch_business')">
                    <span class="flex gap-1 font-title text-lg font-bold"><span class="truncate">{{ account?.name ?? t('app_name') }}</span><span aria-hidden="true">▾</span></span>
                    <span v-if="account" class="block text-sm">{{ t(account.support ? 'role_admin' : `role_${account.role}`) }}</span>
                </Link>
                <span v-else class="font-title text-lg font-bold">{{ t('app_name') }}</span>
                <div class="flex shrink-0 items-center gap-1 sm:gap-3">
                    <!-- While helping, "stop helping" below leads back there. -->
                    <Link v-if="account && !account.support && page.props.user.is_admin" href="/admin" class="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">{{ t('landlords') }}</Link>
                    <LanguageSwitch />
                    <button type="button" class="min-h-11 rounded-lg border border-white/60 px-3 font-semibold whitespace-nowrap hover:bg-white hover:text-ink" @click="router.post('/logout')">{{ t('log_out') }}</button>
                </div>
            </div>
        </header>

        <!-- At the thumb on a phone, under the header on a computer. -->
        <nav v-if="links.length" class="print:hidden fixed inset-x-0 bottom-0 z-10 border-t border-line bg-white pb-[env(safe-area-inset-bottom)] sm:static sm:border-t-0 sm:border-b">
            <div class="mx-auto flex max-w-4xl sm:gap-2 sm:px-2">
                <Link
                    v-for="link in links"
                    :key="link.href"
                    :href="link.href"
                    class="flex min-h-14 flex-1 items-center justify-center border-t-4 px-1 text-center text-sm font-semibold sm:min-h-12 sm:flex-none sm:border-t-0 sm:border-b-4 sm:px-3 sm:text-base"
                    :class="link.match.test(page.url) ? 'border-accent text-ink' : 'border-transparent text-soft'"
                    :aria-current="link.match.test(page.url) ? 'page' : undefined"
                >
                    {{ t(link.label) }}
                </Link>
            </div>
        </nav>

        <main class="mx-auto max-w-4xl px-4 py-5">
            <div v-if="account?.support" class="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-lg bg-repair-wash px-4 py-2 text-repair print:hidden">
                <p class="font-semibold">{{ t('helping', { name: account.name }) }}</p>
                <button type="button" class="min-h-11 font-semibold underline underline-offset-4" @click="router.post('/admin/leave')">{{ t('stop_helping') }}</button>
            </div>
            <p v-if="page.props.flash" role="status" class="mb-4 print:hidden rounded-lg bg-[#dff3e4] px-4 py-3 font-semibold text-[#14532d]">{{ page.props.flash }}</p>
            <ServerError />
            <Link v-if="back" :href="back" class="link inline-flex min-h-11 items-center print:hidden">← {{ t('back') }}</Link>
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl">{{ title }}</h1>
                <slot name="actions" />
            </div>
            <slot />
        </main>
    </div>
</template>
