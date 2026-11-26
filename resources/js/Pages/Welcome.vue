<script setup>
import { Head, Link } from '@inertiajs/vue3';
</script>
<template>
    <div class="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-12">
        <Head title="Pixelforge" />
        <main class="flex w-full max-w-lg flex-col gap-6 rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
            <p class="text-sm font-semibold text-indigo-600">Pixelforge</p>
            <h1 class="text-3xl font-bold tracking-tight text-slate-900">Your image workspace</h1>
            <p class="leading-relaxed text-slate-500">
                Generate images, follow their progress and track every credit. See an estimate before you create and the actual charge when your image is ready.
            </p>
            <div class="flex flex-wrap gap-3">
                <Link
                    v-if="$page.props.auth.user"
                    :href="route('dashboard')"
                    class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white"
                >
                    Open dashboard
                </Link>
                <template v-else>
                    <Link
                        :href="route('register')"
                        class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white"
                    >
                        Create account
                    </Link>
                    <Link
                        :href="route('login')"
                        class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-slate-700"
                    >
                        Sign in
                    </Link>
                </template>
            </div>
            <p class="border-t border-slate-100 pt-5 text-xs text-slate-400">
                A simulated image provider. Credits are USD; purchases use no real money.
            </p>
        </main>
    </div>
</template>
