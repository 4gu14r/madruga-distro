<script setup lang="ts">
import FilterPanel from '@/Components/FilterPanel.vue';
import Pagination from '@/Components/Pagination.vue';
import SearchInput from '@/Components/SearchInput.vue';
import TableBase from '@/Components/TableBase.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';

interface Props {
    logs: {
        data: any[];
        links: any[];
        current_page: number;
        last_page: number;
        from: number;
        to: number;
        total: number;
    };
    filters?: {
        search?: string;
        field?: string;
        sort?: string;
        direction?: string;
        page?: string | number;
    };
    rangeLimits: any;
    searchableFields: { name: string; label: string }[];
    advancedFields: {
        name: string;
        label: string;
        type: string;
        is_foreign: boolean;
        show_in_index: boolean;
        options?: string[];
    }[];
}

const props = defineProps<Props>();

// Map and translate simple search fields using the i18n key from the Schema
const searchableFields = props.searchableFields.map((f) => ({
    ...f,
    label: __(f.label),
}));

// Map and safely translate advanced filter field properties
const advancedFields = props.advancedFields.map((f) => {
    const field = { ...f, label: __(f.label) };

    if (f.type === 'enum' && f.options) {
        field.options = Object.keys(f.options);
    }

    return field;
});

const search = ref(props.filters?.search || '');
const field = ref(
    props.filters?.field ||
        (searchableFields.length > 0 ? searchableFields[0].name : 'user'),
);
const sortField = ref(props.filters?.sort || 'id');
const sortDirection = ref(props.filters?.direction || 'desc');

// Capture additional filters from the FilterPanel that don't belong to base pagination/search
const advancedFilters = ref({
    ...Object.fromEntries(
        Object.entries(props.filters || {}).filter(
            ([key]) =>
                !['search', 'field', 'sort', 'direction', 'page'].includes(key),
        ),
    ),
});

const toggleSort = (column: string) => {
    if (sortField.value === column) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortField.value = column;
        sortDirection.value = 'asc';
    }
};

const updateData = (resetPage = false) => {
    const currentPage = resetPage ? 1 : props.logs.current_page || 1;

    const queryParams = {
        search: search.value || undefined,
        field: field.value,
        sort: sortField.value,
        direction: sortDirection.value,
        page: currentPage,
        ...advancedFilters.value,
    };

    router.get('/admin/audit-logs', queryParams, {
        preserveState: true,
        replace: true,
        preserveScroll: true,
    });
};

watch([sortField, sortDirection], () => updateData(false));
watch([search, field], () => updateData(true));
watch(advancedFilters, () => updateData(true), { deep: true });

const viewDetails = (id: number) => {
    router.visit(`/admin/audit-logs/${id}`);
};

const getActionClass = (action: string) => {
    switch (action?.toLowerCase()) {
        case 'created':
            return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400';
        case 'updated':
            return 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400';
        case 'deleted':
            return 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-400';
        case 'auth':
        case 'login':
            return 'bg-violet-50 text-violet-700 dark:bg-violet-950/40 dark:text-violet-400';
        default:
            return 'bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400';
    }
};

const getActionLabel = (action: string): string => {
    const key = `audit.enums.${String(action ?? '').toLowerCase()}`;
    const translation = __(key);
    return translation !== key ? translation : String(action ?? '-');
};

</script>

