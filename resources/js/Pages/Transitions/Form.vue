
<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useForm, Head, Link, router } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';
import { computed, watch, ref } from 'vue';
import { ArrowUpIcon, ArrowDownIcon } from '@heroicons/vue/20/solid';

import TextInput from '@/Components/TextInput.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
import { centsToMoneyDecimal, formatMoneyInput, moneyInputToDecimal, parseMoneyInputToCents } from '@/utils/money';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Checkbox from '@/Components/Checkbox.vue';
import SelectInput from '@/Components/SelectInput.vue';
import SelectCreatable from '@/Components/SelectCreatable.vue';
import DateInput from '@/Components/DateInput.vue';
import DateTimeInput from '@/Components/DateTimeInput.vue';

interface Props {
    item?: any;
    isEdit: boolean;
    advancedFields: {
        name: string;
        label: string;
        type: string;
        is_foreign: boolean;
        is_lookup?: boolean;
        relation?: string;
        relation_display_form?: string;
        is_currency?: boolean;
        is_cpf?: boolean;
        is_cnpj?: boolean;
        is_phone?: boolean;
        is_cep?: boolean;
        show_in_form: boolean;
        options?: string[];
    }[];
    can?: {
        create: boolean;
        edit: boolean;
        delete: boolean;
    };
    enums?: { [key: string]: Array<{ value: string; label: string }> };
    suppliers?: Array<any>;
    products?: Array<any>;
}

const props = defineProps<Props>();

const systemLocale = navigator.language;

const getCurrencyCode = (locale: string) => {
    if (locale.startsWith('pt')) return 'BRL';
    if (locale.startsWith('en')) return 'USD';
    if (locale.startsWith('es')) return 'EUR';
    return 'USD';
};

const currencyFormatter = new Intl.NumberFormat(systemLocale, {
    style: 'currency',
    currency: getCurrencyCode(systemLocale),
});

// Formata valores monetários para exibição do subtotal.
const formatAsCurrency = (value: string | number) => {
    if (value === undefined || value === null || value === '') return '';

    const decimal = typeof value === 'number' ? moneyInputToDecimal(value) : value;
    return currencyFormatter.format(Number(decimal ?? '0.00'));
};

// Use the shared formatter for values loaded from the server or selected products.
const formatPriceInput = (value: string | number): string => formatMoneyInput(value);

// Keep the API payload as a canonical decimal string; monetary math uses integer cents.
const parseCurrencyString = (value: string | number): string => moneyInputToDecimal(value) ?? '0.00';
const parseCurrencyToCents = (value: string | number): number => parseMoneyInputToCents(value) ?? 0;

const currentPage = ref(1);
const itemsPerPage = 5;

const totalPages = computed(() => Math.ceil(form.items.length / itemsPerPage));

const displayedItems = computed(() => {
    const start = (currentPage.value - 1) * itemsPerPage;
    return form.items.slice(start, start + itemsPerPage);
});

const getGlobalIndex = (localIndex: number) => {
    return (currentPage.value - 1) * itemsPerPage + localIndex;
};

const form = useForm({
    type: props.item?.type ?? '',
    supplier_id: props.item?.supplier_id ?? '',
    notes: props.item?.notes ?? '',
    subtotal: props.item?.subtotal ?? '0.00',
    items: (props.item?.items?.map((i: any) => ({
        product_id: i.product_id,
        quantity: i.quantity,
        direction: i.direction ?? 'IN',
        unit_price: formatPriceInput(i.unit_price)
    })) ?? [
        { product_id: '', quantity: 1, direction: 'IN', unit_price: formatPriceInput(0) }
    ]) as any[],
});

const isPurchase = computed(() => {
    if (!form.type) return false;

    const currentType = String(form.type).toLowerCase();

    return currentType === 'purchase' ||
        currentType === 'compra' ||
        currentType === '1';
});

watch(isPurchase, (newValue) => {
    if (!newValue) {
        form.supplier_id = '';
    }
});

const normalizedType = computed(() => String(form.type ?? '').toLowerCase());

// Ajuste: cada item tem sua própria direção (entrada/saída), não há preço e a observação é obrigatória.
const isAdjustment = computed(() => normalizedType.value === 'adjustment');

