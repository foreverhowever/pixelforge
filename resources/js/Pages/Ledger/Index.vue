<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import InputError from '@/Components/InputError.vue';
import Pagination from '@/Components/Pagination.vue';
import { money, dateTime } from '@/money';
const props = defineProps({ entries: Object, filters: Object, purchaseRequestId: String });
const filtersForm = useForm({ ...props.filters });
const purchase = useForm({ amount: 10, request_id: props.purchaseRequestId });
watch(() => props.purchaseRequestId, (id) => purchase.request_id = id);
const actions = { purchase: 'Credits purchased', reserved: 'Generation reserved', settled: 'Generation settled' };
const applyFilters = () => filtersForm.get(route('usage.index'), { preserveState: true, preserveScroll: true });
</script>
<template>
    <AppLayout title="Credit ledger">
        <template #header>
            <div>
                <p class="text-sm font-medium text-indigo-600">Your credit activity</p>
                <h2>Ledger</h2>
            </div>
        </template>
        <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-10 sm:px-6 lg:px-8">
            <section class="flex flex-wrap items-center justify-between gap-5 rounded-xl bg-white p-6 shadow-sm">
                <div>
                    <p class="text-sm text-slate-500">Available credits</p>
                    <p class="mt-2 text-3xl font-semibold text-indigo-700">{{ money($page.props.credits) }}</p>
                    <p class="mt-2 text-sm text-slate-500">Reservations are deducted until a generation finishes.</p>
                </div>
                <form
                    class="flex flex-col gap-2"
                    @submit.prevent="purchase.post(route('credits.store'), { preserveScroll: true })"
                >
                    <label for="credit-amount" class="text-sm font-medium">Add credits · simulated purchase</label>
                    <div class="flex gap-3">
                        <select id="credit-amount" v-model="purchase.amount">
                            <option v-for="amount in [5, 10, 25]" :key="amount" :value="amount">
                                $
                                {{ amount }}
                            </option>
                        </select>
                        <PrimaryButton :disabled="purchase.processing">Buy credits</PrimaryButton>
                    </div>
                    <InputError :message="purchase.errors.amount || purchase.errors.request_id" />
                    <p class="text-xs text-slate-500">No payment details required. No real money changes hands.</p>
                </form>
            </section>
            <section class="overflow-hidden bg-white shadow-sm">
                <div class="border-b border-slate-200 p-5">
                    <h3 class="font-semibold text-slate-900">Your credit activity</h3>
                    <p class="mt-1 text-sm text-slate-500">Purchases, reservations and settlements. All amounts are USD.</p>
                </div>
                <form
                    class="flex flex-wrap items-end gap-3 border-b border-slate-200 p-5"
                    @submit.prevent="applyFilters"
                >
                    <div class="flex flex-col gap-1">
                        <label for="ledger-from" class="text-sm">From (UTC)</label>
                        <input id="ledger-from" v-model="filtersForm.from" type="date" />
                    </div>
                    <div class="flex flex-col gap-1">
                        <label for="ledger-to" class="text-sm">To (UTC)</label>
                        <input id="ledger-to" v-model="filtersForm.to" type="date" />
                    </div>
                    <div class="flex flex-col gap-1">
                        <label for="ledger-action" class="text-sm">Action</label>
                        <select id="ledger-action" v-model="filtersForm.action">
                            <option value="">All actions</option>
                            <option v-for="(label, action) in actions" :key="action" :value="action">{{ label }}</option>
                        </select>
                    </div>
                    <PrimaryButton :disabled="filtersForm.processing">Filter</PrimaryButton>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                        @click="filtersForm.reset(); applyFilters()"
                    >
                        Clear
                    </button>
                    <InputError :message="filtersForm.errors.from || filtersForm.errors.to" />
                </form>
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Action</th>
                                <th>Generation</th>
                                <th>Details</th>
                                <th class="text-right">Change</th>
                                <th class="text-right">Available balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="entry in entries.data" :key="entry.id">
                                <td class="whitespace-nowrap">{{ dateTime(entry.created_at) }}</td>
                                <td class="whitespace-nowrap font-medium">{{ actions[entry.action] }}</td>
                                <td>{{ entry.generation_id ? '#' + entry.generation_id : '—' }}</td>
                                <td class="min-w-64">{{ entry.description }}</td>
                                <td
                                    class="whitespace-nowrap text-right"
                                    :class="entry.balance_change >= 0 ? 'text-emerald-700' : 'text-red-700'"
                                >
                                    {{ entry.balance_change > 0 ? '+' : '' }}
                                    {{ money(entry.balance_change) }}
                                </td>
                                <td class="whitespace-nowrap text-right">{{ money(entry.balance_after) }}</td>
                            </tr>
                            <tr v-if="!entries.data.length">
                                <td colspan="6" class="py-10 text-center">No credit activity found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :links="entries.links" />
            </section>
        </div>
    </AppLayout>
</template>
