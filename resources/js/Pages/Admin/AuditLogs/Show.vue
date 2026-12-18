<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import dayjs from 'dayjs';

// Custom translation helper (Inertia share)
const { props: inertiaProps } = usePage();
const currentLocale = (inertiaProps as any).locale || 'en';
const __ = (key: string) => {
    const translations = (inertiaProps as any).translations || {};
    return (
        key.split('.').reduce((o, i) => (o ? o[i] : null), translations) || key
    );
};

interface LogDetails {
    id: number;
    user: string;
    action: string;
    description: { key: string; params: Record<string, string> } | string;
    ip_address: string;
    changes?: {
        attributes?: Record<string, any>;
        old?: Record<string, any>;
    };
    subject_type?: string | null;
    subject_id?: number | null;
    created_at_formatted: string;
    movement?: MovementSnapshot | null;
    movement_before?: MovementSnapshot | null;
    movement_after?: MovementSnapshot | null;
}

interface MovementItemSnapshot {
    id: number;
    parent_item_id: number | null;
    product_id: number;
    product_name: string | null;
    quantity: number;
    direction: 'IN' | 'OUT' | null;
    unit_price: string | number;
    affects_stock: boolean;
    components: MovementItemSnapshot[];
}

interface MovementSnapshot {
    id: number;
    type: string;
    supplier_name: string | null;
    notes: string | null;
    subtotal: string | number;
    items: MovementItemSnapshot[];
}

const props = defineProps<{
    log: LogDetails;
}>();

const getFieldLabel = (field: string) => {
    const moduleName =
        props.log.subject_type?.split('\\').pop()?.toLowerCase() || 'general';
    const formattedField = field.replace(/_/g, '.');

    return __(`${moduleName}.field.${formattedField}`);
};

const getActionClass = (action: string) => {
    switch (action?.toLowerCase()) {
        case 'created':
            return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400';
        case 'updated':
            return 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400';
        case 'deleted':
            return 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-400';
        default:
            return 'bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400';
    }
};

const getModuleName = (): string =>
    props.log.subject_type?.split('\\').pop()?.toLowerCase() || 'general';

const translateState = (value: boolean): string => {
    const moduleName = getModuleName();
    const key = `${moduleName}.state.${value ? 'yes' : 'no'}`;
    const translation = __(key);
    
    // If the translation was found in the JSON, return translated. Otherwise, return the raw desired key structure.
    return translation !== key ? translation : key;
};

const translateEnum = (value: string): string => {
    const moduleName = getModuleName();
    const key = `${moduleName}.enums.${value}`;
    const translation = __(key);
    
    // Returns the found translation or the structured key e.g. "task.enums.low"
    return translation !== key ? translation : key;
};

const isBooleanValue = (value: any): boolean =>
    typeof value === 'boolean' ||
    (typeof value === 'string' && /^(true|false|0|1)$/i.test(value));

const parseBooleanValue = (value: any): boolean =>
    value === true || value === 'true' || value === '1' || value === 1;

const formatCpf = (value: string): string =>
    value.replace(/\D/g, '').replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');

const formatCnpj = (value: string): string =>
    value.replace(/\D/g, '').replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');

const formatCep = (value: string): string =>
    value.replace(/\D/g, '').replace(/(\d{5})(\d{3})/, '$1-$2');

const formatPhone = (value: string): string => {
    const digits = value.replace(/\D/g, '');
    if (digits.length === 11) {
        return digits.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
    }
    return digits.replace(/(\d{2})(\d{4})(\d{4})/, '($1) $2-$3');
};