// Combos só existem em vendas.
const isSale = computed(() => normalizedType.value === 'sale');

const findProduct = (productId: any) =>
    (props.products ?? []).find(p => String(p.id) === String(productId));

const isComboItem = (item: any): boolean => !!item.product_id && !!findProduct(item.product_id)?.is_combo;

// Em vendas todos os produtos aparecem; nos demais tipos os combos ficam de fora.
const productOptions = computed(() =>
    (props.products ?? [])
        .filter(p => isSale.value || !p.is_combo)
        .map(p => ({ value: p.id, label: p.name || p.id }))
);

// Componentes exibidos sob a linha do combo: quantidade cadastrada x quantidade de combos vendidos.
// São apenas exibição; o servidor regera os componentes a partir do cadastro ao salvar.
const componentRows = (item: any): Array<{ name: string; quantity: number }> => {
    if (!isSale.value || !isComboItem(item)) return [];

    const combos = Math.max(0, Number(item.quantity) || 0);

    return (findProduct(item.product_id)?.components ?? []).map((c: any) => ({
        name: c.name,
        quantity: c.quantity * combos,
    }));
};

const setDirection = (globalIndex: number, direction: 'IN' | 'OUT') => {
    form.items[globalIndex].direction = direction;
};

// Ao sair de "Venda", combos já selecionados são limpos (combo só pode ser vendido).
watch(isSale, (sale) => {
    if (sale) return;

    form.items.forEach((item: any) => {
        if (isComboItem(item)) {
            item.product_id = '';
            item.unit_price = formatPriceInput(0);
        }
    });
});

// Observação só existe em ajustes.
watch(isAdjustment, (adjustment) => {
    if (!adjustment) {
        form.notes = '';
    }
});

// Mapeia o preço de venda ao selecionar um produto em uma saída/venda.
const handleProductChange = (localIndex: number) => {
    const globalIndex = getGlobalIndex(localIndex);
    const item = form.items[globalIndex];

    if (!isPurchase.value && item.product_id) {
        const selectedProduct = props.products?.find(
            p => String(p.id) === String(item.product_id)
        );

        if (selectedProduct && selectedProduct.sale_price !== undefined) {
            item.unit_price = formatPriceInput(selectedProduct.sale_price);
        }
    }
};

const addItem = () => {
    form.items.push({
        product_id: '',
        quantity: 1,
        direction: 'IN',
        unit_price: formatPriceInput(0)
    });

    currentPage.value = totalPages.value;
};

const removeItem = (globalIndex: number) => {
    if (form.items.length > 1) {
        form.items.splice(globalIndex, 1);

        if (currentPage.value > totalPages.value && currentPage.value > 1) {
            currentPage.value--;
        }
    }
};

const getItemError = (globalIndex: number, field: string) => {
    const targetKey = `items.${globalIndex}.${field}`;
    let rawError = form.errors[targetKey as keyof typeof form.errors] || null;

    if (!rawError) return undefined;

    if (rawError.includes('|')) {
        const [translationKey, jsonParams] = rawError.split('|');

        try {
            const params = JSON.parse(jsonParams);
            return __(translationKey, params);
        } catch (e) {
            return __(translationKey);
        }
    }

    const dotField = field.replaceAll('_', '.');

    rawError = rawError
        .replace(`items.${globalIndex}.${field}`, __('transition.item.field.' + dotField))
        .replace(`items.${globalIndex}.${dotField}`, __('transition.item.field.' + dotField));

    return __(rawError);
};

const clearItemPriceError = (globalIndex: number) => {
    form.clearErrors(`items.${globalIndex}.unit_price` as any);
};

const hasInvalidMoney = computed(() =>
    form.items.some((item: any) => {
        const rawValue = String(item.unit_price ?? '').trim();
        return rawValue !== '' && moneyInputToDecimal(rawValue) === null;
    }),
);

const calculatedSubtotal = computed(() => {
    // Ajustes não têm valor financeiro.
    if (isAdjustment.value) return '0.00';

    // Do not present a misleading subtotal while any item contains an invalid amount.
    if (hasInvalidMoney.value) return '';

    // Somente centavos inteiros entram no cálculo; componentes de combos têm preço zero.
    const totalCents = form.items.reduce((total: number, item: any) => {
        return total + (Number(item.quantity || 0) * parseCurrencyToCents(item.unit_price));
    }, 0);

    return centsToMoneyDecimal(totalCents);
});

