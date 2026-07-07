<script setup lang="ts">
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { trans as __ } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    modelValue: string;
    fields: { name: string; label: string }[];
    currentField: string;
    module: string;
}>();

const emit = defineEmits(['update:modelValue', 'update:currentField']);

const showDropdown = ref(false);

const selectedFieldLabel = computed(() => {
    const field = props.fields.find((f) => f.name === props.currentField);
    if (!field) return __('global.all');
    const dottedKey = field.name.replace(/_/g, '.');
    return __(`${props.module}.field.${dottedKey}`);
});

const selectField = (field: { name: string; label: string }) => {
    emit('update:currentField', field.name);
    showDropdown.value = false;
};
</script>

<template>
    <div class="flex h-10 w-full items-stretch shadow-sm">
        <div class="relative flex">
            <button
                @click="showDropdown = !showDropdown"
                type="button"
                class="inline-flex items-center whitespace-nowrap rounded-s-md border border-gray-300 bg-gray-50 px-4 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-100 focus:outline-none dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
            >
                {{ selectedFieldLabel }}
                <svg
                    class="ms-2.5 h-2.5 w-2.5 transition-transform"
                    :class="{ 'rotate-180': showDropdown }"
                    aria-hidden="true"
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 10 6"
                >
                    <path
                        stroke="currentColor"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="m1 1 4 4 4-4"
                    />
                </svg>
            </button>

            <div
                v-if="showDropdown"
                class="absolute left-0 z-50 mt-11 w-44 divide-y divide-gray-100 rounded-md border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800"
            >
                <ul class="py-2 text-sm text-gray-700 dark:text-gray-200">
                    <li v-for="field in fields" :key="field.name">
                        <button
                            @click="selectField(field)"
                            class="block w-full px-4 py-2 text-left transition-colors hover:bg-gray-100 dark:hover:bg-white/5"
                        >
                            {{
                                $t(
                                    `${module}.field.${field.name.replace(/_/g, '.')}`,
                                )
                            }}
                        </button>
                    </li>
                </ul>
            </div>
        </div>

        <div class="relative flex-1">
            <input
                type="search"
                :value="modelValue"
                @input="
                    $emit(
                        'update:modelValue',
                        ($event.target as HTMLInputElement).value,
                    )
                "
                class="block h-full w-full border-y border-gray-300 bg-white p-2.5 text-sm text-gray-900 focus:border-indigo-500 focus:ring-0 dark:border-gray-700 dark:bg-gray-800 dark:text-white dark:placeholder-gray-400"
                :placeholder="
                    $t(`${module}.search.placeholder`) +
                    ' ' +
                    selectedFieldLabel +
                    '...'
                "
            />
        </div>

        <PrimaryButton
            type="submit"
            class="h-10 !rounded-s-none px-5 !shadow-none"
        >
            <svg
                class="h-4 w-4"
                aria-hidden="true"
                xmlns="http://www.w3.org/2000/svg"
                fill="none"
                viewBox="0 0 20 20"
            >
                <path
                    stroke="currentColor"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="m19 19-4-4m0-7A7 7 0 1 1 1 8a7 7 0 0 1 14 0Z"
                />
            </svg>
        </PrimaryButton>
    </div>
</template>
