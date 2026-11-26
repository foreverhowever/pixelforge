<template>
    <div class="flex min-h-screen flex-col items-center justify-center gap-6 bg-slate-100 px-4 py-10">
        <slot name="logo" />
        <main class="w-full max-w-md overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <slot />
        </main>
        <p class="text-sm text-slate-400">Pixelforge · Image generation workspace</p>
    </div>
</template>
