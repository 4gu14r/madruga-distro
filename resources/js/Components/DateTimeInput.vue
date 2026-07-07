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
const datePickerRef = ref<InstanceType<typeof DatePicker> | null>(null);

const isDark = computed(() =>
    document.documentElement.classList.contains('dark'),
);
const currentLocale = computed(() => getActiveLanguage() || 'en');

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

const dateFormat = computed(() => getLocaleFormat());
const dateTimeFormat = computed(() => `${dateFormat.value} HH:mm`);
const placeholderFormat = computed(() => {
    const todayFormatted = dayjs().locale(currentLocale.value).format('L');
    return `${todayFormatted} HH:mm`;
});

const parseDateTime = (value: string) => {
    if (!value) return null;

    const normalized = value.trim().replace(/\s+/g, 'T');
    const formats = [
        'YYYY-MM-DDTHH:mm',
        'YYYY-MM-DD HH:mm',
        'YYYY-MM-DDTHH:mm:ss',
        'YYYY-MM-DDTHH:mm:ss.SSS[Z]',
    ];

    let parsed = dayjs(normalized, formats, true);
    if (!parsed.isValid()) {
        parsed = dayjs(value, dateTimeFormat.value, true);
    }
    if (!parsed.isValid()) {
        parsed = dayjs(value);
    }

    return parsed.isValid() ? parsed : null;
};

watch(
    () => props.modelValue,
    (newVal) => {
        const parsed =
            typeof newVal === 'string' ? parseDateTime(newVal) : null;

        if (parsed) {
            innerText.value = parsed.format(dateTimeFormat.value);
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
        const parsed =
            typeof props.modelValue === 'string'
                ? parseDateTime(props.modelValue)
                : null;
        return parsed ? parsed.toDate() : null;
    },
    set: (val) => {
        if (val instanceof Date) {
            const datePart = dayjs(val).format('YYYY-MM-DD');
            const timePart = dayjs(val).format('HH:mm');
            emit('update:modelValue', `${datePart}T${timePart}`);
        } else {
            emit('update:modelValue', null);
        }
    },
});

const openDatePicker = async () => {
    if (datePickerRef.value?.moveToValue) {
        await datePickerRef.value.moveToValue('start', { transition: 'none' });
    }
    datePickerRef.value?.showPopover?.();
};

const maskDateTime = (e: Event) => {
    const input = e.target as HTMLInputElement;
    const cleanValue = input.value.replace(/\D/g, '');

    const dateParts = dateFormat.value.split('/');
    let masked = '';
    let currentIdx = 0;

    for (let i = 0; i < dateParts.length; i++) {
        const part = dateParts[i];
        const length = part.length;
        const segment = cleanValue.slice(currentIdx, currentIdx + length);
        if (!segment) break;
        if (i > 0) masked += '/';
        masked += segment;
        currentIdx += length;
    }

    if (cleanValue.length > currentIdx) {
        masked += ' ';
        masked += cleanValue.slice(currentIdx, currentIdx + 2);
        currentIdx += 2;
    }
    if (cleanValue.length > currentIdx) {
        masked += ':';
        masked += cleanValue.slice(currentIdx, currentIdx + 2);
    }

    innerText.value = masked;

    if (masked.length === dateTimeFormat.value.length) {
        const parsed = dayjs(masked, dateTimeFormat.value, true);
        if (parsed.isValid()) {
            emit('update:modelValue', parsed.format('YYYY-MM-DDTHH:mm'));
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
                ref="datePickerRef"
                v-model="dateForPicker"
                :is-dark="isDark"
                :locale="currentLocale"
                mode="dateTime"
                is24hr
                :popover="{ visibility: 'click', placement: 'bottom-end' }"
            >
                <template #default="{ togglePopover }">
                    <div class="relative flex items-center">
                        <input
                            :id="id"
                            type="text"
                            :value="innerText"
                            @input="maskDateTime"
                            :placeholder="placeholder || placeholderFormat"
                            maxlength="16"
                            :class="[
                                'block w-full rounded-md border-gray-300 bg-white px-4 py-2.5 pr-12 text-sm text-gray-900 shadow-sm outline-none transition-all focus:border-blue-500 focus:ring-blue-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100',
                                inputClass,
                            ]"
                        />
                        <button
                            type="button"
                            @click="openDatePicker"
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
