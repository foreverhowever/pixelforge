<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({ links: Array });
const label = (value) => value.replace(/&laquo;|&raquo;/g, '').trim();
</script>
<template>
    <nav v-if="links.length > 3" aria-label="Pagination" class="flex flex-wrap gap-2 border-t border-slate-200 p-4">
        <template v-for="(link, index) in links" :key="index">
            <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                class="rounded-lg border px-3 py-2 text-sm"
                :class="link.active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                :aria-current="link.active ? 'page' : undefined"
            >
                {{ label(link.label) }}
            </Link>
            <span v-else class="rounded-lg border border-slate-100 px-3 py-2 text-sm text-slate-400">{{ label(link.label) }}</span>
        </template>
    </nav>
</template>