const formatCurrencyValue = (value: number | string): string => {
    const numeric = Number(value);
    if (Number.isNaN(numeric)) return String(value);

    return new Intl.NumberFormat(currentLocale, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(numeric);
};

const formatDateTimeValue = (value: string): string => {
    const parsed = dayjs(value);
    if (!parsed.isValid()) return value;
    return parsed.hour() || parsed.minute() || parsed.second()
        ? parsed.locale(currentLocale).format('L LT')
        : parsed.locale(currentLocale).format('L');
};

const isDateString = (value: string): boolean => {
    // Avoids purely numeric strings like "123" or zip codes/CPFs from being parsed as valid dates by dayjs
    if (/^\d+$/.test(value) && value.length < 8) return false;
    return dayjs(value).isValid();
};

const formatValue = (field: string, value: any): string => {
    if (value === null || value === undefined) return '-';
    if (typeof value === 'object') return JSON.stringify(value, null, 2);

    const stringValue = String(value);
    const lowerField = field.toLowerCase();
    const normalizedValue = stringValue.trim();

    // 1. Boolean check
    if (isBooleanValue(value)) {
        return translateState(parseBooleanValue(value));
    }

    // 2. Direction values use the Transition Item translation keys.
    // Keep the persisted enum (IN/OUT) unchanged and localize only its display.
    if (lowerField === 'direction') {
        const direction = normalizedValue.toLowerCase();

        if (direction === 'in' || direction === 'out') {
            return `transition.item.direction.${direction}`;
        }

        return normalizedValue;
    }

    // 3. ENUM check (known fields or those with specific keys)
    if (lowerField === 'priority' || lowerField === 'status' || lowerField === 'type') {
        return translateEnum(normalizedValue);
    }

    // 4. String formatting with masks
    if (/cpf$|\bcpf\b/.test(lowerField)) {
        return formatCpf(normalizedValue);
    }

    if (/cnpj$|\bcnpj\b/.test(lowerField)) {
        return formatCnpj(normalizedValue);
    }

    if (/cep$|\bcep\b/.test(lowerField)) {
        return formatCep(normalizedValue);
    }

    if (/phone$|\bphone\b|telephone|mobile|contact/.test(lowerField)) {
        return formatPhone(normalizedValue);
    }

    if (isDateString(normalizedValue) && /(date|deadline|created_at|updated_at)/.test(lowerField)) {
        return formatDateTimeValue(normalizedValue);
    }

    if (
        !Number.isNaN(Number(normalizedValue)) &&
        /(budget|amount|price|total|value|cost|salary|money|currency)/.test(lowerField)
    ) {
        return formatCurrencyValue(normalizedValue);
    }

    return normalizedValue;
};

const crudDetails = computed(() => {
    const changes = props.log.changes || {};
    const oldValues = changes.old || {};
    const newValues = changes.attributes || {};

    const allKeys = Array.from(
        new Set([...Object.keys(oldValues), ...Object.keys(newValues)]),
    );

    return allKeys.map((key) => ({
        field: key,
        old: oldValues[key],
        new: newValues[key],
    }));
});

const movementVersions = computed(() => {
    if (props.log.movement_before && props.log.movement_after) {
        return [
            { titleKey: 'transition.audit.before', snapshot: props.log.movement_before },
            { titleKey: 'transition.audit.after', snapshot: props.log.movement_after },
        ];
    }

    const snapshot = props.log.movement ?? props.log.movement_after ?? props.log.movement_before;

    return snapshot
        ? [{ titleKey: 'transition.audit.snapshot', snapshot }]
        : [];
});

const hasMovement = computed(() => movementVersions.value.length > 0);
const hasChanges = computed(() => crudDetails.value.length > 0 && !hasMovement.value);
</script>

<template>
    <Head :title="`${$t('audit.show.title')} #${log.id}`" />

    <AuthenticatedLayout>
        <div class="px-4 py-12 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-5xl space-y-6">
                <div
                    class="border border-gray-200 bg-white p-6 shadow-sm sm:rounded-lg dark:border-gray-700 dark:bg-gray-800"
                >
                    <h3
                        class="mb-4 border-b border-gray-100 pb-2 text-lg font-medium text-gray-900 dark:border-gray-700 dark:text-gray-100"
                    >
                        {{ $t('audit.show.event.info') }}
                    </h3>

                    <dl
                        class="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <div>
                            <dt
                                class="text-xs font-bold uppercase tracking-widest text-gray-400 dark:text-slate-500"
                            >
                                {{ $t('audit.field.user') }}
                            </dt>
                            <dd
                                class="mt-1 text-sm font-medium text-gray-900 dark:text-gray-100"
                            >
                                {{ log.user }}
                            </dd>
                        </div>

                        <div>
                            <dt
                                class="text-xs font-bold uppercase tracking-widest text-gray-400 dark:text-slate-500"
                            >
                                {{ $t('audit.field.action') }}
                            </dt>
                            <dd class="mt-1">
                                <span
                                    :class="getActionClass(log.action)"
                                    class="inline-flex items-center rounded-md px-2.5 py-0.5 text-xs font-medium uppercase tracking-wider"
                                >
                                    {{ $t('audit.enums.' + log.action) }}
                                </span>
                            </dd>
                        </div>

                        <div>
                            <dt
                                class="text-xs font-bold uppercase tracking-widest text-gray-400 dark:text-slate-500"
                            >
                                {{ $t('audit.field.ip.address') }}
                            </dt>
                            <dd
                                class="mt-1 font-mono text-sm text-gray-900 dark:text-gray-100"
                            >
                                {{ log.ip_address }}
                            </dd>
                        </div>

                        <div>
                            <dt
                                class="text-xs font-bold uppercase tracking-widest text-gray-400 dark:text-slate-500"
                            >
                                {{ $t('audit.field.date') }}
                            </dt>
                            <dd
                                class="mt-1 text-sm text-gray-900 dark:text-gray-100"
                            >
                                {{ log.created_at_formatted }}
                            </dd>
                        </div>

                        <div v-if="log.subject_type" class="sm:col-span-2">
                            <dt class="text-xs font-bold uppercase tracking-widest text-gray-400 dark:text-slate-500">
                                {{ $t('audit.show.subject.type') }}
                            </dt>
                            <dd class="mt-1 font-mono text-sm text-gray-900 dark:text-gray-100">
                                {{ $t(getModuleName() + '.title') }}
                            </dd>
                        </div>

                        <div v-if="log.subject_id" class="sm:col-span-2">
                            <dt
                                class="text-xs font-bold uppercase tracking-widest text-gray-400 dark:text-slate-500"
                            >
                                {{ $t('audit.show.subject.id') }}
                            </dt>
                            <dd
                                class="mt-1 font-mono text-sm text-gray-900 dark:text-gray-100"
                            >
                                #{{ log.subject_id }}
                            </dd>
                        </div>

                        <div class="sm:col-span-2 lg:col-span-4">
                            <dt
                                class="text-xs font-bold uppercase tracking-widest text-gray-400 dark:text-slate-500"
                            >
                                {{ $t('audit.field.description') }}
                            </dt>
                            <dd
                                class="mt-1 rounded border border-gray-100 bg-gray-50 p-3 text-sm text-gray-900 dark:border-slate-800 dark:bg-slate-900/40 dark:text-gray-100"
                            >
                                {{
                                    typeof log.description === 'object' &&
                                    log.description?.key
                                        ? $t(
                                              log.description.key,
                                              log.description.params,
                                          )
                                        : $t(String(log.description || ''))
                                }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div
                    v-for="version in movementVersions"
                    :key="version.snapshot.id + '-' + version.titleKey"
                    class="overflow-hidden border border-gray-200 bg-white shadow-sm sm:rounded-lg dark:border-gray-700 dark:bg-gray-800"
                >
                    <div class="border-b border-gray-100 bg-gray-50/50 px-6 py-4 dark:border-gray-700 dark:bg-slate-900/20">
                        <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ $t(version.titleKey) }}</h3>
                    </div>
                    <div class="space-y-6 p-6">
                        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div>
                                <dt class="text-xs font-bold uppercase tracking-wider text-gray-400 dark:text-gray-500">{{ $t('transition.field.type') }}</dt>
                                <dd class="mt-1 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $t('transition.enums.' + version.snapshot.type) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-bold uppercase tracking-wider text-gray-400 dark:text-gray-500">{{ $t('audit.show.subject.id') }}</dt>
                                <dd class="mt-1 font-mono text-sm text-gray-900 dark:text-gray-100">#{{ version.snapshot.id }}</dd>
                            </div>
                            <div v-if="version.snapshot.supplier_name">
                                <dt class="text-xs font-bold uppercase tracking-wider text-gray-400 dark:text-gray-500">{{ $t('transition.field.supplier.id') }}</dt>
                                <dd class="mt-1 text-sm text-gray-900 dark:text-gray-100">{{ version.snapshot.supplier_name }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-bold uppercase tracking-wider text-gray-400 dark:text-gray-500">{{ $t('transition.field.subtotal') }}</dt>
                                <dd class="mt-1 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ formatCurrencyValue(version.snapshot.subtotal) }}</dd>
                            </div>
                            <div v-if="version.snapshot.notes" class="sm:col-span-2 lg:col-span-4">
                                <dt class="text-xs font-bold uppercase tracking-wider text-gray-400 dark:text-gray-500">{{ $t('transition.field.notes') }}</dt>
                                <dd class="mt-1 whitespace-pre-wrap text-sm text-gray-900 dark:text-gray-100">{{ version.snapshot.notes }}</dd>
                            </div>
                        </dl>
                        <div>
                            <h4 class="mb-3 text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $t('transition.audit.items') }}</h4>
                            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                    <thead class="bg-gray-50 dark:bg-gray-900/50">
                                        <tr>
                                            <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $t('transition.item.field.product.id') }}</th>
                                            <th class="px-4 py-3 text-right text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $t('transition.item.field.quantity') }}</th>
                                            <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $t('transition.item.field.direction') }}</th>
                                            <th class="px-4 py-3 text-right text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $t('transition.item.field.unit.price') }}</th>
                                            <th class="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $t('transition.audit.stock.impact') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-700 dark:bg-gray-800">
                                        <template v-for="item in version.snapshot.items" :key="item.id">
                                            <tr>
                                                <td class="px-4 py-3 text-sm font-medium text-gray-900 dark:text-gray-100">
                                                    <div>{{ item.product_name || ($t('product.title') + ' #' + item.product_id) }}</div>
                                                    <div class="mt-0.5 text-xs text-gray-400">#{{ item.product_id }}</div>
                                                    <span v-if="item.components.length" class="mt-1 inline-flex rounded bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300">{{ $t('transition.audit.combo') }}</span>
                                                </td>
                                                <td class="px-4 py-3 text-right font-mono text-sm text-gray-700 dark:text-gray-300">{{ item.quantity }}</td>
                                                <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300">{{ item.direction ? $t('transition.item.direction.' + item.direction.toLowerCase()) : '-' }}</td>
                                                <td class="px-4 py-3 text-right font-mono text-sm text-gray-700 dark:text-gray-300">{{ formatCurrencyValue(item.unit_price) }}</td>
                                                <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $t(item.affects_stock ? 'transition.state.yes' : 'transition.state.no') }}</td>
                                            </tr>
                                            <tr v-for="component in item.components" :key="component.id" class="bg-gray-50/70 dark:bg-gray-900/20">
                                                <td class="px-4 py-3 pl-10 text-sm text-gray-700 dark:text-gray-300">
                                                    <div>{{ component.product_name || ($t('product.title') + ' #' + component.product_id) }}</div>
                                                    <div class="mt-0.5 text-xs text-gray-400">#{{ component.product_id }} · {{ $t('transition.audit.combo.component') }}</div>
                                                </td>
                                                <td class="px-4 py-3 text-right font-mono text-sm text-gray-700 dark:text-gray-300">{{ component.quantity }}</td>
                                                <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300">{{ component.direction ? $t('transition.item.direction.' + component.direction.toLowerCase()) : '-' }}</td>
                                                <td class="px-4 py-3 text-right font-mono text-sm text-gray-700 dark:text-gray-300">{{ formatCurrencyValue(component.unit_price) }}</td>
                                                <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300">{{ $t(component.affects_stock ? 'transition.state.yes' : 'transition.state.no') }}</td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-if="hasChanges"
                    class="overflow-hidden border border-gray-200 bg-white shadow-sm sm:rounded-lg dark:border-gray-700 dark:bg-gray-800"
                >
                    <div
                        class="border-b border-gray-100 bg-gray-50/50 px-6 py-4 dark:border-gray-700 dark:bg-slate-900/20"
                    >
                        <h3
                            class="text-lg font-medium text-gray-900 dark:text-gray-100"
                        >
                            {{ $t('audit.show.changed.fields') }}
                        </h3>
                    </div>

                    <div class="overflow-x-auto">
                        <table
                            class="min-w-full divide-y divide-gray-200 dark:divide-gray-700"
                        >
                            <thead class="bg-gray-50 dark:bg-gray-900/50">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400"
                                    >
                                        {{ $t('audit.show.field') }}
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400"
                                    >
                                        {{ $t('audit.show.before') }}
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400"
                                    >
                                        {{ $t('audit.show.after') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody
                                class="divide-y divide-gray-100 bg-white dark:divide-gray-700 dark:bg-gray-800"
                            >
                                <tr
                                    v-for="item in crudDetails"
                                    :key="item.field"
                                    class="transition hover:bg-gray-50 dark:hover:bg-slate-900/10"
                                >
                                    <td
                                        class="whitespace-nowrap px-6 py-4 text-sm text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300"
                                    >
                                        {{
                                            typeof getFieldLabel(item.field) ===
                                            'string'
                                                ? $t(getFieldLabel(item.field))
                                                : $t(item.field)
                                        }}
                                    </td>
                                    <td
                                        class="bg-rose-50/10 px-6 py-4 font-mono text-sm text-rose-600 dark:bg-rose-950/10 dark:text-rose-400"
                                    >
                                        {{ item.old !== undefined ? $t(formatValue(item.field, item.old)) : '-' }}
                                    </td>
                                    <td
                                        class="bg-emerald-50/10 px-6 py-4 font-mono text-sm text-emerald-600 dark:bg-emerald-950/10 dark:text-emerald-400"
                                    >
                                        {{ item.new !== undefined ? $t(formatValue(item.field, item.new)) : '-' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>