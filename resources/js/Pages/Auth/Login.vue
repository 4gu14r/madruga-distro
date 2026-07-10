<script setup lang="ts">
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';

defineProps<{
    canResetPassword?: boolean;
    status?: string;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => {
            form.reset('password');
        },
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="__('auth.login.title')" />

        <div v-if="status" class="mb-4 text-sm font-medium text-green-600">
            {{ __(status) }}
        </div>

        <form @submit.prevent="submit">
            <div>
                <InputLabel for="email" :value="__('auth.login.fields.email')" />

                <TextInput
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    v-model="form.email"
                    required
                    autofocus
                    autocomplete="username"
                />

                <InputError class="mt-2" :message="form.errors.email ? __(form.errors.email) : null" />
            </div>

            <div class="mt-4">
                <InputLabel for="password" :value="__('auth.login.fields.password')" />

                <TextInput
                    id="password"
                    type="password"
                    class="mt-1 block w-full"
                    v-model="form.password"
                    required
                    autocomplete="current-password"
                />

                <InputError class="mt-2" :message="form.errors.password ? __(form.errors.password) : null" />
            </div>

            <div class="mt-4 block">
                <label class="flex items-center">
                    <Checkbox name="remember" v-model:checked="form.remember" />
                    <span class="ms-2 text-sm text-gray-600 dark:text-gray-400">
                        {{ __('auth.login.remember_me') }}
                    </span>
                </label>
            </div>

            <div class="mt-6 flex items-center justify-end">
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    {{ __('auth.login.submit_btn') }}
                </PrimaryButton>
            </div>
        </form>

        <div class="mt-6 border-t border-gray-200 pt-4 text-center dark:border-gray-700">
            <div class="text-sm text-gray-600 dark:text-gray-400">
                <span>{{ __('auth.login.no_account') ?? 'Não tem uma conta?' }}</span>
                <Link
                    :href="route('register')"
                    class="ms-1 rounded-md font-semibold text-indigo-600 underline hover:text-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:text-indigo-400 dark:hover:text-indigo-300"
                >
                    {{ __('auth.login.register_link') ?? 'Cadastre-se' }}
                </Link>
            </div>

            <div v-if="canResetPassword" class="mt-2">
                <Link
                    :href="route('password.request')"
                    class="rounded-md text-xs text-gray-500 underline hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:text-gray-400 dark:hover:text-gray-300"
                >
                    {{ __('auth.login.forgot_password') }}
                </Link>
            </div>
        </div>
    </GuestLayout>
</template>