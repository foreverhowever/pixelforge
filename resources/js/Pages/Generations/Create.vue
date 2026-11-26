<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { money } from '@/money';
const props = defineProps({ requestId: String });
const page = usePage();
const form = useForm({ request_id: props.requestId, prompt: '', size: '1024x1024', quality: 'medium', reference_images: [] });
const references = ref('');
const quote = ref(null);
const quoteError = ref('');
const loading = ref(false);
let timer;
let controller;
const urls = computed(() => references.value.split('\n').map((url) => url.trim()).filter(Boolean));
const canAfford = computed(() => quote.value && page.props.credits >= quote.value.maximum_charge);
watch(() => [form.prompt, form.size, form.quality, references.value], () => {
    clearTimeout(timer);
    controller?.abort();
    quote.value = null;
    quoteError.value = '';
    loading.value = false;
    if (!form.prompt.trim()) return;
    loading.value = true;
    timer = setTimeout(estimate, 400);
});
async function estimate() {
    quoteError.value = '';
    loading.value = true;
    controller = new AbortController();
    const activeController = controller;
    try {
        const token = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.slice(11);
        const response = await fetch(route('generations.quote'), {
            method: 'POST', credentials: 'same-origin', signal: activeController.signal,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token || '') },
            body: JSON.stringify({ ...form.data(), reference_images: urls.value }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || 'Could not load pricing. Please try again.');
        quote.value = data;
    } catch (error) {
        if (error.name !== 'AbortError') quoteError.value = error.message;
    } finally {
        if (controller === activeController) loading.value = false;
    }
}
function submit() {
    if (!quote.value || !canAfford.value) return;
    form.reference_images = urls.value;
    form.post(route('generations.store'));
}
onBeforeUnmount(() => { clearTimeout(timer); controller?.abort(); });
</script>
<template>
    <AppLayout title="Generate image">
        <template #header>
            <div>
                <p class="text-sm font-medium text-indigo-600">Create something new</p>
                <h2>Generate image</h2>
            </div>
        </template>
        <div class="mx-auto grid max-w-7xl gap-6 px-4 py-10 sm:px-6 lg:grid-cols-3 lg:px-8">
            <form class="flex flex-col gap-6 rounded-xl bg-white p-6 shadow-sm lg:col-span-2" @submit.prevent="submit">
                <div class="flex flex-col gap-2">
                    <label for="prompt" class="text-sm font-medium">Prompt</label>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="6"
                        maxlength="4000"
                        required
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                    />
                    <p class="text-right text-xs text-slate-500">
                        {{ Array.from(form.prompt).length }}
                        / 4,000 characters
                    </p>
                    <InputError :message="form.errors.prompt" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <label for="size" class="text-sm font-medium">Image size</label>
                        <select id="size" v-model="form.size">
                            <option value="1024x1024">Square · 1024 × 1024</option>
                            <option value="1536x1024">Landscape · 1536 × 1024</option>
                            <option value="1024x1536">Portrait · 1024 × 1536</option>
                        </select>
                        <InputError :message="form.errors.size" />
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="quality" class="text-sm font-medium">Quality</label>
                        <select id="quality" v-model="form.quality">
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                        </select>
                        <InputError :message="form.errors.quality" />
                    </div>
                </div>
                <div class="flex flex-col gap-2">
                    <label for="references" class="text-sm font-medium">
                        Reference image URLs
                        <span class="font-normal text-slate-400">(optional)</span>
                    </label>
                    <textarea
                        id="references"
                        v-model="references"
                        rows="3"
                        placeholder="https://example.com/reference.png"
                    />
                    <p class="text-sm text-slate-500">One HTTP or HTTPS URL per line, up to four. References add to the generation cost.</p>
                    <InputError
                        v-for="(message, key) in form.errors"
                        :key="key"
                        :message="key.startsWith('reference_images') ? message : ''"
                    />
                </div>
                <InputError :message="form.errors.request_id" />
                <div class="flex items-center gap-4 border-t border-slate-100 pt-5">
                    <PrimaryButton :disabled="form.processing || !quote || !canAfford">
                        {{ form.processing ? 'Submitting…' : 'Generate image' }}
                    </PrimaryButton>
                    <Link :href="route('generations.index')" class="text-sm text-slate-500">View history</Link>
                </div>
            </form>
            <aside
                class="flex flex-col gap-5 self-start rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200"
                aria-live="polite"
            >
                <h3 class="font-semibold text-slate-900">Your price estimate</h3>
                <p v-if="loading" class="text-sm text-slate-500">Calculating price…</p>
                <div v-else-if="quote" class="flex flex-col gap-4">
                    <div>
                        <p class="text-3xl font-semibold text-indigo-700">{{ money(quote.estimated_charge) }}</p>
                        <p class="mt-1 text-sm text-slate-500">Estimated charge</p>
                    </div>
                    <div class="flex justify-between gap-3 border-t border-slate-100 pt-4 text-sm">
                        <span>Reserved now</span>
                        <span class="font-semibold">{{ money(quote.maximum_charge) }}</span>
                    </div>
                    <p v-if="!canAfford" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                        Not enough available credits.
                        <Link :href="route('usage.index')" class="font-semibold underline">Buy credits</Link>
                        to continue.
                    </p>
                </div>
                <p v-else-if="!quoteError" class="text-sm text-slate-500">Enter a prompt to see your estimate before submitting.</p>
                <p v-if="quoteError" role="alert" class="text-sm text-red-700">{{ quoteError }}</p>
                <button v-if="quoteError" type="button" class="self-start text-sm font-semibold text-indigo-700 hover:underline" @click="estimate">
                    Retry estimate
                </button>
                <p class="text-sm leading-relaxed text-slate-500">
                    Prices include a 25% markup. The final charge uses actual token usage and the provider’s rates when it accepts the request. If rates increase, the charge can exceed the reservation. We return unused credits when the generation finishes. Failed generations cost nothing.
                </p>
            </aside>
        </div>
    </AppLayout>
</template>
