<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import DashboardTabs from '@/Components/DashboardTabs.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import InputError from '@/Components/InputError.vue';
import { money, dateTime } from '@/money';
const props = defineProps({ summary: Object, daily: Array, byUser: Array, users: Array, filters: Object, reconciliation: Object });
const reconciliationDays = computed(() => [...(props.reconciliation?.days ?? [])]
    .sort((first, second) => second.date.localeCompare(first.date)));
const form = useForm({ ...props.filters, view: 'admin' });
function filter() { form.get(route('dashboard'), { preserveState: true, preserveScroll: true }); }
</script>
<template>
    <AppLayout title="App dashboard">
        <template #header>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-indigo-600">Operator overview</p>
                    <h2>App dashboard</h2>
                </div>
                <DashboardTabs :admin="true" />
            </div>
        </template>
        <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-10 sm:px-6 lg:px-8">
            <section class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div
                    v-for="stat in [{ label: 'Credit spend', value: money(summary.charged) }, { label: 'Provider costs', value: money(summary.provider_cost) }, { label: 'Profit', value: money(summary.profit) }, { label: 'Images generated', value: summary.generations }]"
                    :key="stat.label"
                    class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200"
                >
                    <p class="text-sm text-slate-500">{{ stat.label }}</p>
                    <p class="mt-2 break-all text-2xl font-semibold text-slate-900">{{ stat.value }}</p>
                </div>
            </section>
            <form class="flex flex-wrap items-end gap-3 rounded-xl bg-white p-5 shadow-sm" @submit.prevent="filter">
                <div class="flex flex-col gap-1">
                    <label for="report-from" class="text-sm">From (UTC)</label>
                    <input id="report-from" v-model="form.from" type="date" />
                </div>
                <div class="flex flex-col gap-1">
                    <label for="report-to" class="text-sm">To (UTC)</label>
                    <input id="report-to" v-model="form.to" type="date" />
                </div>
                <div class="flex flex-col gap-1">
                    <label for="report-user" class="text-sm">User</label>
                    <select id="report-user" v-model="form.user">
                        <option value="">All users</option>
                        <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
                    </select>
                </div>
                <PrimaryButton :disabled="form.processing">Filter</PrimaryButton>
                <InputError :message="form.errors.from || form.errors.to || form.errors.user" />
            </form>
            <section class="overflow-hidden bg-white shadow-sm">
                <div class="border-b border-slate-200 p-5">
                    <h3 class="font-semibold text-slate-900">Spend by day</h3>
                    <p class="mt-1 text-sm text-slate-500">Successful generations, attributed to their UTC completion date.</p>
                </div>
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>UTC day</th>
                                <th>Generations</th>
                                <th>Credit spend</th>
                                <th>Provider cost</th>
                                <th>Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="day in daily" :key="day.date">
                                <td>{{ day.date }}</td>
                                <td>{{ day.generations }}</td>
                                <td>{{ money(day.charged) }}</td>
                                <td>{{ money(day.provider_cost) }}</td>
                                <td class="font-semibold text-emerald-700">{{ money(BigInt(day.charged) - BigInt(day.provider_cost)) }}</td>
                            </tr>
                            <tr v-if="!daily.length">
                                <td colspan="5" class="py-10 text-center">No completed generations in this period.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="overflow-hidden bg-white shadow-sm">
                <div class="border-b border-slate-200 p-5">
                    <h3 class="font-semibold text-slate-900">Spend by user</h3>
                </div>
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Generations</th>
                                <th>Credit spend</th>
                                <th>Provider cost</th>
                                <th>Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in byUser" :key="row.user_id">
                                <td>
                                    <p class="font-medium text-slate-900">{{ row.user.name }}</p>
                                    <p class="text-xs text-slate-500">{{ row.user.email }}</p>
                                </td>
                                <td>{{ row.generations }}</td>
                                <td>{{ money(row.charged) }}</td>
                                <td>{{ money(row.provider_cost) }}</td>
                                <td class="font-semibold text-emerald-700">{{ money(BigInt(row.charged) - BigInt(row.provider_cost)) }}</td>
                            </tr>
                            <tr v-if="!byUser.length">
                                <td colspan="5" class="py-10 text-center">No user spend in this period.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="overflow-hidden bg-white shadow-sm">
                <div class="border-b border-slate-200 p-5">
                    <h3 class="font-semibold text-slate-900">Provider reconciliation</h3>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ reconciliation ? `Last checked ${dateTime(reconciliation.checked_at)} · ${reconciliation.from} to ${reconciliation.to} · All users` : 'Awaiting the first scheduled comparison with provider usage.' }}
                    </p>
                </div>
                <div v-if="reconciliation" class="max-h-96 overflow-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>UTC day</th>
                                <th>Local cost</th>
                                <th>Provider usage cost</th>
                                <th>Difference</th>
                                <th>Generation count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="day in reconciliationDays" :key="day.date">
                                <td>{{ day.date }}</td>
                                <td>{{ money(day.local_cost) }}</td>
                                <td>{{ money(day.provider_cost) }}</td>
                                <td :class="day.difference ? 'font-semibold text-red-700' : 'text-emerald-700'">
                                    {{ money(day.difference) }}
                                </td>
                                <td :class="day.local_generations !== day.provider_generations ? 'text-red-700' : ''">
                                    {{ day.local_generations }}
                                    local /
                                    {{ day.provider_generations }}
                                    provider
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
