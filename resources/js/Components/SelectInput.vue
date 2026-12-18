<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        id?: string;
        modelValue: string | number | boolean | null;
        options: Array<{ value: any; label: string }> | string[];
        limit?: number;
    }>(),
    {
        limit: 20,
    },
);

const emit = defineEmits(['update:modelValue']);

const root = ref<HTMLElement | null>(null);
const input = ref<HTMLInputElement | null>(null);
const query = ref('');
const open = ref(false);
const activeIndex = ref(-1);

const normalizedOptions = computed(() => {
    return props.options.map((option) => {
        if (typeof option === 'string') {
            return { value: option, label: option };
        }

        return option;
    });
});

const selected = computed(() => {
    return normalizedOptions.value.find(
        (option) => String(option.value) === String(props.modelValue),
    ) || null;
});

const filteredOptions = computed(() => {
    const search = query.value.trim().toLowerCase();
    let result = normalizedOptions.value;

    if (search) {
        result = result.filter((option) => option.label.toLowerCase().includes(search));
    }

    return result.slice(0, props.limit);
});

const listboxId = computed(() => (props.id ? `${props.id}-listbox` : undefined));
const activeDescendant = computed(() =>
    activeIndex.value >= 0 && props.id
        ? `${props.id}-option-${activeIndex.value}`
        : undefined,
);
const activeOption = computed(() => filteredOptions.value[activeIndex.value] ?? null);

watch(query, () => {
    activeIndex.value = -1;
});

const closeDropdown = () => {
    open.value = false;
    query.value = '';
    activeIndex.value = -1;
};

const toggleOpen = () => {
    if (open.value) {
        closeDropdown();
        return;
    }

    input.value?.focus();
    open.value = true;
    activeIndex.value = -1;
};

const selectOption = (value: any) => {
    emit('update:modelValue', value);
    closeDropdown();
};

const clearSelection = () => {
    emit('update:modelValue', '');
    query.value = '';
    activeIndex.value = -1;
};

const moveActiveOption = (direction: 1 | -1) => {
    const count = filteredOptions.value.length;

    if (!count) {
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

const handleKeydown = (event: KeyboardEvent) => {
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
        const option =
            activeOption.value ??
            filteredOptions.value.find(
                (item) => item.label.trim().toLowerCase() === query.value.trim().toLowerCase(),
            );

        if (option) {
            event.preventDefault();
            selectOption(option.value);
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
    }
};

const handleClickOutside = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node)) {
        closeDropdown();
    }
};

onMounted(() => {
    document.addEventListener('click', handleClickOutside);

    if (root.value?.querySelector('input')?.hasAttribute('autofocus')) {
        input.value?.focus();
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
});

defineExpose({
    focus: () => input.value?.focus(),
});
</script>

<template>
    <div ref="root" class="relative mt-1">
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
                @focus="open = true"
                @click="open = true"
                @keydown="handleKeydown"
                :placeholder="selected ? selected.label : String($t('global.select.any'))"
                class="block w-full rounded-md border-gray-300 text-sm pr-16 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300"
            />

            <div class="absolute right-2.5 flex items-center gap-1.5 bg-transparent">
                <button
                    v-if="selected || query"
                    type="button"
                    tabindex="-1"
                    @mousedown.prevent
                    @click="clearSelection"
                    :title="String($t('global.select.clear'))"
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
                    @click="toggleOpen"
                    :aria-label="String($t('global.select.toggle'))"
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
                class="max-h-48 overflow-y-auto py-1 text-sm"
            >
                <li v-if="filteredOptions.length === 0" class="px-3 py-2 text-gray-400">
                    {{ $t('global.select_creatable.no_results') }}
                </li>

                <li
                    v-for="(option, index) in filteredOptions"
                    :key="option.value"
                    class="flex items-center justify-between px-3 py-2 hover:bg-gray-100 dark:hover:bg-white/5"
                    :class="{
                        'bg-indigo-50 dark:bg-indigo-950/30': activeIndex === index,
                        'font-semibold': selected?.value === option.value,
                    }"
                >
                    <button
                        :id="props.id ? `${props.id}-option-${index}` : undefined"
                        type="button"
                        role="option"
                        :aria-selected="selected?.value === option.value"
                        tabindex="-1"
                        @mousedown.prevent
                        class="flex-1 text-left text-gray-700 dark:text-gray-200"
                        @click="selectOption(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
