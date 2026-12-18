<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { trans as __ } from 'laravel-vue-i18n';

interface Option {
    id: number | string;
    label: string;
}

const props = withDefaults(
    defineProps<{
        id?: string;
        modelValue: number | string | null;
        endpoint: string;
        module?: string;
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
const input = ref<HTMLInputElement | null>(null);
const query = ref('');
const options = ref<Option[]>([]);
const selected = ref<Option | null>(null);
const open = ref(false);
const loading = ref(false);
const creating = ref(false);
const manageMode = ref(false);
const errorMessage = ref('');
const activeIndex = ref(-1);
let searchTimeout: ReturnType<typeof setTimeout> | null = null;
let requestSequence = 0;

const placeholder = computed(() => __('global.select.any'));
const listboxId = computed(() => (props.id ? `${props.id}-listbox` : undefined));
const activeDescendant = computed(() =>
    activeIndex.value >= 0 && props.id
        ? `${props.id}-option-${activeIndex.value}`
        : undefined,
);
const activeOption = computed(() => options.value[activeIndex.value] ?? null);

const fetchOptions = async (search = '', requestId = ++requestSequence) => {
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await window.axios.get(props.endpoint, {
            params: { q: search, limit: props.limit },
        });

        // Ignore an older response when a newer query was entered meanwhile.
        if (requestId !== requestSequence) {
            return;
        }

        options.value = response.data?.data ?? [];
        activeIndex.value = -1;
        syncSelectedFromValue();
    } catch {
        if (requestId === requestSequence) {
            options.value = [];
            activeIndex.value = -1;
            errorMessage.value = __('global.select_creatable.load_error');
        }
    } finally {
        if (requestId === requestSequence) {
            loading.value = false;
        }
    }
};

const syncSelectedFromValue = () => {
    if (props.modelValue === null || props.modelValue === '' || props.modelValue === undefined) {
        selected.value = null;
        return;
    }

    const found = options.value.find((option) => String(option.id) === String(props.modelValue));

    if (found) {
        selected.value = found;
    }
};

const closeDropdown = () => {
    open.value = false;
    manageMode.value = false;
    query.value = '';
    activeIndex.value = -1;
};

const handleFocus = () => {
    open.value = true;
    activeIndex.value = -1;
};

onMounted(async () => {
    document.addEventListener('click', handleClickOutside);
    await fetchOptions();
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);

    if (searchTimeout) {
        clearTimeout(searchTimeout);
    }
});

watch(
    () => props.modelValue,
    () => syncSelectedFromValue(),
);

watch(query, (value) => {
    activeIndex.value = -1;

    if (searchTimeout) {
        clearTimeout(searchTimeout);
    }

    const requestId = ++requestSequence;

    // Closing the popup also clears the query. Do not issue an unnecessary lookup.
    if (!open.value) {
        loading.value = false;
        return;
    }

    loading.value = true;
    searchTimeout = setTimeout(() => {
        void fetchOptions(value, requestId);
    }, 300);
});

const handleClickOutside = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node)) {
        closeDropdown();
    }
};

const toggleOpen = () => {
    if (open.value) {
        closeDropdown();
        return;
    }

    input.value?.focus();
    open.value = true;
    void fetchOptions(query.value);
};

const selectOption = (option: Option) => {
    selected.value = option;
    emit('update:modelValue', option.id);
    closeDropdown();
};

const clearSelection = () => {
    selected.value = null;
    query.value = '';
    activeIndex.value = -1;
    emit('update:modelValue', '');
};

const createOption = async () => {
    const value = query.value.trim();

    if (!value || creating.value) {
        return;
    }

    creating.value = true;
    errorMessage.value = '';

    try {
        const response = await window.axios.post(props.endpoint, { value });
        const created: Option = response.data?.data;

        options.value = [created, ...options.value];
        selectOption(created);
    } catch (error: any) {
        errorMessage.value =
            error?.response?.data?.message ?? __('global.select_creatable.create_error');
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
        options.value = options.value.filter((item) => item.id !== option.id);

        if (selected.value?.id === option.id) {
            clearSelection();
        }

        activeIndex.value = -1;
    } catch (error: any) {
        errorMessage.value =
            error?.response?.data?.message ?? __('global.select_creatable.delete_error');
    }
};

const moveActiveOption = (direction: 1 | -1) => {
    const count = options.value.length;

    if (loading.value || !count) {
        activeIndex.value = -1;
        return;
    }

    if (!open.value) {
        open.value = true;
    }

    if (activeIndex.value < 0) {
        activeIndex.value = direction === 1 ? 0 : count - 1;
        return;
    }

    activeIndex.value = (activeIndex.value + direction + count) % count;
};

