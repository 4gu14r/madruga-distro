
<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useForm, Head, Link } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';

import TextInput from '@/Components/TextInput.vue';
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
}

const props = defineProps<Props>();

// Formata o valor recebido do banco para exibição.
// Não adiciona R$ ao conteúdo do input.
const formatStoredMoney = (value: any): string => {
    if (value === null || value === undefined || value === '') {
        return '0,00';
    }

    const amount = Number(value);

    if (!Number.isFinite(amount)) {
        return '0,00';
    }

    return amount.toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};

// Formata o valor durante a digitação.
// Os dígitos são interpretados como centavos.
const formatMoney = (value: any): string => {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    const digits = String(value).replace(/\D/g, '');

    if (digits === '') {
        return '';
    }

    const amount = Number(digits) / 100;

    return amount.toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};

// Converte o valor formatado para decimal antes de salvar.
const unformatMoney = (value: string): number => {
    if (!value) {
        return 0;
    }

    const clean = String(value)
        .replace(/\./g, '')
        .replace(',', '.');

    return parseFloat(clean) || 0;
};

// Inicialização do formulário com o useForm do Inertia.
const form = useForm({
    name: props.item?.name ?? '',
    category_id: props.item?.category_id ?? '',
    sale_price: formatStoredMoney(props.item?.sale_price),
});

// Manipula a digitação do campo de moeda.
const handleCurrencyInput = (fieldName: string, event: Event) => {
    const input = event.target as HTMLInputElement;

    const formatted = formatMoney(input.value);

    (form as any)[fieldName] = formatted;
};

const submit = () => {
    // Clonamos os dados atuais para não alterar o que o usuário vê.
    const payload = { ...form.data() };

    // Retiramos a formatação de dinheiro antes de enviar ao Laravel.
    props.advancedFields.forEach(field => {
        if (field.is_currency && payload[field.name]) {
            payload[field.name] = unformatMoney(payload[field.name]);
        }
    });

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

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div
                                    v-for="field in advancedFields.filter(f => f.show_in_form)"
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
                                        >
                                            <span
                                                class="select-none px-3 text-gray-500 dark:text-gray-400"
                                            >
                                                R$
                                            </span>

                                            <TextInput
                                                :id="field.name"
                                                :model-value="(form as any)[field.name]"
                                                @input="handleCurrencyInput(field.name, $event)"
                                                class="block w-full border-0 bg-transparent font-mono text-right shadow-none focus:border-0 focus:ring-0 dark:bg-transparent"
                                                :mask="null"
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