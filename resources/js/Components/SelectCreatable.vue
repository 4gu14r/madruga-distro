<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { trans as __ } from 'laravel-vue-i18n';

interface Option {
    id: number | string;
    label: string;
}

const props = withDefaults(
    defineProps<{
        modelValue: number | string | null;
        endpoint: string; // e.g. "/lookups/category"
        module?: string; // translation namespace, e.g. "category"
        displayField?: string;
        limit?: number;
    }>(),
    {
        module: '',
        displayField: 'name',
        limit: 20,
    },
);

const emit = defineEmits(['update:modelValue']);

const root = ref<HTMLElement | null>(null);
const query = ref('');
const options = ref<Option[]>([]);
const selected = ref<Option | null>(null);
const open = ref(false);
const loading = ref(false);
const creating = ref(false);
const manageMode = ref(false);
const errorMessage = ref('');
let searchTimeout: ReturnType<typeof setTimeout> | null = null;

const placeholder = computed(() => __('global.select.any'));

const fetchOptions = async (search = '') => {
    loading.value = true;
    errorMessage.value = '';
    try {
        const response = await window.axios.get(props.endpoint, {
            params: { q: search, limit: props.limit },
        });
        options.value = response.data?.data ?? [];
    } catch (e) {
        errorMessage.value = __('global.select_creatable.load_error');
    } finally {
        loading.value = false;
    }
};

const syncSelectedFromValue = () => {
    if (props.modelValue === null || props.modelValue === '' || props.modelValue === undefined) {
        selected.value = null;
        return;
    }

    const found = options.value.find((o) => String(o.id) === String(props.modelValue));
    if (found) {
        selected.value = found;
    }
};

onMounted(async () => {
    document.addEventListener('click', handleClickOutside);
    await fetchOptions();
    syncSelectedFromValue();
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
    if (searchTimeout) clearTimeout(searchTimeout);
});

watch(
    () => props.modelValue,
    () => syncSelectedFromValue(),
);

watch(query, (value) => {
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => fetchOptions(value), 300);
});

const handleClickOutside = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node)) {
        open.value = false;
        manageMode.value = false;
        query.value = ''; // Reseta o texto temporário ao fechar para reexibir o placeholder do selecionado
    }
};

const toggleOpen = () => {
    open.value = !open.value;
    if (open.value) {
        fetchOptions(query.value);
    } else {
        query.value = '';
        manageMode.value = false;
    }
};

const selectOption = (option: Option) => {
    selected.value = option;
    emit('update:modelValue', option.id);
    query.value = ''; // Limpa o texto digitado para o placeholder assumir o valor do item selecionado
    open.value = false;
    manageMode.value = false;
};

const clearSelection = () => {
    selected.value = null;
    query.value = '';
    emit('update:modelValue', '');
};

const createOption = async () => {
    const value = query.value.trim();
    if (!value || creating.value) return;

    creating.value = true;
    errorMessage.value = '';
    try {
        const response = await window.axios.post(props.endpoint, { value });
        const created: Option = response.data?.data;
        options.value = [created, ...options.value];
        query.value = '';
        selectOption(created);
    } catch (e: any) {
        errorMessage.value =
            e?.response?.data?.message ?? __('global.select_creatable.create_error');
    } finally {
        creating.value = false;
    }
};

const deleteOption = async (option: Option) => {
    if (!confirm(__('global.select_creatable.confirm_delete', { item: option.label }))) {
        return;
    }

    errorMessage.value = '';
    try {
        await window.axios.delete(`${props.endpoint}/${option.id}`);
        options.value = options.value.filter((o) => o.id !== option.id);
        if (selected.value?.id === option.id) {
            clearSelection();
        }
    } catch (e: any) {
        errorMessage.value =
            e?.response?.data?.message ?? __('global.select_creatable.delete_error');
    }
};

const exactMatchExists = computed(() =>
    options.value.some((o) => o.label.toLowerCase() === query.value.trim().toLowerCase()),
);
</script>

<template>
    <div ref="root" class="relative">
        <div class="relative flex items-center rounded-md bg-white shadow-sm dark:bg-gray-900">
            <input
                v-model="query"
                type="text"
                @focus="open = true"
                @click="open = true"
                @keydown.enter.prevent="!exactMatchExists && createOption()"
                :placeholder="selected ? selected.label : placeholder"
                class="block w-full rounded-md border-gray-300 text-sm pr-24 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300"
            />

            <div class="absolute right-2.5 flex items-center gap-1.5 bg-transparent">
                <button
                    v-if="selected || query"
                    type="button"
                    @click="clearSelection"
                    class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>

                <button
                    type="button"
                    @click="manageMode = !manageMode"
                    :title="__('global.select_creatable.manage')"
                    class="rounded-md p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-white/5"
                    :class="{ 'text-indigo-600 dark:text-indigo-400': manageMode }"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                    </svg>
                </button>

                <button 
                    type="button" 
                    @click="toggleOpen" 
                    class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                >
                    <svg
                        class="h-4 w-4 transition-transform"
                        :class="{ 'rotate-180': open }"
                        fill="none"
                        viewBox="0 0 10 6"
                    >
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4" />
                    </svg>
                </button>
            </div>
        </div>

        <div
            v-if="open"
            class="absolute z-50 mt-1 w-full rounded-md border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800"
        >
            <ul class="max-h-48 overflow-y-auto py-1 text-sm">
                <li v-if="loading" class="px-3 py-2 text-gray-400">
                    {{ __('global.select_creatable.loading') }}
                </li>

                <li v-else-if="options.length === 0" class="px-3 py-2 text-gray-400">
                    {{ __('global.select_creatable.no_results') }}
                </li>

                <li
                    v-for="option in options"
                    :key="option.id"
                    class="flex items-center justify-between px-3 py-2 hover:bg-gray-100 dark:hover:bg-white/5"
                >
                    <button
                        type="button"
                        class="flex-1 text-left text-gray-700 dark:text-gray-200"
                        @click="selectOption(option)"
                    >
                        {{ option.label }}
                    </button>
                    <button
                        v-if="manageMode"
                        type="button"
                        @click="deleteOption(option)"
                        class="ml-2 flex-shrink-0 text-red-400 hover:text-red-600"
                        :title="__('global.select_creatable.delete')"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </li>
            </ul>

            <div
                v-if="query.trim() && !exactMatchExists"
                class="border-t border-gray-100 p-2 dark:border-gray-700"
            >
                <button
                    type="button"
                    :disabled="creating"
                    @click="createOption"
                    class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm text-indigo-600 hover:bg-indigo-50 disabled:opacity-50 dark:text-indigo-400 dark:hover:bg-white/5"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                    </svg>
                    {{ __('global.select_creatable.create', { value: query.trim() }) }}
                </button>
            </div>

            <p v-if="errorMessage" class="border-t border-gray-100 px-3 py-2 text-xs text-red-500 dark:border-gray-700">
                {{ errorMessage }}
            </p>
        </div>
    </div>
</template>