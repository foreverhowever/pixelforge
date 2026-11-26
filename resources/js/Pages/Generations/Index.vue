<script setup>
import { watch } from 'vue';
import { Link, router, usePoll } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Pagination from '@/Components/Pagination.vue';
import { money, dateTime } from '@/money';
const props = defineProps({ generations: Object, hasActive: Boolean, filters: Object, quickAttempts: Number, maxAttempts: Number });
const { start, stop } = usePoll(3000, { only: ['generations', 'hasActive', 'credits'], preserveScroll: true }, { autoStart: false });
watch(() => props.hasActive, (active) => active ? start() : stop(), { immediate: true });
function filter(event) { router.get(route('generations.index'), { status: event.target.value }, { preserveState: true }); }
function expired(generation) { return generation.image_url_expires_at && new Date(generation.image_url_expires_at) <= new Date(); }
function isConfirmationPending(generation) {
    return generation.status === 'queued' && !generation.provider_id && generation.submission_attempts >= props.quickAttempts;
}
</script>
<template>
    <AppLayout title="Generation history">
        <template #header>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-indigo-600">Your image workspace</p>
                    <h2>Generation history</h2>
                </div>
                <Link
                    :href="route('generations.create')"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
                >
                    Generate image
                </Link>
            </div>
        </template>
        <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-10 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <p class="text-sm text-slate-500">
                    {{ generations.total }}
                    generations
                    <span v-if="hasActive">· Active generations update automatically</span>
                </p>
                <div class="flex items-center gap-3">
                    <label for="status" class="text-sm font-medium">Status</label>
                    <select id="status" :value="filters.status" class="text-sm" @change="filter">
                        <option value="">All statuses</option>
                        <option
                            v-for="status in ['queued', 'processing', 'succeeded', 'failed']"
                            :key="status"
                            :value="status"
                        >
                            {{ status }}
                        </option>
                    </select>
                </div>
            </div>
            <div v-if="!generations.data.length" class="rounded-xl bg-white p-12 text-center shadow-sm">
                <h3 class="font-semibold text-slate-900">No generations found</h3>
                <p class="mt-2 text-sm text-slate-500">Your images and their costs will appear here.</p>
            </div>
            <section class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="generation in generations.data"
                    :key="generation.id"
                    class="flex flex-col overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200"
                >
                    <div class="flex aspect-square items-center justify-center bg-slate-50">
                        <img
                            v-if="generation.image_url && !expired(generation)"
                            :src="generation.image_url"
                            :alt="generation.prompt"
                            loading="lazy"
                            class="size-full object-contain"
                            @error="($event.target.style.display = 'none')"
                        />
                        <p v-else class="p-6 text-center text-sm text-slate-400">
                            {{ expired(generation) ? 'Image URL expired' : generation.status === 'failed' ? 'No image generated' : 'Your image will appear here' }}
                        </p>
                    </div>
                    <div class="flex flex-1 flex-col gap-4 p-5">
                        <div class="flex items-center justify-between gap-3">
                            <StatusBadge :status="generation.status" :label="isConfirmationPending(generation) ? 'Confirmation pending' : undefined" />
                            <span class="text-xs text-slate-500">
                                {{ generation.size }}
                                ·
                                {{ generation.quality }}
                            </span>
                        </div>
                        <p class="line-clamp-3 text-sm font-medium leading-relaxed text-slate-900">{{ generation.prompt }}</p>
                        <p v-if="generation.error" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">{{ generation.error }}</p>
                        <Link
                            v-if="isConfirmationPending(generation) && generation.submission_attempts >= maxAttempts"
                            :href="route('generations.retry', generation.id)"
                            method="post"
                            as="button"
                            class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            Retry confirmation
                        </Link>
                        <dl class="mt-auto grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 text-sm">
                            <div>
                                <dt class="text-slate-500">Estimated</dt>
                                <dd class="mt-1 font-semibold">{{ money(generation.estimated_charge) }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Actual charge</dt>
                                <dd class="mt-1 font-semibold">{{ money(generation.actual_charge) }}</dd>
                            </div>
                        </dl>
                        <p class="text-xs text-slate-400">{{ dateTime(generation.created_at) }}</p>
                    </div>
                </article>
            </section>
            <Pagination :links="generations.links" />
        </div>
    </AppLayout>
</template>
