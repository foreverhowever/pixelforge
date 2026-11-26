<script setup>
import { ref } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({ user: Object });
const isOwnAccount = props.user?.id === usePage().props.auth.user.id;
const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    password: '',
    password_confirmation: '',
    is_admin: props.user?.is_admin ?? false,
});
const deletion = useForm({});
const confirmingDeletion = ref(false);

function save() {
    if (props.user) {
        form.put(route('admin.users.update', props.user.id));
    } else {
        form.post(route('admin.users.store'));
    }
}
</script>

<template>
    <AppLayout :title="user ? 'Edit user' : 'Create user'">
        <template #header>
            <h1 class="text-xl font-semibold text-slate-900">{{ user ? 'Edit user' : 'Create user' }}</h1>
        </template>

        <div class="mx-auto max-w-2xl px-4 py-6 sm:px-6">
            <form class="space-y-5 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="save">
                <div>
                    <InputLabel for="name" value="Name" />
                    <TextInput id="name" v-model="form.name" class="mt-1 block w-full" autocomplete="name" required />
                    <InputError :message="form.errors.name" />
                </div>
                <div>
                    <InputLabel for="email" value="Email" />
                    <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" autocomplete="email" required />
                    <InputError :message="form.errors.email" />
                </div>
                <div>
                    <InputLabel for="password" :value="user ? 'New password (optional)' : 'Password'" />
                    <TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full" autocomplete="new-password" :required="!user" />
                    <InputError :message="form.errors.password" />
                </div>
                <div>
                    <InputLabel for="password_confirmation" value="Confirm password" />
                    <TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" :required="!user || !!form.password" />
                </div>
                <div>
                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input v-model="form.is_admin" type="checkbox" :disabled="isOwnAccount" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        Administrator
                    </label>
                    <InputError :message="form.errors.is_admin" />
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <PrimaryButton :disabled="form.processing">{{ user ? 'Save changes' : 'Create user' }}</PrimaryButton>
                    <Link :href="route('admin.users.index')" class="text-sm font-medium text-slate-600 hover:underline">Cancel</Link>
                    <DangerButton v-if="user && !isOwnAccount" type="button" class="ms-auto" @click="confirmingDeletion = true">Delete user</DangerButton>
                </div>
            </form>

            <ConfirmationModal :show="confirmingDeletion" @close="confirmingDeletion = false">
                <template #title>Delete user</template>
                <template #content>
                    Permanently delete {{ user?.name }}’s account?
                    <InputError :message="deletion.errors.user" />
                </template>
                <template #footer>
                    <SecondaryButton @click="confirmingDeletion = false">Cancel</SecondaryButton>
                    <DangerButton class="ms-3" :disabled="deletion.processing" @click="deletion.delete(route('admin.users.destroy', user.id))">Delete user</DangerButton>
                </template>
            </ConfirmationModal>
        </div>
    </AppLayout>
</template>
