<script setup>
import { watch } from 'vue';
import { Link, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import DashboardTabs from '@/Components/DashboardTabs.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { money, dateTime } from '@/money';
const props = defineProps({ summary: Object, recentGenerations: Array, hasActive: Boolean });
const { start, stop } = usePoll(3000, { only: ['summary', 'recentGenerations', 'hasActive', 'credits'], preserveScroll: true }, { autoStart: false });
watch(() => props.hasActive, (active) => active ? start() : stop(), { immediate: true });
</script>
<template>
    <AppLayout title="Dashboard">
        <template #header>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-indigo-600">Workspace overview</p>
                    <h2>Dashboard</h2>
                </div>
                <DashboardTabs :admin="false" />
            </div>
        </template>
        <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-10 sm:px-6 lg:px-8">
            <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div
                    v-for="stat in [{ label: 'Generations', value: summary.generations }, { label: 'Images generated', value: summary.succeeded }, { label: 'In progress', value: summary.active }, { label: 'Total spend', value: money(summary.spent) }]"
                    :key="stat.label"
                    class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200"
                >
                    <p class="text-sm text-slate-500">{{ stat.label }}</p>
                    <p class="mt-2 break-all text-2xl font-semibold text-slate-900">{{ stat.value }}</p>
                </div>
            </section>
            <section class="flex flex-wrap items-center justify-between gap-5 rounded-xl bg-white p-6 shadow-sm">
                <div>
                    <h3 class="font-semibold text-slate-900">Your credits</h3>
                    <p class="mt-2 text-2xl font-semibold text-indigo-700">
                        {{ money($page.props.credits) }}
                        available
                    </p>
                    <p class="mt-2 text-sm text-slate-500">
                        {{ money(summary.reserved) }}
                        reserved for active generations.
                    </p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <Link
                        :href="route('usage.index')"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                    >
                        Buy credits
                    </Link>
                    <Link
                        :href="route('generations.create')"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
                    >
                        Generate image
                    </Link>
                </div>
            </section>
            <section class="overflow-hidden bg-white shadow-sm">
                <div class="flex items-center justify-between gap-4 border-b border-slate-200 p-5">
                    <h3 class="font-semibold text-slate-900">Recent generations</h3>
                    <Link :href="route('generations.index')" class="text-sm font-medium text-indigo-600">View history</Link>
                </div>
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>Prompt</th>
                                <th>Status</th>
                                <th>Estimated</th>
                                <th>Actual</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="generation in recentGenerations" :key="generation.id">
                                <td class="max-w-sm truncate">{{ generation.prompt }}</td>
                                <td>
                                    <StatusBadge :status="generation.status" />
                                </td>
                                <td>{{ money(generation.estimated_charge) }}</td>
                                <td>{{ money(generation.actual_charge) }}</td>
                                <td class="whitespace-nowrap">{{ dateTime(generation.created_at) }}</td>
                            </tr>
                            <tr v-if="!recentGenerations.length">
                                <td colspan="5" class="py-10 text-center">No generations yet. Create your first image to get started.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