watch(calculatedSubtotal, (newValue) => {
    form.subtotal = newValue;
}, { immediate: true });

const submit = () => {
    // Check every row, including items on pages that are not currently rendered.
    form.items.forEach((_: any, index: number) => clearItemPriceError(index));

    if (!isAdjustment.value) {
        for (const [index, item] of form.items.entries()) {
            const rawValue = String(item.unit_price ?? '').trim();

            if (rawValue && moneyInputToDecimal(rawValue) === null) {
                form.setError(`items.${index}.unit_price` as any, __('global.money.invalid'));
                currentPage.value = Math.floor(index / itemsPerPage) + 1;
                return;
            }
        }
    }

    form.transform((data) => ({
        ...data,
        items: data.items.map((item: any) => ({
            product_id: item.product_id,
            quantity: item.quantity,
            direction: item.direction,
            unit_price: isAdjustment.value ? '0.00' : parseCurrencyString(item.unit_price)
        }))
    }));

    if (props.isEdit) {
        form.put(route('transitions.update', props.item.id));
    } else {
        form.post(route('transitions.store'));
    }
};

const destroy = () => {
    if (!props.can?.delete) return;

    if (confirm(__('transition.message.delete.confirm'))) {
        router.delete(route('transitions.destroy', props.item.id));
    }
};
</script>

