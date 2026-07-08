<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue: string | number | boolean | null;
        options: Array<{ value: any; label: string }> | string[];
        limit?: number;
    }>(),
    {
        limit: 20,
    }
);

const emit = defineEmits(['update:modelValue']);

const root = ref<HTMLElement | null>(null);
const query = ref('');
const open = ref(false);

const normalizedOptions = computed(() => {
    return props.options.map((option) => {
        if (typeof option === 'string') {
            return { value: option, label: option };
        }
        return option;
    });
});

const selected = computed(() => {
    return normalizedOptions.value.find((o) => String(o.value) === String(props.modelValue)) || null;
});

const filteredOptions = computed(() => {
    const search = query.value.trim().toLowerCase();
    let result = normalizedOptions.value;

    if (search) {
        result = result.filter((o) => o.label.toLowerCase().includes(search));
    }

    return result.slice(0, props.limit);
});

const toggleOpen = () => {
    open.value = !open.value;
    if (!open.value) query.value = '';
};

const selectOption = (value: any) => {
    emit('update:modelValue', value);
    query.value = '';
    open.value = false;
};

const clearSelection = () => {
    emit('update:modelValue', '');
    query.value = '';
};

const handleClickOutside = (event: MouseEvent) => {
    if (root.value && !root.value.contains(event.target as Node)) {
        open.value = false;
        query.value = '';
    }
};

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    // Suporte ao autofocus adaptado para o novo input
    if (root.value?.querySelector('input')?.hasAttribute('autofocus')) {
        root.value.querySelector('input')?.focus();
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
});

// Mantém a exposição do método focus para manter compatibilidade com o componente antigo
defineExpose({
    focus: () => root.value?.querySelector('input')?.focus()
});
</script>

<template>
    <div ref="root" class="relative mt-1">
        <div class="relative flex items-center rounded-md bg-white shadow-sm dark:bg-gray-900">
            <input
                v-model="query"
                type="text"
                @focus="open = true"
                @click="open = true"
                :placeholder="selected ? selected.label : String($t('global.select.any'))"
                class="block w-full rounded-md border-gray-300 text-sm pr-16 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300"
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
                <li v-if="filteredOptions.length === 0" class="px-3 py-2 text-gray-400">
                    {{ $t('global.select_creatable.no_results') }}
                </li>

                <li
                    v-for="option in filteredOptions"
                    :key="option.value"
                    class="flex items-center justify-between px-3 py-2 hover:bg-gray-100 dark:hover:bg-white/5"
                    :class="{ 'bg-indigo-50 dark:bg-indigo-950/30': selected?.value === option.value }"
                >
                    <button
                        type="button"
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