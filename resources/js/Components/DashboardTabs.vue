<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({ admin: Boolean });
</script>
<template>
    <nav v-if="$page.props.isAdmin" class="flex gap-1 rounded-lg bg-slate-100 p-1" aria-label="Dashboard views">
        <Link
            v-for="tab in [{ value: 'admin', label: 'App dashboard' }, { value: 'personal', label: 'Personal dashboard' }]"
            :key="tab.value"
            :href="route('dashboard', { view: tab.value })"
            class="rounded-md px-4 py-2 text-sm font-medium"
            :class="admin === (tab.value === 'admin') ? 'bg-white text-indigo-700 shadow-sm' : 'text-slate-600 hover:bg-white'"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
