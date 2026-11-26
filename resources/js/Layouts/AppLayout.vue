<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Banner from '@/Components/Banner.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import { roundedMoney } from '@/money';
defineProps({ title: String });
const menuOpen = ref(false);
const navigation = [
    { name: 'dashboard', label: 'Dashboard', match: 'dashboard' },
    { name: 'generations.create', label: 'Generate image', match: 'generations.create' },
    { name: 'generations.index', label: 'History', match: 'generations.index' },
    { name: 'usage.index', label: 'Ledger', match: 'usage.index' },
];
</script>
<template>
    <div class="app-shell flex min-h-screen flex-col bg-slate-100">
        <Head :title="title" />
        <Banner />
        <nav class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 shadow-sm backdrop-blur">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex h-16 justify-between gap-6">
                    <div class="flex min-w-0 items-center">
                        <Link
                            :href="route('dashboard')"
                            class="flex shrink-0 items-center gap-2 rounded-md text-lg font-bold tracking-tight text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2"
                        >
                            <span class="grid size-9 grid-cols-2 gap-1 rounded-lg bg-indigo-600 p-2" aria-hidden="true">
                                <span
                                    v-for="n in 4"
                                    :key="n"
                                    class="rounded-sm bg-white"
                                    :class="n === 4 ? 'opacity-40' : ''"
                                />
                            </span>
                            Pixelforge
                        </Link>
                        <div class="hidden h-full items-center gap-1 lg:ms-8 lg:flex">
                            <NavLink
                                v-for="item in navigation"
                                :key="item.name"
                                :href="route(item.name)"
                                :active="route().current(item.match)"
                            >
                                {{ item.label }}
                            </NavLink>
                        </div>
                    </div>
                    <div class="hidden shrink-0 items-center gap-2 lg:flex">
                        <Link
                            :href="route('usage.index')"
                            class="rounded-full bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 ring-1 ring-inset ring-indigo-200 transition hover:bg-indigo-100"
                        >
                            {{ roundedMoney($page.props.credits) }}
                            available
                        </Link>
                        <div class="relative ms-1 border-s border-slate-200 ps-3">
                        <Dropdown align="right" width="48">
                            <template #trigger>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-2 rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium leading-4 text-slate-700 transition hover:bg-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                >
                                    {{ $page.props.auth.user.name }}
                                    <svg class="ms-2 -me-0.5 size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                    </svg>
                                </button>
                            </template>
                            <template #content>
                                <template v-if="$page.props.isAdmin">
                                    <div class="block px-4 py-2 text-xs text-gray-400">Administration</div>
                                    <DropdownLink :href="route('admin.users.index')">Users</DropdownLink>
                                    <div class="border-t border-gray-200" />
                                </template>
                                <DropdownLink :href="route('profile.show')">Profile</DropdownLink>
                                <form @submit.prevent="router.post(route('logout'))">
                                    <DropdownLink as="button">Log out</DropdownLink>
                                </form>
                            </template>
                        </Dropdown>
                        </div>
                    </div>
                    <div class="flex items-center lg:hidden">
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white p-2 text-slate-500 shadow-sm transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            aria-label="Toggle navigation"
                            :aria-expanded="menuOpen"
                            aria-controls="mobile-navigation"
                            @click="menuOpen = !menuOpen"
                        >
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="menuOpen ? 'M6 18 18 6M6 6l12 12' : 'M4 6h16M4 12h16M4 18h16'" />
                            </svg>
                        </button>
                    </div>
                </div>
                <div
                    v-if="menuOpen"
                    id="mobile-navigation"
                    class="flex flex-col gap-1 border-t border-slate-200 bg-white px-3 py-3 lg:hidden"
                >
                    <Link
                        v-for="item in navigation"
                        :key="item.name"
                        :href="route(item.name)"
                        class="rounded-lg px-3 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        :class="route().current(item.match) ? 'bg-indigo-50 font-semibold text-indigo-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                    >
                        {{ item.label }}
                    </Link>
                    <div class="border-t border-slate-200 px-3 pt-3 text-sm text-slate-600">
                        {{ roundedMoney($page.props.credits) }} available
                    </div>
                    <Link v-if="$page.props.isAdmin" :href="route('admin.users.index')" class="rounded-lg px-3 py-2.5 text-sm hover:bg-slate-100">Users</Link>
                    <Link :href="route('profile.show')" class="px-3 py-2 text-sm">Profile</Link>
                    <button type="button" class="px-3 py-2 text-left text-sm" @click="router.post(route('logout'))">Log out</button>
                </div>
            </div>
        </nav>
        <header v-if="$slots.header" class="page-header border-b border-slate-200 bg-white">
            <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <slot name="header" />
            </div>
        </header>
        <main class="app-content flex-1 text-slate-700">
            <div v-if="$page.props.message" role="status" class="mx-auto max-w-7xl px-4 pt-6 sm:px-6 lg:px-8">
                <p class="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">{{ $page.props.message }}</p>
            </div>
            <slot />
        </main>
        <footer class="border-t border-slate-200 bg-white px-6 py-5 text-center text-sm text-slate-500">
            Pixelforge · Image generation workspace
        </footer>
    </div>
</template>
