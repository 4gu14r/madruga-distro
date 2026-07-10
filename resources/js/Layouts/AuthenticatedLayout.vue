<script setup lang="ts">
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
// 1. Importamos o seu ícone personalizado do Seu Madruga
import IconSeuMadruga from '@/Components/Icons/IconSeuMadruga.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { navigation } from '@/navigation';
import { Link, usePage } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const showingNavigationDropdown = ref(false);
const showingUserDropdownMobile = ref(false);
const page = usePage();

const hasPermission = (permission?: string | null) => {
    if (!permission) return true;

    const user = page.props.auth.user;
    if (!user) return false;

    if (user.is_super_admin) {
        return true;
    }

    const userPermissions = user.permissions || [];
    return userPermissions.includes(permission);
};

const filteredNavigation = computed(() => {
    return navigation.filter((item) => {
        const perm =
            'permission' in item ? (item as any).permission : undefined;
        return hasPermission(perm);
    });
});

// 🟢 Clean and unified property: if the user can see the default list, they see the entire admin block
const isAdmin = computed(() => {
    const user = page.props.auth.user;
    return (
        user?.is_super_admin ||
        user?.can_manage_permissions ||
        hasPermission('permissions.user.list')
    );
});

watch(showingNavigationDropdown, (value) => {
    if (!value) showingUserDropdownMobile.value = false;
});

const showAlert = ref(false);
const alertMessage = ref('');
const alertType = ref<'success' | 'error'>('success');

let alertTimeout: ReturnType<typeof setTimeout>;

watch(
    () => page.props.flash,
    (flash: any) => {
        const activeMessage = flash?.success || flash?.error;

        if (activeMessage) {
            clearTimeout(alertTimeout);

            alertType.value = flash.success ? 'success' : 'error';
            alertMessage.value = __(activeMessage);

            showAlert.value = true;

            alertTimeout = setTimeout(() => {
                showAlert.value = false;
            }, 5000);
        }
    },
    {
        deep: true,
        immediate: true,
    },
);
</script>

