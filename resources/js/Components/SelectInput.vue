<script setup lang="ts">
import { onMounted, ref } from 'vue';

defineProps<{
    modelValue: string | number | boolean;
    options: Array<{ value: any; label: string }> | string[];
}>();

defineEmits(['update:modelValue']);

const input = ref<HTMLSelectElement | null>(null);

onMounted(() => {
    if (input.value?.hasAttribute('autofocus')) {
        input.value?.focus();
    }
});

defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <select
        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-indigo-600 dark:focus:ring-indigo-600"
        :value="modelValue"
        @change="
            $emit(
                'update:modelValue',
                ($event.target as HTMLSelectElement).value,
            )
        "
        ref="input"
    >
        <option value="" disabled hidden>
            {{ $t('global.select.any') }}
        </option>

        <template
            v-for="option in options"
            :key="typeof option === 'string' ? option : option.value"
        >
            <option :value="typeof option === 'string' ? option : option.value">
                {{ typeof option === 'string' ? option : option.label }}
            </option>
        </template>
    </select>
</template>
