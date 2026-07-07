<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    roles: any[];
    allPermissions: any[];
}>();

const activeRoleIndex = ref(0);

const form = useForm({
    role_id: props.roles[activeRoleIndex.value]?.id,
    permissions:
        props.roles[activeRoleIndex.value]?.permissions.map(
            (p: any) => p.name,
        ) || [],
});

const selectRole = (index: number) => {
    activeRoleIndex.value = index;
    form.role_id = props.roles[index].id;
    form.permissions = props.roles[index].permissions.map((p: any) => p.name);
};

const groupedPermissions = computed(() => {
    const groups: Record<string, any[]> = {};

    props.allPermissions.forEach((permission) => {
        const parts = permission.name.split('.');

        const prefix =
            parts[0] === 'permissions' && parts[1]
                ? parts[1]
                : parts[0] || 'general';

        if (!groups[prefix]) {
            groups[prefix] = [];
        }
        groups[prefix].push(permission);
    });

    return groups;
});

const submit = () => {
    form.post(route('admin.permissions.sync'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head :title="__('permissions.title')" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200"
            >
                {{ __('permissions.manage_title') }}
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div
                    class="overflow-hidden bg-white shadow-sm sm:rounded-lg dark:bg-gray-800"
                >
                    <div class="p-6 text-gray-900 dark:text-gray-100">
                        <div
                            class="mb-6 border-b border-gray-200 dark:border-gray-700"
                        >
                            <nav
                                class="-mb-px flex space-x-8"
                                aria-label="Tabs"
                            >
                                <button
                                    v-for="(role, index) in roles"
                                    :key="role.id"
                                    @click="selectRole(index)"
                                    type="button"
                                    :class="[
                                        activeRoleIndex === index
                                            ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400'
                                            : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300',
                                        'whitespace-nowrap border-b-2 px-1 py-4 text-sm font-medium transition-colors',
                                    ]"
                                >
                                    {{ $t('permissions.label.' + role.name) }}
                                </button>
                            </nav>
                        </div>

                        <form @submit.prevent="submit">
                            <div class="mb-6">
                                <h3
                                    class="mb-2 text-lg font-medium text-gray-700 dark:text-gray-300"
                                >
                                    {{
                                        __('permissions.role_permissions_label')
                                    }}
                                    <span class="font-bold text-indigo-500">
                                        {{
                                            $t(
                                                'permissions.label.' +
                                                    roles[activeRoleIndex]
                                                        ?.name,
                                            )
                                        }}
                                    </span>
                                </h3>
                                <p
                                    class="mb-6 text-sm text-gray-500 dark:text-gray-400"
                                >
                                    {{ __('permissions.instruction_helper') }}
                                </p>

                                <div
                                    class="block max-h-[480px] space-y-6 overflow-y-auto pr-3 [&::-webkit-scrollbar-thumb]:rounded-lg [&::-webkit-scrollbar-thumb]:bg-gray-300 hover:[&::-webkit-scrollbar-thumb]:bg-indigo-500 dark:[&::-webkit-scrollbar-thumb]:bg-gray-700 dark:hover:[&::-webkit-scrollbar-thumb]:bg-indigo-400 [&::-webkit-scrollbar-track]:rounded-lg [&::-webkit-scrollbar-track]:bg-gray-100/50 dark:[&::-webkit-scrollbar-track]:bg-gray-900/40 [&::-webkit-scrollbar]:w-2"
                                >
                                    <div
                                        v-for="(
                                            permissions, category
                                        ) in groupedPermissions"
                                        :key="category"
                                        class="mr-1 rounded-xl border border-gray-100 bg-gray-50/50 p-4 dark:border-gray-700/50 dark:bg-gray-900/20"
                                    >
                                        <h4
                                            class="mb-4 text-sm font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400"
                                        >
                                            {{
                                                $t(
                                                    'permissions.categories.' +
                                                        category,
                                                )
                                            }}
                                        </h4>

                                        <div
                                            class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4"
                                        >
                                            <div
                                                v-for="permission in permissions"
                                                :key="permission.id"
                                                class="flex items-start rounded-lg border border-gray-200 bg-white p-3 transition-shadow hover:shadow-sm dark:border-gray-700 dark:bg-gray-900"
                                            >
                                                <div
                                                    class="flex h-5 items-center"
                                                >
                                                    <input
                                                        :id="
                                                            'permission-' +
                                                            permission.id
                                                        "
                                                        v-model="
                                                            form.permissions
                                                        "
                                                        :value="permission.name"
                                                        type="checkbox"
                                                        class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                                                    />
                                                </div>
                                                <div class="ms-3 text-sm">
                                                    <label
                                                        :for="
                                                            'permission-' +
                                                            permission.id
                                                        "
                                                        class="cursor-pointer select-none font-medium text-gray-700 dark:text-gray-300"
                                                    >
                                                        {{
                                                            $t(permission.name)
                                                        }}
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="mt-6 flex justify-end border-t border-gray-200 pt-4 dark:border-gray-700"
                            >
                                <button
                                    type="submit"
                                    :disabled="form.processing"
                                    class="inline-flex justify-center rounded-md border border-transparent bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition-colors hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-50"
                                >
                                    {{
                                        form.processing
                                            ? __('permissions.saving')
                                            : __('permissions.save_btn')
                                    }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
