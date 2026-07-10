<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { trans as __ } from 'laravel-vue-i18n'; // Importado helper de tradução
import { CurrencyDollarIcon, ExclamationTriangleIcon, ArrowsRightLeftIcon, TruckIcon } from '@heroicons/vue/20/solid';

interface Props {
    widgets: {
        kpis: {
            stock_value: number;
            low_stock_count: number;
            recent_transitions: number;
            active_suppliers: number;
        };
        stock_by_category: { labels: string[]; values: number[] };
        movement_trend: { labels: string[]; purchases: number[]; sales: number[] };
        top_suppliers: { labels: string[]; values: number[] };
        low_stock: { name: string; quantity: number }[];
        dead_stock: { name: string; days_idle: number | null }[];
    };
}

const props = defineProps<Props>();

const maxLowStockValue = computed(() => {
    if (!props.widgets.low_stock || props.widgets.low_stock.length === 0) {
        return 5;
    }
    return Math.max(...props.widgets.low_stock.map(item => item.quantity));
});

const money = (v: number) => (v ?? 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

const trendOptions = computed(() => ({
    chart: { toolbar: { show: false }, fontFamily: 'ui-sans-serif, system-ui, sans-serif' },
    colors: ['#3B82F6', '#EF4444'],
    stroke: { curve: 'smooth', width: 2 },
    xaxis: { categories: props.widgets.movement_trend.labels, labels: { style: { colors: '#94a3b8', fontSize: '11px' } } },
    yaxis: { labels: { style: { colors: '#94a3b8' } } },
    legend: { position: 'bottom', fontSize: '12px' },
    grid: { borderColor: '#334155' },
    tooltip: { theme: 'dark' },
}));

// Tradução aplicada nos nomes das séries do gráfico de linhas
const trendSeries = computed(() => [
    { name: __('dashboard.trend.purchases'), data: props.widgets.movement_trend.purchases },
    { name: __('dashboard.trend.sales'), data: props.widgets.movement_trend.sales },
]);

const categoryOptions = computed(() => ({
    chart: { fontFamily: 'ui-sans-serif, system-ui, sans-serif' },
    colors: ['#3B82F6', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6', '#06B6D4'],
    labels: props.widgets.stock_by_category.labels,
    legend: { position: 'bottom', fontSize: '12px' },
    tooltip: { theme: 'dark', y: { formatter: (v: number) => money(v) } },
}));

const supplierOptions = computed(() => ({
    chart: { toolbar: { show: false }, fontFamily: 'ui-sans-serif, system-ui, sans-serif' },
    colors: ['#3B82F6'],
    plotOptions: { bar: { horizontal: true, borderRadius: 4, barHeight: '55%' } },
    xaxis: { categories: props.widgets.top_suppliers.labels, labels: { style: { colors: '#94a3b8' } } },
    dataLabels: { enabled: false },
    grid: { borderColor: '#334155' },
    tooltip: { theme: 'dark', y: { formatter: (v: number) => money(v) } },
}));

const getPastDateString = (daysAgo: number) => {
    const date = new Date();
    date.setDate(date.getDate() - daysAgo);
    
    date.setHours(0, 0, 0, 0); 
    
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    
    return `${year}-${month}-${day}T${hours}:${minutes}`;
};
</script>

<template>
    <Head :title="__('dashboard.title')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ __('dashboard.title') }}
            </h2>
        </template>

        <div class="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6">

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <Link 
                    href="/transitions" 
                    :data="{ direction: 'asc', field: 'supplier_id', page: 1, type: 'PURCHASE' }"
                    class="block bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 hover:border-blue-500 rounded-xl p-4 hover:scale-[1.02] transition-all cursor-pointer"
                >
                    <div class="flex items-center gap-2 text-blue-400 mb-2">
                        <CurrencyDollarIcon class="w-4 h-4" />
                        <span class="text-[10px] font-bold uppercase tracking-widest text-gray-400">
                            {{ __('dashboard.kpi.stock_value') }}
                        </span>
                    </div>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white">
                        {{ money(widgets.kpis.stock_value) }}
                    </p>
                </Link>

                <Link 
                    href="/stocks" 
                    :data="{ direction: 'asc', field: 'quantity', page: 1, quantity_max: maxLowStockValue, sort: 'quantity' }"
                    class="block bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 hover:border-red-500 rounded-xl p-4 hover:scale-[1.02] transition-all cursor-pointer"
                >
                    <div class="flex items-center gap-2 text-red-400 mb-2">
                        <ExclamationTriangleIcon class="w-4 h-4" />
                        <span class="text-[10px] font-bold uppercase tracking-widest text-gray-400">
                            {{ __('dashboard.kpi.low_stock') }}
                        </span>
                    </div>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white">
                        {{ widgets.kpis.low_stock_count }}
                    </p>
                </Link>

                <Link 
                    href="/transitions" 
                    :data="{ 
                        created_at_min: getPastDateString(7), 
                        direction: 'asc', 
                        field: 'supplier_id', 
                        page: 1 
                    }"
                    class="block bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 hover:border-green-500 rounded-xl p-4 hover:scale-[1.02] transition-all cursor-pointer"
                >
                    <div class="flex items-center gap-2 text-green-400 mb-2">
                        <ArrowsRightLeftIcon class="w-4 h-4" />
                        <span class="text-[10px] font-bold uppercase tracking-widest text-gray-400">
                            {{ __('dashboard.kpi.transitions_7d') }}
                        </span>
                    </div>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white">
                        {{ widgets.kpis.recent_transitions }}
                    </p>
                </Link>

                <Link 
                    href="/suppliers" 
                    :data="{ direction: 'asc', field: 'name', page: 1 }"
                    class="block bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 hover:border-purple-500 rounded-xl p-4 hover:scale-[1.02] transition-all cursor-pointer"
                >
                    <div class="flex items-center gap-2 text-purple-400 mb-2">
                        <TruckIcon class="w-4 h-4" />
                        <span class="text-[10px] font-bold uppercase tracking-widest text-gray-400">
                            {{ __('dashboard.kpi.active_suppliers') }}
                        </span>
                    </div>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white">
                        {{ widgets.kpis.active_suppliers }}
                    </p>
                </Link>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                        {{ __('dashboard.chart.movement_trend_title') }}
                    </p>
                    <VueApexCharts type="area" height="240" :options="trendOptions" :series="trendSeries" />
                </div>
                <div class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                        {{ __('dashboard.chart.value_by_category_title') }}
                    </p>
                    <VueApexCharts type="donut" height="240" :options="categoryOptions" :series="widgets.stock_by_category.values" />
                </div>
            </div>

            <div class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                    {{ __('dashboard.chart.top_suppliers_title') }}
                </p>
                <VueApexCharts type="bar" height="220" :options="supplierOptions" :series="[{ name: __('dashboard.trend.purchases'), data: widgets.top_suppliers.values }]" />
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                        {{ __('dashboard.list.low_stock_title') }}
                    </p>
                    <div v-if="widgets.low_stock.length === 0" class="text-xs text-gray-400">
                        {{ __('dashboard.list.low_stock_empty') }}
                    </div>
                    <div v-for="item in widgets.low_stock" :key="item.name" class="flex justify-between text-sm py-2 border-b border-gray-100 dark:border-gray-700/30 last:border-0">
                        <span class="text-gray-700 dark:text-slate-300">{{ item.name }}</span>
                        <span class="font-semibold text-red-500">{{ item.quantity }} {{ __('dashboard.unit.pieces') }}</span>
                    </div>
                </div>
                <div class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                        {{ __('dashboard.list.dead_stock_title') }}
                    </p>
                    <div v-if="widgets.dead_stock.length === 0" class="text-xs text-gray-400">
                        {{ __('dashboard.list.dead_stock_empty') }}
                    </div>
                    <div v-for="item in widgets.dead_stock" :key="item.name" class="flex justify-between text-sm py-2 border-b border-gray-100 dark:border-gray-700/30 last:border-0">
                        <span class="text-gray-700 dark:text-slate-300">{{ item.name }}</span>
                        <span class="text-gray-400 dark:text-slate-500">
                            {{ item.days_idle === null ? __('dashboard.list.dead_stock_no_movement') : `${item.days_idle} ${__('dashboard.unit.days')}` }}
                        </span>
                    </div>
                </div>
            </div>

        </div>
    </AuthenticatedLayout>
</template>