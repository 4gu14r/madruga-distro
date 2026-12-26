
<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useForm, Head, Link } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';

import TextInput from '@/Components/TextInput.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
import { formatMoneyInput, moneyInputToDecimal } from '@/utils/money';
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
    enums?: any;
    // IDs das categorias que representam combos (categoria "Combo"/"Combos").
    comboCategoryIds?: number[];
    // Produtos que podem ser usados como componente (não inclui combos).
    componentOptions?: Array<{ value: number; label: string }>;
    // Products that can be selected as the package for an individual product.
    packProductOptions?: Array<{ value: number; label: string }>;
}

const props = defineProps<Props>();

// Format the server-side decimal value for the editable Brazilian currency field.
const formatStoredMoney = (value: any): string => formatMoneyInput(value) || '0,00';

// Inicialização do formulário com o useForm do Inertia.
interface ProductFormData {
    [key: string]: any;
    name: string;
    category_id: string | number;
    sale_price: string;
    components: Array<{ product_id: any; quantity: any }>;
    pack_product_id: string;
    units_per_pack: string;
}

const form = useForm<ProductFormData>({
    name: props.item?.name ?? '',
    category_id: props.item?.category_id ?? '',
    sale_price: formatStoredMoney(props.item?.sale_price),
    components: (props.item?.components?.map((c: any) => ({
        product_id: c.component_id,
        quantity: c.quantity,
    })) ?? []) as Array<{ product_id: any; quantity: any }>,
    pack_product_id: props.item?.pack_product_id != null ? String(props.item.pack_product_id) : '',
    units_per_pack: props.item?.units_per_pack != null ? String(props.item.units_per_pack) : '',
});

// ----- Combo: definido pela categoria do produto -----
const normalizeName = (name: string): string =>
    name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase();

const isComboName = (name: string): boolean => ['combo', 'combos'].includes(normalizeName(name));

const isCombo = ref<boolean>(
    props.comboCategoryIds?.includes(Number(props.item?.category_id)) ?? false
);

// Resolve se a categoria escolhida é combo. Categorias criadas agora (no próprio seletor)
// ainda não estão na lista inicial, então o nome é consultado no endpoint de categorias.
const resolveIsCombo = async () => {
    const id = Number(form.category_id);

    if (!id) {
        isCombo.value = false;
        return;
    }

    if (props.comboCategoryIds?.includes(id)) {
        isCombo.value = true;
        return;
    }

    try {
        const response = await (window as any).axios.get('/lookups/category', {
            params: { q: '', limit: 100 },
        });
        const found = (response.data?.data ?? []).find((o: any) => Number(o.id) === id);
        isCombo.value = !!found && isComboName(String(found.label));
    } catch (e) {
        isCombo.value = false;
    }
};

watch(() => form.category_id, resolveIsCombo, { immediate: true });

// Ao virar combo, já abre uma linha de componente em branco.
watch(isCombo, (combo) => {
    if (combo) {
        form.pack_product_id = '';
        form.units_per_pack = '';
    }

    if (combo && form.components.length === 0) {
        addComponent();
    }
});

watch(() => form.pack_product_id, (packProductId, previousPackProductId) => {
    if (!packProductId || (previousPackProductId && packProductId !== previousPackProductId)) {
        form.units_per_pack = '';
    }
});

const addComponent = () => {
    form.components.push({ product_id: '', quantity: 1 });
};

const removeComponent = (index: number) => {
    form.components.splice(index, 1);
};

const componentError = (index: number, field: 'product_id' | 'quantity'): string => {
    const message = (form.errors as any)[`components.${index}.${field}`];
    return message ? __(message) : '';
};

const packagingError = (field: 'pack_product_id' | 'units_per_pack'): string => {
    const message = form.errors[field];
    return message ? __(message) : '';
};

const submit = () => {
    // Clonamos os dados atuais para não alterar o que o usuário vê.
    const payload = { ...form.data() };

    // Keep money values as canonical decimal strings and reject unsupported precision.
    const currencyFields = props.advancedFields.filter(field => field.is_currency);
    form.clearErrors(...currencyFields.map(field => field.name));

    for (const field of currencyFields) {
        const rawValue = String(payload[field.name] ?? '').trim();

        if (!rawValue) {
            continue;
        }

        const decimalValue = moneyInputToDecimal(rawValue);

        if (decimalValue === null) {
            form.setError(field.name, __('global.money.invalid'));
            return;
        }

        payload[field.name] = decimalValue;
    }

    // Composição só vale para combos; para os demais produtos nada é enviado.
    payload.components = isCombo.value
        ? form.components.map(c => ({ product_id: c.product_id, quantity: c.quantity }))
        : [];

    // Injeta os dados modificados.
    form.transform(() => payload);

    // Envia o formulário.
    if (props.isEdit) {
        form.put(route('products.update', props.item.id), {
            preserveState: true,
        });
    } else {
        form.post(route('products.store'), {
            preserveState: true,
        });
    }
};