<template>
    <div class="min-h-screen bg-gray-100 dark:bg-gray-900">
        <nav
            class="w-full border-b border-gray-100 bg-white dark:border-gray-700 dark:bg-gray-800"
        >
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex h-16 justify-between">
                    <div class="flex">
                        <div class="flex shrink-0 items-center">
                            <Link :href="route('dashboard')" class="flex items-center py-1">
                                <img 
                                    src="/imgs/madruga1.png" 
                                    alt="Logo Seu Madruga" 
                                    class="block h-28 w-28 object-contain"
                                />
                            </Link>
                        </div>

                        <div
                            class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex"
                        >
                            <NavLink
                                v-for="item in filteredNavigation"
                                :key="item.route"
                                :href="route(item.route)"
                                :active="route().current(item.route)"
                            >
                                {{ $t(item.label) }}
                            </NavLink>
                        </div>
                    </div>

                    <div class="hidden sm:ms-6 sm:flex sm:items-center">
                        <div class="relative z-[120] ms-3">
                            <Dropdown align="right" width="48">
                                <template #trigger>
                                    <span class="inline-flex rounded-md">
                                        <button
                                            type="button"
                                            class="inline-flex items-center rounded-md border border-transparent bg-white px-3 py-2 text-sm font-medium leading-4 text-gray-500 transition duration-150 ease-in-out hover:text-gray-700 focus:outline-none dark:bg-gray-800 dark:text-gray-400 dark:hover:text-gray-300"
                                        >
                                            {{ $page.props.auth.user?.name }}
                                            <svg
                                                class="-me-0.5 ms-2 h-4 w-4"
                                                xmlns="http://www.w3.org/2000/svg"
                                                viewBox="0 0 20 20"
                                                fill="currentColor"
                                            >
                                                <path
                                                    fill-rule="evenodd"
                                                    d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                    clip-rule="evenodd"
                                                />
                                            </svg>
                                        </button>
                                    </span>
                                </template>

                                <template #content>
                                    <DropdownLink :href="route('profile.edit')">
                                        {{
                                            $t('profile.title') || __('Profile')
                                        }}
                                    </DropdownLink>

                                    <DropdownLink
                                        v-if="isAdmin"
                                        :href="route('admin.permissions.index')"
                                    >
                                        {{ __('permissions.title') }}
                                    </DropdownLink>

                                    <DropdownLink
                                        v-if="isAdmin"
                                        :href="route('admin.users.index')"
                                    >
                                        {{
                                            $t('users.title') ||
                                            __('Users & Roles')
                                        }}
                                    </DropdownLink>

                                    <DropdownLink
                                        v-if="isAdmin"
                                        :href="route('admin.audit-logs.index')"
                                    >
                                        {{ __('Audit Logs') }}
                                    </DropdownLink>

                                    <DropdownLink
                                        :href="route('logout')"
                                        method="post"
                                        as="button"
                                    >
                                        {{ $t('auth.logout') || __('Log Out') }}
                                    </DropdownLink>
                                </template>
                            </Dropdown>
                        </div>
                    </div>

                    <div class="-me-2 flex items-center sm:hidden">
                        <button
                            @click="
                                showingNavigationDropdown =
                                    !showingNavigationDropdown
                            "
                            class="inline-flex items-center justify-center rounded-md p-2 text-gray-400 transition duration-150 ease-in-out hover:bg-gray-100 hover:text-gray-500 focus:bg-gray-100 focus:text-gray-500 focus:outline-none dark:text-gray-400 dark:hover:bg-gray-900 dark:hover:text-gray-400 dark:focus:bg-gray-900 dark:focus:text-gray-400"
                        >
                            <svg
                                class="h-6 w-6"
                                stroke="currentColor"
                                fill="none"
                                viewBox="0 0 24 24"
                                border-width="2"
                            >
                                <path
                                    :class="{
                                        hidden: showingNavigationDropdown,
                                        'inline-flex':
                                            !showingNavigationDropdown,
                                    }"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M4 6h16M4 12h16M4 18h16"
                                />
                                <path
                                    :class="{
                                        hidden: !showingNavigationDropdown,
                                        'inline-flex':
                                            showingNavigationDropdown,
                                    }"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M6 18L18 6M6 6l12 12"
                                />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <div
                :class="{
                    block: showingNavigationDropdown,
                    hidden: !showingNavigationDropdown,
                }"
                class="sm:hidden"
            >
                <div class="space-y-1 pb-3 pt-2">
                    <ResponsiveNavLink
                        v-for="item in filteredNavigation"
                        :key="item.route"
                        :href="route(item.route)"
                        :active="route().current(item.route)"
                    >
                        {{ $t(item.label) }}
                    </ResponsiveNavLink>
                </div>

                <div
                    class="border-t border-gray-200 pb-3 pt-4 dark:border-gray-700"
                >
                    <button
                        @click="
                            showingUserDropdownMobile =
                                !showingUserDropdownMobile
                        "
                        class="flex w-full items-center justify-between px-4 text-left transition duration-150 ease-in-out focus:outline-none"
                    >
                        <div>
                            <div
                                class="text-base font-medium text-gray-800 dark:text-gray-200"
                            >
                                {{ $page.props.auth.user?.name }}
                            </div>
                        </div>
                        <svg
                            :class="{ 'rotate-180': showingUserDropdownMobile }"
                            class="h-5 w-5 text-gray-400 transition-transform duration-200"
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 20 20"
                            fill="currentColor"
                        >
                            <path
                                fill-rule="evenodd"
                                d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                clip-rule="evenodd"
                            />
                        </svg>
                    </button>

                    <div
                        v-show="showingUserDropdownMobile"
                        class="ml-2 mt-3 space-y-1 border-l-2 border-gray-200 pl-2 transition-all duration-300 dark:border-gray-700"
                    >
                        <ResponsiveNavLink
                            :href="route('profile.edit')"
                            :active="route().current('profile.edit')"
                        >
                            {{ $t('profile.title') }}
                        </ResponsiveNavLink>

                        <ResponsiveNavLink
                            v-if="isAdmin"
                            :href="route('admin.permissions.index')"
                            :active="route().current('admin.permissions.index')"
                        >
                            {{ __('permissions.title') }}
                        </ResponsiveNavLink>

                        <ResponsiveNavLink
                            v-if="isAdmin"
                            :href="route('admin.users.index')"
                            :active="route().current('admin.users.index')"
                        >
                            {{ $t('users.title') }}
                        </ResponsiveNavLink>

                        <ResponsiveNavLink
                            v-if="isAdmin"
                            :href="route('admin.audit-logs.index')"
                            :active="route().current('admin.audit-logs.index')"
                        >
                            {{ __('Audit Logs') }}
                        </ResponsiveNavLink>

                        <ResponsiveNavLink
                            :href="route('logout')"
                            method="post"
                            as="button"
                            class="w-full text-left"
                        >
                            {{ $t('auth.logout') }}
                        </ResponsiveNavLink>
                    </div>
                </div>
            </div>
        </nav>

        <div class="sticky top-0 z-[110] h-0 w-full">
            <div
                :class="[
                    showAlert
                        ? 'translate-y-0 opacity-100'
                        : 'pointer-events-none -translate-y-2 opacity-0',
                    alertType === 'success'
                        ? 'bg-emerald-600 text-white dark:bg-emerald-700'
                        : 'bg-rose-600 text-white dark:bg-rose-700',
                ]"
                class="w-full border-b border-black/10 shadow-md transition-all duration-300"
            >
                <div class="mx-auto max-w-7xl px-4 py-3 sm:px-6 lg:px-8">
                    <div class="flex flex-wrap items-center justify-between">
                        <div class="flex w-0 flex-1 items-center">
                            <svg
                                v-if="alertType === 'success'"
                                class="h-5 w-5 text-emerald-100"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"
                                />
                            </svg>
                            <svg
                                v-else
                                class="h-5 w-5 text-rose-100"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="m9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"
                                />
                            </svg>
                            <p class="ms-3 truncate text-sm font-medium">
                                {{ alertMessage }}
                            </p>
                        </div>
                        <div class="flex-shrink-0">
                            <button
                                @click="showAlert = false"
                                type="button"
                                class="flex rounded-md p-1.5 transition hover:bg-black/10 focus:outline-none"
                            >
                                <span class="sr-only">{{
                                    $t('actions.close') || __('Close')
                                }}</span>
                                <svg
                                    class="h-4 w-4 text-white"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="2.5"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M6 18 18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <main
            :class="[showAlert ? 'pt-14' : 'pt-0']"
            class="transition-all duration-300"
        >
            <slot />
        </main>
    </div>
</template>