<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { trans as __ } from 'laravel-vue-i18n'; 

import Pagination from '@/Components/Pagination.vue';
import SearchInput from '@/Components/SearchInput.vue';
import FilterPanel from '@/Components/FilterPanel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import TableBase from '@/Components/TableBase.vue'; 

interface Props {
    items: {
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
        relation?: string;
        relation_display_index?: string;
        show_in_index: boolean;
        options?: string[]
     }[];
    can: {
        create: boolean;
        edit: boolean;
        delete: boolean;
    };
}

const props = defineProps<Props>();

const selectedIds = ref<number[]>([]);
const searchableFields = props.searchableFields;
const advancedFields = props.advancedFields;
const search = ref(props.filters?.search || '');
const field = ref(props.filters?.field || (searchableFields.length > 0 ? searchableFields[0].name : 'id'));
const sortField = ref(props.filters?.sort || 'id');
const sortDirection = ref(props.filters?.direction || 'asc');

const advancedFilters = ref({
    ...Object.fromEntries(
        Object.entries(props.filters || {}).filter(
            ([key]) => !['search', 'field', 'sort', 'direction', 'page'].includes(key)
        )
    )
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
    const currentPage = resetPage ? 1 : (props.items.current_page || 1);

    const queryParams = {
        search: search.value || undefined, 
        field: field.value, 
        sort: sortField.value, 
        direction: sortDirection.value,
        page: currentPage,
        ...advancedFilters.value 
    };

    router.get(route('transitions.index'), queryParams, { 
        preserveState: true, 
        replace: true, 
        preserveScroll: true 
    });
}

watch([sortField, sortDirection], () => updateData(false));
watch([search, field], () => updateData(true));
watch(advancedFilters, () => updateData(true), { deep: true });

const handleRowClick = (item: any, event: MouseEvent) => {
    if (event.ctrlKey || event.metaKey) {
        if (!props.can.delete) return;

        if (selectedIds.value.includes(item.id)) {
            selectedIds.value = selectedIds.value.filter(id => id !== item.id);
        } else {
            selectedIds.value.push(item.id);
        }
    } else {
        selectedIds.value = [];
        if (props.can.edit) {
            router.get(route('transitions.edit', item.id));
        }
    }
};

const isSelected = (id: any) => selectedIds.value.some(selectedId => String(selectedId) === String(id));

/**
 * Execute Bulk Delete
 */
const deleteSelected = () => {
    if (!props.can.delete) return;

    const message = `${__('transition.message.delete.confirm')} (${selectedIds.value.length})`;
    if (confirm(message)) {
        router.delete(route('transitions.bulk-destroy'), {
            data: { ids: selectedIds.value },
            preserveScroll: true,
            onSuccess: () => selectedIds.value = []
        });
    }
};
</script>

<template>
    <Head :title="__('transition.title')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ __('transition.title') }}
            </h2>
        </template>

        <div class="py-12 px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8 space-y-6">
                
                <div class="w-full"> 
                    <SearchInput 
                        v-model="search" 
                        v-model:currentField="field"
                        :fields="searchableFields"
                        :module="'transition'"
                    />
                </div>

                <div v-if="advancedFields.length > 0" class="w-full"> 
                    <FilterPanel 
                        v-model="advancedFilters" 
                        :fields="advancedFields" 
                        :limits="rangeLimits"
                        :module="'transition'"
                    />
                </div>

                <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="p-6">
                        
                        <div class="mb-6 flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-4">
                            <h3 class="text-lg font-medium dark:text-gray-100 text-center sm:text-left">
                                {{ __('transition.list.title') }}
                            </h3>
                            
                            <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                                <DangerButton
                                    v-if="can.delete && selectedIds.length > 0"
                                    @click="deleteSelected"
                                    class="w-full sm:w-auto justify-center px-4 py-2"
                                >
                                    <span class="whitespace-nowrap">{{ __('transition.action.delete.selected') }} ({{ selectedIds.length }})</span>
                                </DangerButton>

                                <Link v-if="can.create" :href="route('transitions.create')" class="w-full sm:w-auto">
                                    <PrimaryButton class="w-full sm:w-auto justify-center px-4 py-2">
                                        <span class="whitespace-nowrap">{{ __('transition.action.create') }}</span>
                                    </PrimaryButton>
                                </Link>
                            </div>
                        </div>

                        <TableBase>
                            <template #head>
                                <th class="py-4 text-xs font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest cursor-pointer transition-all hover:text-black dark:hover:text-gray-200 border-b border-gray-100 dark:border-slate-800/50 px-6 text-left" @click.stop="toggleSort('type')">{{ __('transition.field.type') }}</th>
                                <th class="py-4 text-xs font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest cursor-pointer transition-all hover:text-black dark:hover:text-gray-200 border-b border-gray-100 dark:border-slate-800/50 px-6 text-left" @click.stop="toggleSort('supplier_id')">{{ __('transition.field.supplier.id') }}</th>
                                <th class="py-4 text-xs font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest cursor-pointer transition-all hover:text-black dark:hover:text-gray-200 border-b border-gray-100 dark:border-slate-800/50 px-6 text-left" @click.stop="toggleSort('subtotal')">{{ __('transition.field.subtotal') }}</th>
                                
                                <th class="py-4 text-xs font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest cursor-pointer transition-all hover:text-black dark:hover:text-gray-200 border-b border-gray-100 dark:border-slate-800/50 px-6 text-left" @click.stop="toggleSort('created_at')">{{ __('transition.field.created.at') }}</th>
                                <th class="py-4 text-xs font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest cursor-pointer transition-all hover:text-black dark:hover:text-gray-200 border-b border-gray-100 dark:border-slate-800/50 px-6 text-left" @click.stop="toggleSort('updated_at')">{{ __('transition.field.updated.at') }}</th>
                            </template>
                            
                            <template #body>
                                <tr
                                    v-for="item in items.data"
                                    :key="item.id"
                                    @click="handleRowClick(item, $event)"
                                    class="group transition-all duration-150 border-b border-gray-100 dark:border-gray-700/50 last:border-0"
                                    :class="[
                                        isSelected(item.id) ? 'bg-blue-600/10 dark:bg-blue-400/10' : 'hover:bg-gray-200/60 dark:hover:bg-white/5',
                                        can.edit ? 'cursor-pointer' : 'cursor-default'
                                    ]"
                                >
                                    <td class="py-4 text-sm text-gray-700 dark:text-slate-300 border-b border-gray-50/50 dark:border-slate-800/30 relative px-6">{{ __('transition.enums.' + item.type) }}</td>
                                    
                                    <td class="py-4 text-sm text-gray-700 dark:text-slate-300 border-b border-gray-50/50 dark:border-slate-800/30 relative px-6">
                                        <template v-if="String(item.type).toLowerCase() === 'purchase' || item.type === 1">
                                            {{ item.supplier?.name ?? item.supplier_id ?? '-' }}
                                        </template>
                                        <template v-else>
                                            <span class="text-gray-400 dark:text-slate-500/60">-</span>
                                        </template>
                                    </td>

                                    <td class="py-4 text-sm text-gray-700 dark:text-slate-300 border-b border-gray-50/50 dark:border-slate-800/30 relative px-6">{{ item.subtotal_formatted }}</td>
                                    
                                    <td class="py-4 text-sm text-gray-700 dark:text-slate-300 border-b border-gray-50/50 dark:border-slate-800/30 relative px-6">{{ item.created_at_formatted ?? item.created_at }}</td>
                                    <td class="py-4 text-sm text-gray-700 dark:text-slate-300 border-b border-gray-50/50 dark:border-slate-800/30 relative px-6">{{ item.updated_at_formatted ?? item.updated_at }}</td>
                                </tr>
                            </template>
                        </TableBase>

                        <div class="mt-6">
                            <Pagination :meta="items" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>