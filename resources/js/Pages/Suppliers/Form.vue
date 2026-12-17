<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useForm, Head, Link, router } from '@inertiajs/vue3';
import { trans as __ } from 'laravel-vue-i18n';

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
    enums?: Record<string, Array<{ value: string; label: string }>>;
}

const props = defineProps<Props>();

const form = useForm({
    name: props.item?.name ?? '',
});

const submit = () => {
    if (props.isEdit) {
        form.put(route('suppliers.update', props.item.id));
    } else {
        form.post(route('suppliers.store'));
    }
};

const destroy = () => {
    if (!props.can?.delete) return;

    if (confirm(__('supplier.message.delete.confirm'))) {
        router.delete(route('suppliers.destroy', props.item.id));
    }
};
</script>

<template>
    <Head :title="isEdit ? __('supplier.action.edit') : __('supplier.action.create')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ isEdit ? __('supplier.action.edit') : __('supplier.action.create') }}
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
                                    <InputLabel :for="field.name" :value="__('supplier.field.' + field.name.replaceAll('_', '.'))" />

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
                                        :message="(form.errors as any)[field.name]?.replace('supplier.field.' + field.name, __( 'supplier.field.' + field.name.replaceAll('_', '.') ))" 
                                    />
                                </div>
                            </div>

                            <div class="mt-10 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-4 border-t border-gray-200 dark:border-gray-700 pt-6">
                                
                                <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                                    <PrimaryButton 
                                        :disabled="form.processing" 
                                        class="w-full sm:w-auto justify-center px-6"
                                    >
                                        {{ form.processing ? __('supplier.action.processing') : (isEdit ? __('supplier.action.update') : __('supplier.action.save')) }}
                                    </PrimaryButton>

                                    <Link
                                        :href="route('suppliers.index')"
                                        class="w-full sm:w-auto"
                                    >
                                        <button
                                            type="button"
                                            class="w-full sm:w-auto px-6 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600 transition font-medium"
                                        >
                                            {{ __('supplier.action.cancel') }}
                                        </button>
                                    </Link>
                                </div>

                                <div v-if="isEdit && can?.delete" class="w-full sm:w-auto text-right">
                                    <DangerButton
                                        type="button"
                                        @click="destroy"
                                        class="w-full sm:w-auto justify-center px-6"
                                    >
                                        {{ __('supplier.action.delete.record') }}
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