const exactMatchOption = computed(() =>
    options.value.find(
        (option) => option.label.trim().toLowerCase() === query.value.trim().toLowerCase(),
    ) ?? null,
);

const handleKeydown = (event: KeyboardEvent) => {
    if (event.altKey && event.key.toLowerCase() === 'm') {
        event.preventDefault();
        manageMode.value = !manageMode.value;
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        moveActiveOption(1);
        return;
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();
        moveActiveOption(-1);
        return;
    }

    if (event.key === 'Enter' && open.value) {
        event.preventDefault();

        if (loading.value || creating.value) {
            return;
        }

        if (activeOption.value) {
            selectOption(activeOption.value);
            return;
        }

        if (exactMatchOption.value) {
            selectOption(exactMatchOption.value);
            return;
        }

        if (query.value.trim()) {
            void createOption();
        }

        return;
    }

    if (event.key === 'Escape' && open.value) {
        event.preventDefault();
        closeDropdown();
        return;
    }

    if (event.key === 'Tab') {
        // Keep the browser's native Tab behavior: the next form field receives focus.
        closeDropdown();
        return;
    }

    if (event.key === 'Backspace' && !query.value && selected.value) {
        event.preventDefault();
        clearSelection();
        return;
    }

    if (event.key === 'Delete' && manageMode.value && activeOption.value) {
        event.preventDefault();
        void deleteOption(activeOption.value);
    }
};
</script>

<template>
    <div ref="root" class="relative">
        <div class="relative flex items-center rounded-md bg-white shadow-sm dark:bg-gray-900">
            <input
                :id="props.id"
                ref="input"
                v-model="query"
                type="text"
                role="combobox"
                aria-autocomplete="list"
                aria-haspopup="listbox"
                :aria-expanded="open"
                :aria-controls="listboxId"
                :aria-activedescendant="activeDescendant"
                @focus="handleFocus"
                @click="open = true"
                @keydown="handleKeydown"
                :placeholder="selected ? selected.label : placeholder"
                class="block w-full rounded-md border-gray-300 text-sm pr-24 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300"
            />

            <div class="absolute right-2.5 flex items-center gap-1.5 bg-transparent">
                <button
                    v-if="selected || query"
                    type="button"
                    tabindex="-1"
                    @mousedown.prevent
                    @click="clearSelection"
                    :title="__('global.select.clear')"
                    class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>

                <button
                    type="button"
                    tabindex="-1"
                    @mousedown.prevent
                    @click="manageMode = !manageMode"
                    :title="`${__('global.select_creatable.manage')} (Alt+M)`"
                    :aria-pressed="manageMode"
                    class="rounded-md p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-white/5"
                    :class="{ 'text-indigo-600 dark:text-indigo-400': manageMode }"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                    </svg>
                </button>

                <button
                    type="button"
                    tabindex="-1"
                    @mousedown.prevent
                    @click="toggleOpen"
                    :aria-label="__('global.select.toggle')"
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
            <ul
                :id="listboxId"
                role="listbox"
                :aria-busy="loading"
                class="max-h-48 overflow-y-auto py-1 text-sm"
            >
                <li v-if="loading" class="px-3 py-2 text-gray-400">
                    {{ __('global.select_creatable.loading') }}
                </li>

                <li v-else-if="options.length === 0" class="px-3 py-2 text-gray-400">
                    {{ __('global.select_creatable.no_results') }}
                </li>

                <li
                    v-for="(option, index) in options"
                    v-show="!loading"
                    :key="option.id"
                    class="flex items-center justify-between px-3 py-2 hover:bg-gray-100 dark:hover:bg-white/5"
                    :class="{
                        'bg-indigo-50 dark:bg-indigo-950/30': activeIndex === index,
                        'font-semibold': selected?.id === option.id,
                    }"
                >
                    <button
                        :id="props.id ? `${props.id}-option-${index}` : undefined"
                        type="button"
                        role="option"
                        :aria-selected="selected?.id === option.id"
                        tabindex="-1"
                        @mousedown.prevent
                        class="flex-1 text-left text-gray-700 dark:text-gray-200"
                        @click="selectOption(option)"
                    >
                        {{ option.label }}
                    </button>
                    <button
                        v-if="manageMode"
                        type="button"
                        tabindex="-1"
                        @mousedown.prevent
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
                v-if="query.trim() && !exactMatchOption"
                class="border-t border-gray-100 p-2 dark:border-gray-700"
            >
                <button
                    type="button"
                    tabindex="-1"
                    @mousedown.prevent
                    :disabled="creating || loading"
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
