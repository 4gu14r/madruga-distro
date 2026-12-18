<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { trans as __ } from 'laravel-vue-i18n';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';

const props = defineProps<{
    mustVerifyEmail?: boolean;
    status?: string;
    telegram: {
        can_manage: boolean;
        connected: boolean;
        pending_link_token_id: number | null;
        link_expired: boolean;
    };
}>();

const page = usePage<any>();
const telegramLinkUrl = computed<string | null>(() => page.props.flash?.telegram_link_url ?? null);
const linking = ref(false);
const confirming = ref(false);
const disconnecting = ref(false);

const createTelegramLink = () => {
    linking.value = true;
    router.post(route('profile.telegram.link'), {}, {
        preserveScroll: true,
        onFinish: () => linking.value = false,
    });
};

const confirmTelegramLink = () => {
    if (!props.telegram.pending_link_token_id) return;

    confirming.value = true;
    router.post(route('profile.telegram.confirm', props.telegram.pending_link_token_id), {}, {
        preserveScroll: true,
        onFinish: () => confirming.value = false,
    });
};

const disconnectTelegram = () => {
    if (!window.confirm(__('telegram.disconnect.confirm'))) return;

    disconnecting.value = true;
    router.delete(route('profile.telegram.disconnect'), {
        preserveScroll: true,
        onFinish: () => disconnecting.value = false,
    });
};

const refreshTelegramStatus = () => {
    router.reload({ only: ['telegram'], preserveScroll: true });
};
</script>

<template>
    <Head title="Profile" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                Profile
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <div class="bg-white p-4 shadow sm:rounded-lg sm:p-8 dark:bg-gray-800">
                    <UpdateProfileInformationForm
                        :must-verify-email="mustVerifyEmail"
                        :status="status"
                        class="max-w-xl"
                    />
                </div>

                <div
                    v-if="telegram.can_manage"
                    class="bg-white p-4 shadow sm:rounded-lg sm:p-8 dark:bg-gray-800"
                >
                    <section class="max-w-2xl space-y-4">
                        <div>
                            <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                                {{ __('telegram.title') }}
                            </h3>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                {{ __('telegram.description') }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold"
                                :class="telegram.connected
                                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300'
                                    : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'"
                            >
                                {{ telegram.connected ? __('telegram.status.connected') : __('telegram.status.disconnected') }}
                            </span>
                            <span
                                v-if="telegram.pending_link_token_id"
                                class="inline-flex items-center rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-300"
                            >
                                {{ __('telegram.status.pending') }}
                            </span>
                        </div>

                        <p
                            v-if="telegram.link_expired && !telegram.pending_link_token_id"
                            class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-900/20 dark:text-amber-200"
                        >
                            {{ __('telegram.link.expired') }}
                        </p>

                        <div class="flex flex-wrap gap-3">
                            <button
                                type="button"
                                :disabled="linking"
                                @click="createTelegramLink"
                                class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                {{ linking ? __('telegram.action.creating_link') : (telegram.connected ? __('telegram.action.reconnect') : __('telegram.action.connect')) }}
                            </button>

                            <button
                                v-if="telegram.pending_link_token_id"
                                type="button"
                                :disabled="confirming"
                                @click="confirmTelegramLink"
                                class="inline-flex items-center rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-500 disabled:opacity-60"
                            >
                                {{ confirming ? __('telegram.action.confirming') : __('telegram.action.confirm') }}
                            </button>

                            <button
                                v-if="telegram.pending_link_token_id"
                                type="button"
                                @click="refreshTelegramStatus"
                                class="inline-flex items-center rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                            >
                                {{ __('telegram.action.refresh') }}
                            </button>

                            <button
                                v-if="telegram.connected"
                                type="button"
                                :disabled="disconnecting"
                                @click="disconnectTelegram"
                                class="inline-flex items-center rounded-md border border-rose-300 px-4 py-2 text-sm font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-60 dark:border-rose-800 dark:text-rose-300 dark:hover:bg-rose-900/20"
                            >
                                {{ disconnecting ? __('telegram.action.disconnecting') : __('telegram.action.disconnect') }}
                            </button>
                        </div>

                        <div
                            v-if="telegramLinkUrl"
                            class="rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-sm dark:border-indigo-900/50 dark:bg-indigo-950/30"
                        >
                            <p class="font-medium text-indigo-900 dark:text-indigo-200">
                                {{ __('telegram.link.ready') }}
                            </p>
                            <p class="mt-1 text-indigo-800 dark:text-indigo-300">
                                {{ __('telegram.link.instructions') }}
                            </p>
                            <a
                                :href="telegramLinkUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="mt-3 inline-flex font-semibold text-indigo-700 underline underline-offset-2 dark:text-indigo-300"
                            >
                                {{ __('telegram.action.open_bot') }}
                            </a>
                        </div>

                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('telegram.security_note') }}
                        </p>
                    </section>
                </div>

                <div class="bg-white p-4 shadow sm:rounded-lg sm:p-8 dark:bg-gray-800">
                    <UpdatePasswordForm class="max-w-xl" />
                </div>

                <div class="bg-white p-4 shadow sm:rounded-lg sm:p-8 dark:bg-gray-800">
                    <DeleteUserForm class="max-w-xl" />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
