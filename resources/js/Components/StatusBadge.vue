<script setup>
defineProps({ status: String, label: String });
const colors = {
    succeeded: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    failed: 'bg-red-50 text-red-700 ring-red-600/20',
    processing: 'bg-amber-50 text-amber-700 ring-amber-600/20',
    queued: 'bg-blue-50 text-blue-700 ring-blue-600/20',
};
</script>
<template>
    <span
        class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium capitalize ring-1 ring-inset"
        :class="colors[status]"
    >
        {{ label || status }}
    </span>
</template>