<template>
    <Head :title="__('audit.show.title')" />

    <AuthenticatedLayout>
        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200"
            >
                {{ __('audit.show.title') }}
            </h2>
        </template>

        <div class="px-4 py-12 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <div class="w-full">
                    <SearchInput
                        v-model="search"
                        v-model:currentField="field"
                        :fields="searchableFields"
                        :module="'audit'"
                    />
                </div>

                <div v-if="advancedFields.length > 0" class="w-full">
                    <FilterPanel
                        v-model="advancedFilters"
                        :fields="advancedFields"
                        :limits="rangeLimits"
                        :module="'audit'"
                    />
                </div>

                <div
                    class="overflow-hidden border border-gray-200 bg-white shadow-sm sm:rounded-lg dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="p-6">
                        <div class="mb-6">
                            <h3
                                class="text-lg font-medium text-gray-900 dark:text-gray-100"
                            >
                                {{ __('audit.activity.history') }}
                            </h3>
                            <p
                                class="mt-1 text-sm text-gray-600 dark:text-gray-400"
                            >
                                Track all changes, creations, deletions, and
                                authentication events within the platform.
                            </p>
                        </div>

                        <TableBase>
                            <template #head>
                                <th
                                    v-for="f in advancedFields.filter(
                                        (f) => f.show_in_index,
                                    )"
                                    :key="f.name"
                                    :class="[
                                        f.name === 'id' ? 'w-32' : '',
                                        'cursor-pointer border-b border-gray-100 px-6 py-4 text-left text-xs font-bold uppercase tracking-widest text-gray-400 transition-all hover:text-black dark:border-slate-800/50 dark:text-slate-500 dark:hover:text-gray-200',
                                    ]"
                                    @click.stop="toggleSort(f.name)"
                                >
                                    {{ $t(f.label) }}
                                </th>
                            </template>

                            <template #body>
                                <tr
                                    v-for="item in logs.data"
                                    :key="item.id"
                                    @click="viewDetails(item.id)"
                                    class="group cursor-pointer border-b border-gray-100 transition-all duration-150 last:border-0 hover:bg-gray-100 dark:border-gray-700/50 dark:hover:bg-white/5"
                                >
                                    <td
                                        v-if="
                                            advancedFields.find(
                                                (f) => f.name === 'id',
                                            )?.show_in_index
                                        "
                                        class="relative border-b border-gray-50/50 px-6 py-4 pl-8 text-sm text-gray-700 dark:border-slate-800/30 dark:text-slate-300"
                                    >
                                        {{ item.id }}
                                    </td>

                                    <td
                                        v-for="f in advancedFields.filter(
                                            (f) =>
                                                f.show_in_index &&
                                                f.name !== 'id',
                                        )"
                                        :key="f.name"
                                        class="relative border-b border-gray-50/50 px-6 py-4 text-sm text-gray-700 dark:border-slate-800/30 dark:text-slate-300"
                                    >
                                        <template v-if="f.name === 'action'">
                                            <span
                                                :class="
                                                    getActionClass(item[f.name])
                                                "
                                                class="inline-flex items-center rounded-md border border-transparent px-2.5 py-0.5 text-xs font-medium"
                                            >
                                                {{ getActionLabel(item[f.name]) }}
                                            </span>
                                        </template>

                                        <template
                                            v-else-if="f.name === 'description'"
                                        >
                                            {{
                                                item[f.name]?.key
                                                    ? $t(
                                                          item[f.name].key,
                                                          item[f.name].params,
                                                      )
                                                    : (item[f.name] ?? '-')
                                            }}
                                        </template>

                                        <template v-else-if="f.type === 'enum'">
                                            {{
                                                __(
                                                    'audit.enums.' +
                                                        item[f.name],
                                                )
                                            }}
                                        </template>

                                        <template
                                            v-else-if="
                                                f.type === 'timestamp' ||
                                                f.type === 'datetime' ||
                                                f.type === 'date'
                                            "
                                        >
                                            {{
                                                item[f.name + '_formatted'] ||
                                                item[f.name]
                                            }}
                                        </template>

                                        <template v-else>
                                            {{ item[f.name] ?? '-' }}
                                        </template>
                                    </td>
                                </tr>

                                <tr v-if="logs.data.length === 0">
                                    <td
                                        :colspan="
                                            advancedFields.filter(
                                                (f) => f.show_in_index,
                                            ).length
                                        "
                                        class="py-10 text-center text-sm text-gray-500 dark:text-gray-400"
                                    >
                                        {{ __('audit.no.logs') }}
                                    </td>
                                </tr>
                            </template>
                        </TableBase>

                        <div class="mt-6">
                            <Pagination :meta="logs" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
