<script setup lang="ts">
import PrimaryButton from '@/Components/PrimaryButton.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';
import { computed } from 'vue';

const props = defineProps<{
    status?: string;
}>();

const page = usePage();
const email = computed(() => (page.props as any).auth?.user?.email ?? '');

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);

const verificationLinkFailed = computed(
    () => props.status === 'verification-link-failed',
);
</script>

<template>
    <GuestLayout>
        <Head :title="__('auth.verify_email.title')" />

        <div class="mb-4 text-sm text-gray-600 dark:text-gray-400">
            {{ __('auth.verify_email.description') }}
        </div>

        <div
            v-if="email"
            class="mb-4 text-sm text-gray-600 dark:text-gray-400"
        >
            {{ __('auth.verify_email.sent_to', { email }) }}
            {{ __('auth.verify_email.spam_hint') }}
        </div>

        <div
            class="mb-4 text-sm font-medium text-green-600 dark:text-green-400"
            v-if="verificationLinkSent"
        >
            {{ __('auth.verify_email.link_sent') }}
        </div>

        <div
            class="mb-4 text-sm font-medium text-red-600 dark:text-red-400"
            v-if="verificationLinkFailed"
        >
            {{ __('auth.verify_email.link_failed') }}
        </div>

        <form @submit.prevent="submit">
            <div class="mt-4 flex items-center justify-between">
                <PrimaryButton
                    :class="{ 'opacity-25': form.processing }"
                    :disabled="form.processing"
                >
                    {{ __('auth.verify_email.resend_btn') }}
                </PrimaryButton>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:text-gray-400 dark:hover:text-gray-100 dark:focus:ring-offset-gray-800"
                >
                    {{ __('auth.verify_email.logout') }}
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
