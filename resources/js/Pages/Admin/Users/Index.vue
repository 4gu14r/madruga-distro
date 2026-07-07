<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';
import { ref } from 'vue';

import Pagination from '@/Components/Pagination.vue';

const props = defineProps<{
    users: {
        data: Array<any>;
        links: Array<any>;
        current_page: number;
        last_page: number;
        from: number;
        to: number;
        total: number;
    };
    roles: Array<{ id: number; name: string; label?: string }>;
}>();

const isModalOpen = ref(false);
const selectedUser = ref<any>(null);

const form = useForm({
    roles: [] as number[],
});

const openEditModal = (user: any) => {
    selectedUser.value = user;
    form.roles = user.roles.map((role: any) => role.id);
    isModalOpen.value = true;
};

const submitForm = () => {
    form.put(route('admin.users.update', selectedUser.value.id), {
        onSuccess: () => {
            isModalOpen.value = false;
            selectedUser.value = null;
        },
    });
};
</script>

<template>
    <Head :title="__('users.manage_title')" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200"
            >
                {{ $t('users.title') }}
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div
                    class="bg-white p-6 shadow-sm sm:rounded-lg dark:bg-gray-800"
                >
                    <h2
                        class="mb-6 text-xl font-semibold text-gray-800 dark:text-gray-200"
                    >
                        {{ $t('users.management_heading') }}
                    </h2>

                    <div
                        class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700"
                    >
                        <table
                            class="w-full text-left text-sm text-gray-500 dark:text-gray-400"
                        >
                            <thead
                                class="bg-gray-50 text-xs uppercase text-gray-700 dark:bg-gray-700 dark:text-gray-400"
                            >
                                <tr>
                                    <th class="px-6 py-3">
                                        {{ $t('users.fields.name') }}
                                    </th>
                                    <th class="px-6 py-3">
                                        {{ $t('users.fields.email') }}
                                    </th>
                                    <th class="px-6 py-3">
                                        {{ $t('users.fields.roles') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody
                                class="divide-y divide-gray-200 dark:divide-gray-700"
                            >
                                <tr
                                    v-for="user in users.data"
                                    :key="user.id"
                                    @click="openEditModal(user)"
                                    class="cursor-pointer bg-white transition-colors hover:bg-gray-50 dark:bg-gray-800 dark:hover:bg-gray-700/50"
                                >
                                    <td
                                        class="px-6 py-4 font-medium text-gray-900 dark:text-white"
                                    >
                                        {{ user.name }}
                                    </td>
                                    <td class="px-6 py-4">{{ user.email }}</td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap gap-1">
                                            <span
                                                v-for="role in user.roles"
                                                :key="role.id"
                                                class="inline-flex items-center rounded bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-900/50 dark:text-blue-300"
                                            >
                                                {{ role.name }}
                                            </span>
                                            <span
                                                v-if="user.roles.length === 0"
                                                class="text-xs italic text-gray-400"
                                            >
                                                {{ $t('users.no_roles') }}
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-6">
                        <Pagination :meta="users" />
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>

    <div
        v-if="isModalOpen"
        class="fixed inset-0 z-[200] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
    >
        <div
            class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl dark:bg-gray-800"
        >
            <h3 class="mb-2 text-lg font-medium text-gray-900 dark:text-white">
                {{ $t('users.modal.title') }}
                <span class="font-bold">{{ selectedUser?.name }}</span>
            </h3>
            <p class="mb-4 text-sm text-gray-500 dark:text-gray-400">
                {{ $t('users.modal.description') }}
            </p>

            <form @submit.prevent="submitForm">
                <div class="mb-6 max-h-60 space-y-3 overflow-y-auto pr-2">
                    <label
                        v-for="role in roles"
                        :key="role.id"
                        class="flex cursor-pointer items-center rounded border border-gray-200 p-2 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/50"
                    >
                        <input
                            type="checkbox"
                            :value="role.id"
                            v-model="form.roles"
                            class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700"
                        />
                        <span
                            class="ms-3 text-sm font-medium text-gray-700 dark:text-gray-300"
                        >
                            {{ role.name }}
                        </span>
                    </label>
                </div>

                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        @click="isModalOpen = false"
                        class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300"
                    >
                        {{ $t('actions.cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                    >
                        {{
                            form.processing
                                ? __('actions.saving')
                                : __('actions.save.changes')
                        }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
