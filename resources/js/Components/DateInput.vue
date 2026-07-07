<script setup lang="ts">
import InputLabel from '@/Components/InputLabel.vue';
import dayjs from 'dayjs';
import customParseFormat from 'dayjs/plugin/customParseFormat';
import { getActiveLanguage } from 'laravel-vue-i18n';
import { DatePicker } from 'v-calendar';
import { computed, ref, watch } from 'vue';

dayjs.extend(customParseFormat);

interface Props {
    modelValue: string | null;
    id?: string;
    label?: string;
    inputClass?: string;
    labelClass?: string;
    placeholder?: string;
}

const props = defineProps<Props>();
const emit = defineEmits(['update:modelValue']);

const innerText = ref('');

const isDark = computed(() =>
    document.documentElement.classList.contains('dark'),
);
const currentLocale = computed(() => getActiveLanguage() || 'en');
const localFormat = computed(() =>
    dayjs().locale(currentLocale.value).format('L'),
);

const getLocaleFormat = () => {
    try {
        const formatter = new Intl.DateTimeFormat(currentLocale.value, {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        });

        const parts = formatter.formatToParts(new Date());

        return parts
            .filter(
                (p) =>
                    p.type === 'year' || p.type === 'month' || p.type === 'day',
            )
            .map((p) => {
                if (p.type === 'year') return 'YYYY';
                if (p.type === 'month') return 'MM';
                return 'DD';
            })
            .join('/');
    } catch (e) {
        return 'DD/MM/YYYY'; // Safe fallback
    }
};

watch(
    () => props.modelValue,
    (newVal) => {
        if (newVal && newVal.length === 10) {
            innerText.value = dayjs(newVal).format(getLocaleFormat());
        } else if (!newVal) {
            const isFocused =
                document.activeElement ===
                document.getElementById(props.id || '');
            if (!isFocused) {
                innerText.value = '';
            }
        }
    },
    { immediate: true },
);

const dateForPicker = computed({
    get: () => {
        if (!props.modelValue || props.modelValue.length < 10) return null;
        return dayjs(props.modelValue).toDate();
    },
    set: (val) => {
        if (val instanceof Date) {
            emit('update:modelValue', dayjs(val).format('YYYY-MM-DD'));
        } else {
            emit('update:modelValue', null);
        }
    },
});

const maskDate = (e: Event) => {
    const input = e.target as HTMLInputElement;
    const cleanValue = input.value.replace(/\D/g, '');

    const format = getLocaleFormat(); // e.g. 'YYYY/MM/DD' or 'DD/MM/YYYY'
    const slots = format.split('/'); // Split into parts: ['YYYY', 'MM', 'DD']

    let masked = '';
    let currentIdx = 0;

    for (let i = 0; i < slots.length; i++) {
        const slotLength = slots[i].length; // Determines how many digits (2 or 4) the current block needs
        const segment = cleanValue.slice(currentIdx, currentIdx + slotLength);

        if (segment.length > 0) {
            if (i > 0) masked += '/'; // Add the slash if not the first block
            masked += segment;
        }

        currentIdx += slotLength;
        if (currentIdx >= cleanValue.length) break;
    }

    innerText.value = masked;

    if (masked.length === 10) {
        const parsed = dayjs(masked, format, true);
        if (parsed.isValid()) {
            emit('update:modelValue', parsed.format('YYYY-MM-DD'));
            return;
        }
    }

    emit('update:modelValue', null);
};
</script>

<template>
    <div class="w-full">
        <InputLabel
            v-if="label"
            :for="id"
            :value="label"
            :class="
                labelClass ||
                'mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300'
            "
        />

        <div class="relative">
            <DatePicker
                v-model="dateForPicker"
                :is-dark="isDark"
                :locale="currentLocale"
                :popover="{ visibility: 'click', placement: 'bottom-end' }"
            >
                <template #default="{ togglePopover }">
                    <div class="relative flex items-center">
                        <input
                            :id="id"
                            type="text"
                            :value="innerText"
                            @input="maskDate"
                            :placeholder="placeholder || localFormat"
                            maxlength="10"
                            :class="[
                                'block w-full rounded-md border-gray-300 bg-white px-4 py-2.5 pr-12 text-sm text-gray-900 shadow-sm outline-none transition-all focus:border-blue-500 focus:ring-blue-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100',
                                inputClass,
                            ]"
                        />
                        <button
                            type="button"
                            @click="togglePopover"
                            class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 transition-colors hover:text-blue-500"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                class="h-5 w-5"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    stroke-width="2"
                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"
                                />
                            </svg>
                        </button>
                    </div>
                </template>
            </DatePicker>
        </div>
    </div>
</template>
