<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { formatMoneyInput, parseMoneyInput, shouldSelectAllOnKeyboardFocus } from '@/utils/money';

defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        modelValue: string | number | null | undefined;
        readonly?: boolean;
        disabled?: boolean;
    }>(),
    {
        readonly: false,
        disabled: false,
    },
);

const emit = defineEmits<{
    (event: 'update:modelValue', value: string): void;
}>();

const input = ref<HTMLInputElement | null>(null);
const formatDisplayValue = (value: string | number | null | undefined) =>
    formatMoneyInput(value);
const displayValue = ref(formatDisplayValue(props.modelValue));
let pointerInitiatedFocus = false;

const isInputFocused = () =>
    typeof document !== 'undefined' && document.activeElement === input.value;

watch(
    () => props.modelValue,
    (value) => {
        // Do not overwrite the DOM value while the user is actively editing.
        if (!isInputFocused()) {
            displayValue.value = formatDisplayValue(value);
        }
    },
);

const handlePointerDown = () => {
    pointerInitiatedFocus = document.activeElement !== input.value;
};

const handleFocus = () => {
    const shouldSelectAll = shouldSelectAllOnKeyboardFocus(pointerInitiatedFocus, props.readonly, props.disabled);
    pointerInitiatedFocus = false;

    if (shouldSelectAll && !props.readonly && !props.disabled) {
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
    emit('update:modelValue', value);
};

const handleBlur = () => {
    const rawValue = displayValue.value.trim();

    if (!rawValue) {
        displayValue.value = '';
    } else {
        const amount = parseMoneyInput(rawValue);
        displayValue.value = amount === null ? '' : formatMoneyInput(amount);
    }

    emit('update:modelValue', displayValue.value);
};

const selectAll = () => {
    input.value?.select();
};

defineExpose({
    focus: () => input.value?.focus(),
    select: selectAll,
});
</script>

<template>
    <input
        ref="input"
        v-bind="$attrs"
        type="text"
        inputmode="decimal"
        :value="displayValue"
        :readonly="props.readonly"
        :disabled="props.disabled"
        @pointerdown="handlePointerDown"
        @focus="handleFocus"
        @input="handleInput"
        @blur="handleBlur"
        @dblclick="selectAll"
    />
</template>
