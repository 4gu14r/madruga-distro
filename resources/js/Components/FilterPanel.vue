<script setup lang="ts">
import DateInput from '@/Components/DateInput.vue';
import DateTimeInput from '@/Components/DateTimeInput.vue';
import { computed, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        module: string;
        fields: Array<{
            name: string;
            label: string;
            type: string;
            options?: string[] | Array<{ value: string | number; label: string }>;
            placeholder?: string;
        }>;
        modelValue: Record<string, any>;
        limits: Record<string, { min: number; max: number }>;
    }>(),
    {
        module: 'global',
    },
);

const emit = defineEmits(['update:modelValue', 'filter']);
const isExpanded = ref(false);

const updateFilter = (field: string, value: any) => {
    const newFilters = { ...props.modelValue };

    if (value === null || value === '') {
        delete newFilters[field];
    } else {
        newFilters[field] = value;
    }

    emit('update:modelValue', newFilters);
};

const handleRange = (field: string, type: 'min' | 'max', value: string) => {
    const val = Number(value);
    const minKey = `${field}_min`;
    const maxKey = `${field}_max`;

    const defaultMin = Number(props.limits[field]?.min ?? 0);
    const defaultMax = Number(props.limits[field]?.max ?? 100);

    const currentMin =
        props.modelValue[minKey] !== undefined &&
        props.modelValue[minKey] !== null
            ? Number(props.modelValue[minKey])
            : defaultMin;

    const currentMax =
        props.modelValue[maxKey] !== undefined &&
        props.modelValue[maxKey] !== null
            ? Number(props.modelValue[maxKey])
            : defaultMax;

    const newFilters = { ...props.modelValue };

    if (type === 'min') {
        const targetMin = val > currentMax ? currentMax : val;

        if (targetMin === defaultMin) {
            delete newFilters[minKey];
        } else {
            newFilters[minKey] = targetMin;
        }
    } else {
        const targetMax = val < currentMin ? currentMin : val;

        if (targetMax === defaultMax) {
            delete newFilters[maxKey];
        } else {
            newFilters[maxKey] = targetMax;
        }
    }

    emit('update:modelValue', newFilters);
};

const isMinOnTop = (field: string) => {
    const minVal = Number(
        props.modelValue[`${field}_min`] ?? props.limits[field]?.min ?? 0,
    );
    const maxLimit = Number(props.limits[field]?.max ?? 100);
    const minLimit = Number(props.limits[field]?.min ?? 0);
    return minVal > (maxLimit + minLimit) / 2;
};

const clearFilters = () => {
    emit('update:modelValue', {});
};

const activeFiltersCount = computed(() => Object.keys(props.modelValue).length);

const filteredFields = computed(() => {
    return props.fields
        .filter((f) => {
            const isVisible = (f as any).show_in_filter !== false;
            const isSupportedType = [
                'integer',
                'decimal',
                'float',
                'date',
                'datetime',
                'timestamp',
                'number',
                'enum',
                'boolean',
                'select',
            ].includes(f.type.toLowerCase());
            return isVisible && isSupportedType;
        })
        .map((f) => {
            if (
                f.type.toLowerCase() === 'enum' &&
                typeof f.options === 'string'
            ) {
                const separator = (f.options as string).includes('|')
                    ? '|'
                    : ',';
                return {
                    ...f,
                    options: (f.options as string)
                        .split(separator)
                        .map((opt) => opt.trim()),
                };
            }
            return f;
        });
});

type FilterOption = string | { value: string | number; label: string };

const getSelectOptionValue = (option: FilterOption) =>
    typeof option === 'string' ? option : option.value;

const getSelectOptionLabel = (option: FilterOption) =>
    typeof option === 'string' ? option : option.label;

const dateFilterClass =
    '!py-2 !px-3 !text-[10px] !font-bold !rounded-xl !bg-gray-50 dark:!bg-slate-800/40 !border-gray-200 dark:!border-slate-700/50 uppercase !tracking-tighter !pr-10 !shadow-none';
