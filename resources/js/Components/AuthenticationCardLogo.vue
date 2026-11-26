<script setup>
import { Link } from '@inertiajs/vue3';
</script>
<template>
    <Link href="/" class="flex items-center gap-3 text-2xl font-bold tracking-tight text-slate-900">
        <span class="grid size-10 grid-cols-2 gap-1 rounded-lg bg-indigo-600 p-2" aria-hidden="true">
            <span v-for="n in 4" :key="n" class="rounded-sm bg-white" :class="n === 4 ? 'opacity-40' : ''" />
        </span>
        Pixelforge
    </Link>
</template>
