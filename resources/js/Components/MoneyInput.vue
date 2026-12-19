<script setup lang="ts">
import { computed, nextTick, ref, useAttrs, watch } from 'vue';
import { trans as __ } from 'laravel-vue-i18n';
import { centsToMoneyDecimal, formatMoneyInput, parseMoneyInputToCents, shouldSelectAllOnKeyboardFocus } from '@/utils/money';

defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        modelValue: string | number | null | undefined;
        readonly?: boolean;
        disabled?: boolean;
        invalid?: boolean;
    }>(),
    {
        readonly: false,
        disabled: false,
        invalid: false,
    },
);

const emit = defineEmits<{
    (event: 'update:modelValue', value: string): void;
}>();

const attrs = useAttrs();
const input = ref<HTMLInputElement | null>(null);

const initialDisplayValue = (value: string | number | null | undefined): string => {
    const raw = String(value ?? '');
    const cents = parseMoneyInputToCents(value);

    // Keep malformed incoming values visible so they can be corrected instead of hiding them.
    return raw.trim() !== '' && cents === null ? raw : formatMoneyInput(value);
};

const displayValue = ref(initialDisplayValue(props.modelValue));
const committedValue = ref(formatMoneyInput(props.modelValue));
const isInvalid = ref(
    displayValue.value.trim() !== '' && parseMoneyInputToCents(displayValue.value) === null,
);
let pointerInitiatedFocus = false;

const isInputFocused = () =>
    typeof document !== 'undefined' && document.activeElement === input.value;

const hasExternalError = computed(() => props.invalid);
const showValidationError = computed(() => isInvalid.value && !hasExternalError.value);
const ariaInvalid = computed(() => isInvalid.value || hasExternalError.value);
const inputId = computed(() => (typeof attrs.id === 'string' ? attrs.id : undefined));
const validationMessageId = computed(() =>
    inputId.value ? inputId.value + '-money-error' : undefined,
);
const describedBy = computed(() => {
    const existing = typeof attrs['aria-describedby'] === 'string'
        ? attrs['aria-describedby']
        : '';

    return [
        existing,
        showValidationError.value ? validationMessageId.value : '',
    ].filter(Boolean).join(' ') || undefined;
});

watch(
    () => props.modelValue,
    (value) => {
        // Do not overwrite the DOM value while the user is actively editing.
        if (isInputFocused()) {
            return;
        }

        const raw = String(value ?? '');
        const cents = parseMoneyInputToCents(value);

        if (raw.trim() !== '' && cents === null) {
            displayValue.value = raw;
            isInvalid.value = true;
            return;
        }

        displayValue.value = formatMoneyInput(value);
        committedValue.value = displayValue.value;
        isInvalid.value = false;
    },
);

const handlePointerDown = () => {
    pointerInitiatedFocus = document.activeElement !== input.value;
};

const handleFocus = () => {
    const shouldSelectAll = shouldSelectAllOnKeyboardFocus(
        pointerInitiatedFocus,
        props.readonly,
        props.disabled,
    );
    pointerInitiatedFocus = false;

    if (shouldSelectAll) {
        void nextTick(() => {
            if (document.activeElement === input.value) {
                input.value?.select();
            }
        });
    }
};

const handleInput = (event: Event) => {
    const value = (event.target as HTMLInputElement).value;

    displayValue.value = value;
    isInvalid.value = value.trim() !== '' && parseMoneyInputToCents(value) === null;
    emit('update:modelValue', value);
};

const handleBlur = () => {
    const rawValue = displayValue.value.trim();

    if (!rawValue) {
        displayValue.value = '';
        committedValue.value = '';
        isInvalid.value = false;
        emit('update:modelValue', '');
        return;
    }

    const cents = parseMoneyInputToCents(rawValue);

    if (cents === null) {
        // Keep invalid text visible. The parent form blocks submission and shows the field error.
        isInvalid.value = true;
        emit('update:modelValue', displayValue.value);
        return;
    }

    displayValue.value = formatMoneyInput(centsToMoneyDecimal(cents));
    committedValue.value = displayValue.value;
    isInvalid.value = false;
    emit('update:modelValue', displayValue.value);
};

const restoreCommittedValue = () => {
    displayValue.value = committedValue.value;
    isInvalid.value = false;
    emit('update:modelValue', committedValue.value);

    void nextTick(() => {
        if (document.activeElement === input.value) {
            input.value?.select();
        }
    });
};

const selectAll = () => {
    if (!props.readonly && !props.disabled) {
        input.value?.select();
    }
};

defineExpose({
    focus: () => input.value?.focus(),
    select: selectAll,
});
</script>

<template>
    <div class="min-w-0 flex-1">
        <input
            ref="input"
            v-bind="$attrs"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            enterkeyhint="done"
            :value="displayValue"
            :readonly="props.readonly"
            :disabled="props.disabled"
            :aria-invalid="ariaInvalid ? 'true' : undefined"
            :aria-describedby="describedBy"
            class="text-gray-900 dark:text-gray-300"
            :class="{ 'text-red-600 dark:text-red-400': showValidationError }"
            @pointerdown="handlePointerDown"
            @focus="handleFocus"
            @input="handleInput"
            @blur="handleBlur"
            @dblclick="selectAll"
            @keydown.esc.prevent="restoreCommittedValue"
        />

        <p
            v-if="showValidationError"
            :id="validationMessageId"
            class="mt-1 text-xs text-red-600 dark:text-red-400"
            role="alert"
        >
            {{ __('global.money.invalid') }}
        </p>
    </div>
</template>
