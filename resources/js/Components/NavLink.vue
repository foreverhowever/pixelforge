<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    href: String,
    active: Boolean,
});

const classes = computed(() => {
    return props.active
        ? 'inline-flex items-center rounded-md bg-indigo-50 px-3 py-2 text-sm font-medium leading-5 text-indigo-700 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500'
        : 'inline-flex items-center rounded-md px-3 py-2 text-sm font-medium leading-5 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500';
});
</script>

<template>
    <Link :href="href" :class="classes">
        <slot />
    </Link>
</template>