</script>

<template>
    <div
        v-if="filteredFields.length > 0"
        class="relative z-40 w-full space-y-3"
    >
        <div
            class="flex items-center justify-between rounded-xl border border-gray-200 bg-white/80 px-5 py-3 shadow-sm backdrop-blur-md transition-all duration-300 dark:border-slate-700/50 dark:bg-slate-900/40 dark:shadow-lg"
        >
            <button
                @click="isExpanded = !isExpanded"
                class="group flex items-center gap-3 font-medium text-gray-500 transition-colors hover:text-blue-600 dark:text-slate-400 dark:hover:text-blue-400"
            >
                <div
                    class="rounded-lg border border-gray-200 bg-gray-100 p-1.5 transition-all group-hover:border-blue-500/50 group-hover:bg-blue-500/10 dark:border-slate-700 dark:bg-slate-800"
                >
                    <svg
                        class="h-4 w-4"
                        :class="{
                            'text-blue-600 dark:text-blue-400':
                                activeFiltersCount > 0,
                        }"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"
                        />
                    </svg>
                </div>
                <span class="text-[11px] font-bold uppercase tracking-[0.15em]">
                    {{ activeFiltersCount }} {{ $t('global.filters.active') }}
                </span>
            </button>

            <button
                v-if="activeFiltersCount > 0"
                @click="clearFilters"
                class="rounded-lg border border-transparent px-3 py-1 text-[10px] font-bold uppercase text-rose-500 transition-all hover:border-rose-200 hover:bg-rose-50 dark:text-rose-400 dark:hover:border-rose-500/20 dark:hover:bg-rose-500/10"
            >
                {{ $t('global.action.reset') }}
            </button>
        </div>

        <div
            v-show="isExpanded"
            class="grid grid-cols-1 gap-10 rounded-2xl border border-gray-200 bg-white p-8 shadow-xl backdrop-blur-xl md:grid-cols-2 lg:grid-cols-3 dark:border-slate-700/50 dark:bg-slate-900/60 dark:shadow-2xl"
        >
            <div
                v-for="field in filteredFields"
                :key="field.name"
                class="space-y-4"
            >
                <div class="flex items-end justify-between px-1">
                    <label
                        class="text-[9px] font-black uppercase tracking-[0.2em] text-gray-400 dark:text-slate-500"
                        >{{
                            $t(
                                `${module}.field.${field.name.replace('_', '.')}`,
                            )
                        }}</label
                    >

                    <span
                        v-if="
                            limits[field.name] &&
                            ['integer', 'decimal', 'float', 'number'].includes(
                                field.type,
                            )
                        "
                        class="rounded border border-blue-100 bg-blue-50 px-2 py-0.5 font-mono text-[10px] font-bold text-blue-600 dark:border-blue-500/20 dark:bg-blue-500/5 dark:text-blue-400"
                    >
                        {{
                            modelValue[`${field.name}_min`] ??
                            limits[field.name]?.min
                        }}
                        —
                        {{
                            modelValue[`${field.name}_max`] ??
                            limits[field.name]?.max
                        }}
                    </span>
                </div>

                <div
                    v-if="
                        ['integer', 'decimal', 'float', 'number'].includes(
                            field.type,
                        )
                    "
                    class="group/slider relative flex h-8 w-full items-center"
                >
                    <input
                        type="range"
                        step="0.01"
                        :min="limits[field.name]?.min"
                        :max="limits[field.name]?.max"
                        :value="
                            modelValue[`${field.name}_min`] ??
                            limits[field.name]?.min
                        "
                        @input="
                            (e) =>
                                handleRange(
                                    field.name,
                                    'min',
                                    (e.target as HTMLInputElement).value,
                                )
                        "
                        :class="[
                            isMinOnTop(field.name) ? 'z-30' : 'z-20',
                            'range-input pointer-events-none absolute w-full appearance-none bg-transparent [&::-moz-range-thumb:hover]:scale-110 [&::-moz-range-thumb:hover]:bg-blue-700 dark:[&::-moz-range-thumb:hover]:bg-blue-400 [&::-moz-range-thumb]:pointer-events-auto [&::-moz-range-thumb]:h-4 [&::-moz-range-thumb]:w-4 [&::-moz-range-thumb]:cursor-pointer [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:border-2 [&::-moz-range-thumb]:border-white [&::-moz-range-thumb]:bg-blue-600 [&::-moz-range-thumb]:shadow [&::-moz-range-thumb]:transition-all [&::-moz-range-thumb]:duration-150 [&::-moz-range-thumb]:ease-in-out dark:[&::-moz-range-thumb]:border-slate-900 dark:[&::-moz-range-thumb]:bg-blue-500 [&::-webkit-slider-thumb:hover]:scale-110 [&::-webkit-slider-thumb:hover]:bg-blue-700 dark:[&::-webkit-slider-thumb:hover]:bg-blue-400 [&::-webkit-slider-thumb]:pointer-events-auto [&::-webkit-slider-thumb]:h-4 [&::-webkit-slider-thumb]:w-4 [&::-webkit-slider-thumb]:cursor-pointer [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:border-2 [&::-webkit-slider-thumb]:border-white [&::-webkit-slider-thumb]:bg-blue-600 [&::-webkit-slider-thumb]:shadow [&::-webkit-slider-thumb]:transition-all [&::-webkit-slider-thumb]:duration-150 [&::-webkit-slider-thumb]:ease-in-out dark:[&::-webkit-slider-thumb]:border-slate-900 dark:[&::-webkit-slider-thumb]:bg-blue-500',
                        ]"
                    />

                    <input
                        type="range"
                        step="0.01"
                        :min="limits[field.name]?.min"
                        :max="limits[field.name]?.max"
                        :value="
                            modelValue[`${field.name}_max`] ??
                            limits[field.name]?.max
                        "
                        @input="
                            (e) =>
                                handleRange(
                                    field.name,
                                    'max',
                                    (e.target as HTMLInputElement).value,
                                )
                        "
                        :class="[
                            !isMinOnTop(field.name) ? 'z-30' : 'z-20',
                            'range-input pointer-events-none absolute w-full appearance-none bg-transparent [&::-moz-range-thumb:hover]:scale-110 [&::-moz-range-thumb:hover]:bg-blue-700 dark:[&::-moz-range-thumb:hover]:bg-blue-400 [&::-moz-range-thumb]:pointer-events-auto [&::-moz-range-thumb]:h-4 [&::-moz-range-thumb]:w-4 [&::-moz-range-thumb]:cursor-pointer [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:border-2 [&::-moz-range-thumb]:border-white [&::-moz-range-thumb]:bg-blue-600 [&::-moz-range-thumb]:shadow [&::-moz-range-thumb]:transition-all [&::-moz-range-thumb]:duration-150 [&::-moz-range-thumb]:ease-in-out dark:[&::-moz-range-thumb]:border-slate-900 dark:[&::-moz-range-thumb]:bg-blue-500 [&::-webkit-slider-thumb:hover]:scale-110 [&::-webkit-slider-thumb:hover]:bg-blue-700 dark:[&::-webkit-slider-thumb:hover]:bg-blue-400 [&::-webkit-slider-thumb]:pointer-events-auto [&::-webkit-slider-thumb]:h-4 [&::-webkit-slider-thumb]:w-4 [&::-webkit-slider-thumb]:cursor-pointer [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:border-2 [&::-webkit-slider-thumb]:border-white [&::-webkit-slider-thumb]:bg-blue-600 [&::-webkit-slider-thumb]:shadow [&::-webkit-slider-thumb]:transition-all [&::-webkit-slider-thumb]:duration-150 [&::-webkit-slider-thumb]:ease-in-out dark:[&::-webkit-slider-thumb]:border-slate-900 dark:[&::-webkit-slider-thumb]:bg-blue-500',
                        ]"
                    />

                    <div
                        class="h-[3px] w-full rounded-full bg-gray-200 transition-colors group-hover/slider:bg-gray-300 dark:bg-slate-800 dark:group-hover/slider:bg-slate-700"
                    ></div>
                </div>

                <div
                    v-else-if="field.type.toLowerCase() === 'date'"
                    class="flex items-center gap-2"
                >
                    <DateInput
                        :id="field.name + '_min'"
                        :model-value="modelValue[field.name + '_min']"
                        @update:model-value="
                            (val) => updateFilter(field.name + '_min', val)
                        "
                        :placeholder="$t('global.filter.start')"
                        :input-class="dateFilterClass"
                    />
                    <div class="h-px w-2 bg-gray-300 dark:bg-slate-700"></div>
                    <DateInput
                        :id="field.name + '_max'"
                        :model-value="modelValue[field.name + '_max']"
                        @update:model-value="
                            (val) => updateFilter(field.name + '_max', val)
                        "
                        :placeholder="$t('global.filter.end')"
                        :input-class="dateFilterClass"
                    />
                </div>

                <div
                    v-else-if="
                        ['datetime', 'timestamp'].includes(
                            field.type.toLowerCase(),
                        )
                    "
                    class="flex items-center gap-2"
                >
                    <DateTimeInput
                        :id="field.name + '_min'"
                        :model-value="modelValue[field.name + '_min']"
                        @update:model-value="
                            (val) => updateFilter(field.name + '_min', val)
                        "
                        :placeholder="$t('global.filter.start')"
                        :input-class="dateFilterClass"
                    />
                    <div class="h-px w-2 bg-gray-300 dark:bg-slate-700"></div>
                    <DateTimeInput
                        :id="field.name + '_max'"
                        :model-value="modelValue[field.name + '_max']"
                        @update:model-value="
                            (val) => updateFilter(field.name + '_max', val)
                        "
                        :placeholder="$t('global.filter.end')"
                        :input-class="dateFilterClass"
                    />
                </div>

                <div
                    v-else-if="
                        ['boolean', 'enum', 'select'].includes(
                            field.type.toLowerCase(),
                        )
                    "
                    class="relative"
                >
                    <select
                        :value="modelValue[field.name] || ''"
                        @change="
                            updateFilter(
                                field.name,
                                ($event.target as HTMLInputElement).value,
                            )
                        "
                        class="w-full cursor-pointer appearance-none rounded-xl border border-gray-200 bg-gray-50 px-4 py-2 text-xs text-gray-700 transition-all focus:border-blue-500 focus:ring-0 dark:border-slate-700 dark:bg-slate-800/50 dark:text-slate-300"
                    >
                        <option value="" disabled selected hidden>
                            {{
                                field.type.toLowerCase() === 'select' && field.placeholder
                                    ? $t(field.placeholder)
                                    : $t('global.filters.any')
                            }}
                        </option>

                        <template v-if="field.type === 'boolean'">
                            <option value="1">
                                {{ $t(`${module}.state.yes`) }}
                            </option>
                            <option value="0">
                                {{ $t(`${module}.state.no`) }}
                            </option>
                        </template>

                        <template v-else-if="field.type.toLowerCase() === 'select'">
                            <option
                                v-for="option in (field.options ?? [])"
                                :key="getSelectOptionValue(option)"
                                :value="getSelectOptionValue(option)"
                            >
                                {{ getSelectOptionLabel(option) }}
                            </option>
                        </template>

                        <template v-else>
                            <option
                                v-for="option in field.options"
                                :key="getSelectOptionValue(option)"
                                :value="getSelectOptionValue(option)"
                            >
                                {{ $t(`${module}.enums.${getSelectOptionValue(option)}`) }}
                            </option>
                        </template>
                    </select>
                </div>
            </div>
        </div>
    </div>
</template>