const destroy = () => {
    if (!props.can?.delete) return;

    if (confirm(__('product.message.delete.confirm'))) {
        form.delete(route('products.destroy', props.item.id));
    }
};

watch(() => form.errors, (newErrors) => {
    console.log('Erros no formulário agora aparecem:', newErrors);
}, { deep: true });

</script>

<template>
    <Head :title="isEdit ? __('product.action.edit') : __('product.action.create')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ isEdit ? __('product.action.edit') : __('product.action.create') }}
            </h2>
        </template>

        <div class="py-12 px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-5xl">

                <div class="bg-white dark:bg-gray-800 shadow-sm rounded-lg border border-gray-200 dark:border-gray-700">

                    <div class="p-6">
                        <form @submit.prevent="submit">

                            <div class="space-y-8">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div
                                    v-for="field in advancedFields.filter(f => f.show_in_form && f.name !== 'sale_price')"
                                    :key="field.name"
                                    class="col-span-1"
                                >
                                    <InputLabel
                                        :for="field.name"
                                        :value="__('product.field.' + field.name.replaceAll('_', '.'))"
                                    />

                                    <template v-if="field.is_lookup">
                                        <SelectCreatable
                                            :id="field.name"
                                            v-model="(form as any)[field.name]"
                                            :endpoint="`/lookups/${field.relation}`"
                                            :display-field="field.relation_display_form || 'name'"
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
                                            :options="(props.enums?.[field.name] ?? []).map((o: any) => ({ value: o.value, label: __(o.label) }))"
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

                                    <!-- Campo de moeda com prefixo fixo -->
                                    <template v-else-if="field.is_currency">
                                        <div
                                            class="mt-1 flex w-full items-center overflow-hidden rounded-md border border-gray-300 shadow-sm focus-within:border-indigo-500 focus-within:ring-1 focus-within:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                                            :class="{ 'border-red-500 dark:border-red-500': !!form.errors[field.name] }"
                                        >
                                            <span
                                                class="select-none px-3 text-gray-500 dark:text-gray-400"
                                            >
                                                R$
                                            </span>

                                            <MoneyInput
                                                :id="field.name"
                                                v-model="(form as any)[field.name]"
                                                :invalid="!!form.errors[field.name]"
                                                @update:modelValue="form.clearErrors(field.name)"
                                                class="block w-full border-0 bg-transparent text-right tabular-nums shadow-none focus:border-0 focus:ring-0 dark:bg-transparent"
                                            />
                                        </div>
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
                                        :message="form.errors[field.name]"
                                    />
                                </div>
                            </div>

                            <!-- Optional package-to-unit stock conversion. -->
                            <div v-if="!isCombo" class="border-t border-gray-200 pt-6 dark:border-gray-700">
                                <div class="mb-4">
                                    <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                                        {{ __('product.packaging.title') }}
                                    </h3>
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                        {{ __('product.packaging.hint') }}
                                    </p>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <InputLabel
                                            for="pack_product_id"
                                            :value="__('product.packaging.pack_product')"
                                        />
                                        <SelectInput
                                            id="pack_product_id"
                                            v-model="form.pack_product_id"
                                            :options="[{ value: '', label: __('product.packaging.none') }, ...(props.packProductOptions ?? [])]"
                                            class="mt-1 block w-full"
                                        />
                                        <InputError class="mt-2" :message="packagingError('pack_product_id')" />
                                    </div>

                                    <div v-if="form.pack_product_id">
                                        <InputLabel
                                            for="units_per_pack"
                                            :value="__('product.packaging.units_per_pack')"
                                        />
                                        <TextInput
                                            id="units_per_pack"
                                            v-model="form.units_per_pack"
                                            type="number"
                                            min="1"
                                            step="1"
                                            class="mt-1 block w-full"
                                            :mask="null"
                                        />
                                        <InputError class="mt-2" :message="packagingError('units_per_pack')" />
                                    </div>
                                </div>
                            </div>

                            <!-- Composição do combo: aparece só quando a categoria é Combo -->
                            <div v-if="isCombo" class="border-t border-gray-200 pt-6 dark:border-gray-700">
                                <div class="flex justify-between items-start gap-4 mb-4">
                                    <div>
                                        <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                                            {{ __('product.combo.title') }}
                                        </h3>
                                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                            {{ __('product.combo.hint') }}
                                        </p>
                                    </div>

                                    <button
                                        type="button"
                                        @click="addComponent"
                                        class="inline-flex shrink-0 items-center px-4 py-2 bg-blue-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-500"
                                    >
                                        + {{ __('product.combo.add') }}
                                    </button>
                                </div>

                                <InputError class="mb-3" :message="(form.errors as any).components ? __((form.errors as any).components) : ''" />

                                <div class="hidden md:grid grid-cols-12 gap-4 px-4 py-2 bg-gray-50 dark:bg-gray-700/40 rounded-t-lg font-medium text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wider border border-gray-200 dark:border-gray-700">
                                    <div class="md:col-span-7">{{ __('product.combo.component') }}</div>
                                    <div class="md:col-span-4">{{ __('product.combo.quantity') }}</div>
                                    <div class="md:col-span-1 text-center">{{ __('product.combo.action') }}</div>
                                </div>

                                <div class="border border-t-0 md:border-t border-gray-200 dark:border-gray-700 rounded-b-lg p-4 bg-gray-50/20 dark:bg-gray-900/10 space-y-4">
                                    <div
                                        v-for="(component, index) in form.components"
                                        :key="index"
                                        class="relative grid grid-cols-1 md:grid-cols-12 gap-4 items-start"
                                        :style="{ zIndex: form.components.length - index }"
                                    >
                                        <div class="md:col-span-7">
                                            <InputLabel
                                                :for="'component_' + index"
                                                :value="__('product.combo.component')"
                                                class="block md:hidden mb-1"
                                            />

                                            <SelectInput
                                                :id="'component_' + index"
                                                v-model="component.product_id"
                                                :options="props.componentOptions ?? []"
                                                class="block w-full"
                                            />

                                            <InputError class="mt-1" :message="componentError(index, 'product_id')" />
                                        </div>

                                        <div class="md:col-span-4">
                                            <InputLabel
                                                :for="'component_quantity_' + index"
                                                :value="__('product.combo.quantity')"
                                                class="block md:hidden mb-1"
                                            />

                                            <TextInput
                                                :id="'component_quantity_' + index"
                                                type="number"
                                                min="1"
                                                v-model="component.quantity"
                                                class="block w-full"
                                                :mask="null"
                                            />

                                            <InputError class="mt-1" :message="componentError(index, 'quantity')" />
                                        </div>

                                        <div class="md:col-span-1 text-right md:text-center pt-1 md:pt-2">
                                            <button
                                                type="button"
                                                @click="removeComponent(index)"
                                                class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300 font-medium text-sm"
                                            >
                                                ✕
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div
                                    v-for="field in advancedFields.filter(f => f.show_in_form && f.name === 'sale_price')"
                                    :key="field.name"
                                    class="col-span-1"
                                >
                                    <InputLabel
                                        :for="field.name"
                                        :value="__('product.field.' + field.name.replaceAll('_', '.'))"
                                    />

                                    <template v-if="field.is_lookup">
                                        <SelectCreatable
                                            :id="field.name"
                                            v-model="(form as any)[field.name]"
                                            :endpoint="`/lookups/${field.relation}`"
                                            :display-field="field.relation_display_form || 'name'"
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
                                            :options="(props.enums?.[field.name] ?? []).map((o: any) => ({ value: o.value, label: __(o.label) }))"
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

                                    <!-- Campo de moeda com prefixo fixo -->
                                    <template v-else-if="field.is_currency">
                                        <div
                                            class="mt-1 flex w-full items-center overflow-hidden rounded-md border border-gray-300 shadow-sm focus-within:border-indigo-500 focus-within:ring-1 focus-within:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                                            :class="{ 'border-red-500 dark:border-red-500': !!form.errors[field.name] }"
                                        >
                                            <span
                                                class="select-none px-3 text-gray-500 dark:text-gray-400"
                                            >
                                                R$
                                            </span>

                                            <MoneyInput
                                                :id="field.name"
                                                v-model="(form as any)[field.name]"
                                                :invalid="!!form.errors[field.name]"
                                                @update:modelValue="form.clearErrors(field.name)"
                                                class="block w-full border-0 bg-transparent text-right tabular-nums shadow-none focus:border-0 focus:ring-0 dark:bg-transparent"
                                            />
                                        </div>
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
                                        :message="form.errors[field.name]"
                                    />
                                </div>
                            </div>

                            </div>

                            <div class="mt-10 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-4 border-t border-gray-200 dark:border-gray-700 pt-6">

                                <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                                    <PrimaryButton
                                        :disabled="form.processing"
                                        class="w-full sm:w-auto justify-center px-6"
                                    >
                                        {{ form.processing ? __('product.action.processing') : (isEdit ? __('product.action.update') : __('product.action.save')) }}
                                    </PrimaryButton>

                                    <Link
                                        :href="route('products.index')"
                                        class="w-full sm:w-auto"
                                    >
                                        <button
                                            type="button"
                                            class="w-full sm:w-auto px-6 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600 transition font-medium"
                                        >
                                            {{ __('product.action.cancel') }}
                                        </button>
                                    </Link>
                                </div>

                                <div v-if="isEdit && can?.delete" class="w-full sm:w-auto text-right">
                                    <DangerButton
                                        type="button"
                                        @click="destroy"
                                        class="w-full sm:w-auto justify-center px-6"
                                    >
                                        {{ __('product.action.delete.record') }}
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