<template>
    <Head :title="isEdit ? __('transition.action.edit') : __('transition.action.create')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ isEdit ? __('transition.action.edit') : __('transition.action.create') }}
            </h2>
        </template>

        <div class="py-12 px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-5xl">

                <div class="bg-white dark:bg-gray-800 shadow-sm rounded-lg border border-gray-200 dark:border-gray-700">

                    <div class="p-6">
                        <form @submit.prevent="submit">

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div
                                    v-for="field in advancedFields.filter(f => f.show_in_form && f.name !== 'subtotal')"
                                    :key="field.name"
                                    class="col-span-1"
                                    v-show="field.name !== 'supplier_id' || isPurchase"
                                >
                                    <InputLabel
                                        :for="field.name"
                                        :value="__('transition.field.' + field.name.replaceAll('_', '.'))"
                                    />

                                    <template v-if="field.is_lookup">
                                        <SelectCreatable
                                            :id="field.name"
                                            v-model="(form as any)[field.name]"
                                            :endpoint="`/lookups/${field.relation}`"
                                            :display-field="field.relation_display_form"
                                            :module="field.relation"
                                            class="mt-1 block w-full"
                                        />
                                    </template>

                                    <template v-else-if="field.is_foreign">
                                        <SelectInput
                                            :id="field.name"
                                            v-model="(form as any)[field.name]"
                                            :options="(((props as any)[field.relation ? (field.relation === 'user' ? 'users' : field.relation + 's') : ''] ?? []) as any[]).map((p: any) => ({ value: p.id, label: p[field.relation_display_form || 'id'] }))"
                                            class="mt-1 block w-full"
                                        />
                                    </template>

                                    <template v-else-if="field.type === 'enum'">
                                        <SelectInput
                                            :id="field.name"
                                            v-model="(form as any)[field.name]"
                                            :options="(props.enums?.[field.name] ?? []).map(o => ({ value: o.value, label: __(o.label) }))"
                                            class="mt-1 block w-full"
                                        />
                                    </template>

                                    <template v-else-if="field.type === 'datetime' || field.type === 'date'">
                                        <DateInput
                                            :id="field.name"
                                            v-model="(form as any)[field.name]"
                                            class="mt-1 block w-full"
                                        />
                                    </template>

                                    <template v-else>
                                        <TextInput
                                            :id="field.name"
                                            v-model="(form as any)[field.name]"
                                            class="mt-1 block w-full"
                                            :mask="null"
                                        />
                                    </template>

                                    <InputError
                                        class="mt-2"
                                        :message="(form.errors as any)[field.name]
                                            ?.replace('transition.field.' + field.name, __('transition.field.' + field.name.replaceAll('_', '.')))
                                            ?.replace('transition.field.' + field.name.replaceAll('_', '.'), __('transition.field.' + field.name.replaceAll('_', '.')))"
                                    />
                                </div>
                            </div>

                            <div v-if="isAdjustment" class="mt-6">
                                <InputLabel for="notes" :value="__('transition.field.notes')" />

                                <textarea
                                    id="notes"
                                    v-model="form.notes"
                                    rows="3"
                                    maxlength="1000"
                                    :placeholder="__('transition.notes.placeholder')"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:focus:border-indigo-600 dark:focus:ring-indigo-600"
                                />

                                <InputError class="mt-2" :message="form.errors.notes ? __(form.errors.notes) : ''" />
                            </div>

                            <div class="mt-8 pt-8 border-t border-gray-200 dark:border-gray-700">
                                <div class="flex justify-between items-center mb-4">
                                    <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                                        {{ __('Itens da Transação') }}
                                        <span class="text-sm text-gray-500 font-normal ml-1">
                                            ({{ form.items.length }} {{ form.items.length === 1 ? 'item' : 'itens' }})
                                        </span>
                                    </h3>

                                    <button
                                        type="button"
                                        @click="addItem"
                                        class="inline-flex items-center px-4 py-2 bg-blue-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-500"
                                    >
                                        + {{ __('transition.item.add') }}
                                    </button>
                                </div>

                                <div class="hidden md:grid grid-cols-12 gap-4 px-4 py-2 bg-gray-50 dark:bg-gray-700/40 rounded-t-lg font-medium text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wider border border-gray-200 dark:border-gray-700">
                                    <div class="md:col-span-5">{{ __('transition.item.field.product.id') }}</div>
                                    <div v-if="isAdjustment" class="md:col-span-3">{{ __('transition.item.field.direction') }}</div>
                                    <div class="md:col-span-3">{{ __('transition.item.field.quantity') }}</div>
                                    <div v-if="!isAdjustment" class="md:col-span-3">{{ __('transition.item.field.unit.price') }}</div>
                                    <div class="md:col-span-1 text-center">{{ __('transition.item.action') }}</div>
                                </div>

                                <div class="border border-t-0 md:border-t border-gray-200 dark:border-gray-700 rounded-b-lg p-4 bg-gray-50/20 dark:bg-gray-900/10 space-y-4">
                                    <div
                                        v-for="(item, localIndex) in displayedItems"
                                        :key="getGlobalIndex(localIndex)"
                                        class="relative grid grid-cols-1 md:grid-cols-12 gap-4 items-start pb-4 md:pb-0 border-b md:border-b-0 border-gray-100 dark:border-gray-700/50 last:border-b-0"
                                        :style="{ zIndex: displayedItems.length - localIndex }"
                                    >
                                        <div class="md:col-span-5">
                                            <InputLabel
                                                :for="'product_' + getGlobalIndex(localIndex)"
                                                :value="__('transition.item.field.product.id')"
                                                class="block md:hidden mb-1"
                                            />

                                            <SelectInput
                                                :id="'product_' + getGlobalIndex(localIndex)"
                                                v-model="item.product_id"
                                                @update:modelValue="handleProductChange(localIndex)"
                                                :options="productOptions"
                                                class="block w-full"
                                            />

                                            <span
                                                v-if="isSale && isComboItem(item)"
                                                class="mt-1 inline-flex items-center rounded bg-blue-100 px-2 py-0.5 text-xs font-semibold uppercase tracking-wider text-blue-800 dark:bg-blue-900/40 dark:text-blue-300"
                                            >
                                                {{ __('transition.item.combo.badge') }}
                                            </span>

                                            <InputError
                                                class="mt-1"
                                                :message="getItemError(getGlobalIndex(localIndex), 'product_id')"
                                            />
                                        </div>

                                        <div v-if="isAdjustment" class="md:col-span-3">
                                            <InputLabel
                                                :value="__('transition.item.field.direction')"
                                                class="block md:hidden mb-1"
                                            />

                                            <div class="inline-flex w-full overflow-hidden rounded-md border border-gray-300 shadow-sm dark:border-gray-700" role="group">
                                                <button
                                                    type="button"
                                                    @click="setDirection(getGlobalIndex(localIndex), 'IN')"
                                                    :aria-pressed="item.direction !== 'OUT'"
                                                    :class="[
                                                        'flex flex-1 items-center justify-center gap-1 px-3 py-2 text-sm font-medium transition',
                                                        item.direction !== 'OUT'
                                                            ? 'bg-emerald-600 text-white'
                                                            : 'bg-white text-gray-600 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800'
                                                    ]"
                                                >
                                                    <ArrowUpIcon class="h-4 w-4" />
                                                    {{ __('transition.item.direction.in') }}
                                                </button>

                                                <button
                                                    type="button"
                                                    @click="setDirection(getGlobalIndex(localIndex), 'OUT')"
                                                    :aria-pressed="item.direction === 'OUT'"
                                                    :class="[
                                                        'flex flex-1 items-center justify-center gap-1 border-l border-gray-300 px-3 py-2 text-sm font-medium transition dark:border-gray-700',
                                                        item.direction === 'OUT'
                                                            ? 'bg-red-600 text-white'
                                                            : 'bg-white text-gray-600 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-gray-800'
                                                    ]"
                                                >
                                                    <ArrowDownIcon class="h-4 w-4" />
                                                    {{ __('transition.item.direction.out') }}
                                                </button>
                                            </div>

                                            <InputError
                                                class="mt-1"
                                                :message="getItemError(getGlobalIndex(localIndex), 'direction')"
                                            />
                                        </div>

                                        <div class="md:col-span-3">
                                            <InputLabel
                                                :for="'quantity_' + getGlobalIndex(localIndex)"
                                                :value="__('transition.item.field.quantity')"
                                                class="block md:hidden mb-1"
                                            />

                                            <TextInput
                                                :id="'quantity_' + getGlobalIndex(localIndex)"
                                                type="number"
                                                min="1"
                                                v-model="item.quantity"
                                                class="block w-full"
                                                :mask="null"
                                            />

                                            <InputError
                                                class="mt-1"
                                                :message="getItemError(getGlobalIndex(localIndex), 'quantity')"
                                            />
                                        </div>

                                        <div v-if="!isAdjustment" class="md:col-span-3">
                                            <InputLabel
                                                :for="'price_' + getGlobalIndex(localIndex)"
                                                :value="__('transition.item.field.unit.price')"
                                                class="block md:hidden mb-1"
                                            />

                                            <div
                                                class="flex w-full items-center overflow-hidden rounded-md border border-gray-300 shadow-sm focus-within:border-indigo-500 focus-within:ring-1 focus-within:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                                                :class="{ 'border-red-500 dark:border-red-500': !!getItemError(getGlobalIndex(localIndex), 'unit_price') }"
                                            >
                                                <span class="select-none px-3 text-gray-500 dark:text-gray-400">R$</span>

                                                <MoneyInput
                                                    :id="'price_' + getGlobalIndex(localIndex)"
                                                    v-model="item.unit_price"
                                                    :invalid="!!getItemError(getGlobalIndex(localIndex), 'unit_price')"
                                                    @update:modelValue="clearItemPriceError(getGlobalIndex(localIndex))"
                                                    :readonly="isSale && isComboItem(item)"
                                                    :title="isSale && isComboItem(item) ? __('transition.item.combo.price.locked') : undefined"
                                                    class="block w-full border-0 bg-transparent text-right tabular-nums shadow-none focus:border-0 focus:ring-0 dark:bg-transparent"
                                                    :class="{ 'cursor-not-allowed opacity-80': isSale && isComboItem(item) }"
                                                />
                                            </div>

                                            <InputError
                                                class="mt-1"
                                                :message="getItemError(getGlobalIndex(localIndex), 'unit_price')"
                                            />
                                        </div>

                                        <div class="md:col-span-1 text-right md:text-center pt-1 md:pt-2">
                                            <button
                                                type="button"
                                                @click="removeItem(getGlobalIndex(localIndex))"
                                                class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300 font-medium text-sm disabled:opacity-30"
                                                :disabled="form.items.length === 1"
                                            >
                                                <span class="md:hidden">{{ __('transition.action.remove') }}</span>
                                                <span class="hidden md:inline" title="Excluir item">✕</span>
                                            </button>
                                        </div>

                                        <!-- Componentes do combo: só exibição (estoque baixado por componente, preço pertence ao combo) -->
                                        <div
                                            v-if="componentRows(item).length"
                                            class="md:col-span-12 ml-2 md:ml-4 space-y-1 border-l-2 border-blue-400/60 pl-4 dark:border-blue-500/40"
                                        >
                                            <div
                                                v-for="(component, componentIndex) in componentRows(item)"
                                                :key="componentIndex"
                                                class="grid grid-cols-12 gap-4 text-sm text-gray-500 dark:text-gray-400"
                                            >
                                                <div class="col-span-12 md:col-span-5">↳ {{ component.name }}</div>
                                                <div class="col-span-5 md:col-span-3">{{ component.quantity }} un</div>
                                                <div class="col-span-7 md:col-span-3 italic">{{ __('transition.item.combo.included') }}</div>
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        v-if="totalPages > 1"
                                        class="flex items-center justify-between pt-4 border-t border-gray-200 dark:border-gray-700 text-sm"
                                    >
                                        <span class="text-gray-600 dark:text-gray-400">
                                            {{ __('Página') }} <strong>{{ currentPage }}</strong> {{ __('de') }} {{ totalPages }}
                                        </span>

                                        <div class="inline-flex gap-2">
                                            <button
                                                type="button"
                                                @click="currentPage--"
                                                :disabled="currentPage === 1"
                                                class="px-3 py-1 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded text-gray-700 dark:text-gray-300 disabled:opacity-40 font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition"
                                            >
                                                {{ __('Anterior') }}
                                            </button>

                                            <button
                                                type="button"
                                                @click="currentPage++"
                                                :disabled="currentPage === totalPages"
                                                class="px-3 py-1 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded text-gray-700 dark:text-gray-300 disabled:opacity-40 font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition"
                                            >
                                                {{ __('Próximo') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div v-if="!isAdjustment" class="mt-4 flex justify-end">
                                    <div class="w-full md:w-1/3 bg-gray-50 dark:bg-gray-700/20 p-4 rounded-lg border border-gray-100 dark:border-gray-700/50">
                                        <InputLabel
                                            for="subtotal"
                                            :value="__('transition.field.subtotal')"
                                            class="text-gray-500 dark:text-gray-400"
                                        />

                                        <input
                                            id="subtotal"
                                            type="text"
                                            :value="formatAsCurrency(form.subtotal)"
                                            class="mt-1 block w-full bg-gray-100 dark:bg-gray-900 border-gray-300 dark:border-gray-700 rounded-md shadow-sm font-bold text-xl text-right text-emerald-600 dark:text-emerald-400 font-mono focus:ring-0 focus:border-gray-300 dark:focus:border-gray-700"
                                            readonly
                                        />

                                        <InputError class="mt-2" :message="form.errors.subtotal" />
                                    </div>
                                </div>
                            </div>

                            <div class="mt-10 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-4 border-t border-gray-200 dark:border-gray-700 pt-6">

                                <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                                    <PrimaryButton
                                        :disabled="form.processing"
                                        class="w-full sm:w-auto justify-center px-6"
                                    >
                                        {{ form.processing ? __('transition.action.processing') : (isEdit ? __('transition.action.update') : __('transition.action.save')) }}
                                    </PrimaryButton>

                                    <Link
                                        :href="route('transitions.index')"
                                        class="w-full sm:w-auto"
                                    >
                                        <button
                                            type="button"
                                            class="w-full sm:w-auto px-6 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600 transition font-medium"
                                        >
                                            {{ __('transition.action.cancel') }}
                                        </button>
                                    </Link>
                                </div>

                                <div v-if="isEdit && can?.delete" class="w-full sm:w-auto text-right">
                                    <DangerButton
                                        type="button"
                                        @click="destroy"
                                        class="w-full sm:w-auto justify-center px-6"
                                    >
                                        {{ __('transition.action.delete.record') }}
                                    </DangerButton>
                                </div>

                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
