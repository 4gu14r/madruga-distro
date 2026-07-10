<script setup lang="ts">
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => {
            form.reset();
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="__('auth.confirm_password.title')" />

        <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
            {{ __('auth.confirm_password.description') }}
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel for="password" :value="__('auth.confirm_password.fields.password')" />
                <TextInput
                    id="password"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.password"
                    required
                    autocomplete="current-password"
                    autofocus
                />
                
                <InputError class="mt-2" :message="form.errors.password ? __(form.errors.password) : null" />
            </div>

            <div class="mt-4 flex justify-end">
                <PrimaryButton
                    class="ms-4"
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    {{ __('auth.confirm_password.confirm_btn') }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>