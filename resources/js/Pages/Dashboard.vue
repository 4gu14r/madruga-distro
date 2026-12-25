<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import type { ApexOptions } from 'apexcharts';
import { trans as __ } from 'laravel-vue-i18n';
import { router } from '@inertiajs/vue3';
import {
    CurrencyDollarIcon,
    ExclamationTriangleIcon,
    ArrowsRightLeftIcon,
    TruckIcon,
    ArchiveBoxXMarkIcon,
    ChevronLeftIcon,
    ChevronRightIcon,
    BanknotesIcon,
    ShoppingCartIcon,
} from '@heroicons/vue/20/solid';

interface Props {
    widgets: {
        kpis: {
            stock_value: number;
            low_stock_count: number;
            low_stock_threshold: number;
            recent_transitions: number;
            active_suppliers: number;
            dead_stock_count: number;
            dead_stock_days: number;
            low_stock_min_updated_at: string;
            dead_stock_max_updated_at: string;
        };
        movement_trend: { labels: string[]; purchases: number[]; sales: number[] };
        top_suppliers: { labels: string[]; values: number[] };
        top_selling: { name: string; quantity_sold: number; revenue: number }[];
        least_selling: { name: string; quantity_sold: number; revenue: number }[];
        // Widget principal: faturamento (vendas) e gasto com reposição de estoque (compras)
        revenue: {
            weekly: { labels: string[]; values: number[] };
            monthly: { labels: string[]; values: number[] };
        };
        spending: {
            weekly: { labels: string[]; values: number[] };
            monthly: { labels: string[]; values: number[] };
        };
    };
}

const props = defineProps<Props>();

const money = (v: number) => (v ?? 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

// ---- Widget principal (faturamento x gasto) ----
// Um único período (Semanal/Mensal) controla os dois lados do carrossel.
const heroPeriod = ref<'weekly' | 'monthly'>('weekly');
const heroSlide = ref<0 | 1>(0); // 0 = faturamento, 1 = gasto com estoque

const heroSlides = computed(() => [
    {
        title: __('dashboard.hero.revenue_title'),
        subtitle: __('dashboard.hero.revenue_subtitle'),
        color: '#10B981',
        icon: BanknotesIcon,
        data: props.widgets.revenue?.[heroPeriod.value],
    },
    {
        title: __('dashboard.hero.spending_title'),
        subtitle: __('dashboard.hero.spending_subtitle'),
        color: '#EF4444',
        icon: ShoppingCartIcon,
        data: props.widgets.spending?.[heroPeriod.value],
    },
]);

const currentHeroSlide = computed(() => heroSlides.value[heroSlide.value]);

const heroTotal = computed(() => {
    const values = currentHeroSlide.value.data?.values ?? [];
    return values.reduce((sum, v) => sum + v, 0);
});

const heroOptions = computed<ApexOptions>(() => ({
    chart: { toolbar: { show: false }, fontFamily: 'ui-sans-serif, system-ui, sans-serif' },
    colors: [currentHeroSlide.value.color],
    stroke: { curve: 'smooth', width: 3 },
    xaxis: {
        categories: currentHeroSlide.value.data?.labels ?? [],
        labels: { style: { colors: '#94a3b8', fontSize: '11px' } },
    },
    yaxis: { labels: { style: { colors: '#94a3b8' }, formatter: (v: number) => money(v) } },
    grid: { borderColor: '#334155' },
    tooltip: { theme: 'dark', y: { formatter: (v: number) => money(v) } },
    fill: {
        type: 'gradient',
        gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.05, stops: [0, 90, 100] },
    },
}));

const heroSeries = computed(() => [
    { name: currentHeroSlide.value.title, data: currentHeroSlide.value.data?.values ?? [] },
]);

const goToSlide = (index: 0 | 1) => {
    heroSlide.value = index;
};

const nextSlide = () => {
    heroSlide.value = heroSlide.value === 0 ? 1 : 0;
};

const prevSlide = () => {
    heroSlide.value = heroSlide.value === 0 ? 1 : 0;
};

// ---- Gráficos existentes ----
const trendOptions = computed<ApexOptions>(() => ({
    chart: { toolbar: { show: false }, fontFamily: 'ui-sans-serif, system-ui, sans-serif' },
    colors: ['#3B82F6', '#EF4444'],
    stroke: { curve: 'smooth', width: 2 },
    xaxis: { categories: props.widgets.movement_trend.labels, labels: { style: { colors: '#94a3b8', fontSize: '11px' } } },
    yaxis: { labels: { style: { colors: '#94a3b8' } } },
    legend: { position: 'bottom', fontSize: '12px' },
    grid: { borderColor: '#334155' },
    tooltip: { theme: 'dark' },
}));

const trendSeries = computed(() => [
    { name: __('dashboard.trend.purchases'), data: props.widgets.movement_trend.purchases },
    { name: __('dashboard.trend.sales'), data: props.widgets.movement_trend.sales },
]);

const supplierOptions = computed<ApexOptions>(() => ({
    chart: { 
        toolbar: { show: false }, 
        fontFamily: 'ui-sans-serif, system-ui, sans-serif',
        events: {
            dataPointSelection: (event: any, chartContext: any, config: any) => {
                const supplierName = config.w.globals.labels[config.dataPointIndex];
                
                const params = {
                    created_at_min: getPastDateString(30),
                    direction: 'asc',
                    field: 'supplier_id',
                    page: 1,
                    search: supplierName,
                    sort: 'id',
                    type: 'PURCHASE'
                };
                router.get('/transitions', params);
            }
        }
    },
    colors: ['#3B82F6'],
    plotOptions: { bar: { horizontal: true, borderRadius: 4, barHeight: '55%' } },
    xaxis: { categories: props.widgets.top_suppliers.labels, labels: { style: { colors: '#94a3b8' } } },
    dataLabels: { enabled: false },
    grid: { borderColor: '#334155' },
    tooltip: { theme: 'dark', y: { formatter: (v: number) => money(v) } },
    cursor: 'pointer' 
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

            <!-- KPIs ROW -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
                <Link
                    href="/stocks"
                    :data="{ direction: 'desc', field: 'quantity', page: 1, quantity_min: 1, sort: 'quantity' }"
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
                    :data="{
                        direction: 'asc',
                        field: 'quantity',
                        page: 1,
                        quantity_max: widgets.kpis.low_stock_threshold,
                        sort: 'quantity',
                        updated_at_min: widgets.kpis.low_stock_min_updated_at,
                    }"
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
                    href="/stocks"
                    :data="{
                        direction: 'asc',
                        field: 'quantity',
                        page: 1,
                        quantity_min: 1,
                        sort: 'quantity',
                        updated_at_max: widgets.kpis.dead_stock_max_updated_at,
                    }"
                    class="block bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 hover:border-amber-500 rounded-xl p-4 hover:scale-[1.02] transition-all cursor-pointer"
                >
                    <div class="flex items-center gap-2 text-amber-400 mb-2">
                        <ArchiveBoxXMarkIcon class="w-4 h-4" />
                        <span class="text-[10px] font-bold uppercase tracking-widest text-gray-400">
                            {{ __('dashboard.kpi.dead_stock') }}
                        </span>
                    </div>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white">
                        {{ widgets.kpis.dead_stock_count }}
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

            <!-- WIDGET PRINCIPAL: FATURAMENTO x GASTO COM ESTOQUE (carrossel, período sincronizado) -->
            <div class="relative overflow-hidden bg-gradient-to-br from-white to-gray-50 dark:from-[#1f2937]/60 dark:to-[#111827]/60 border border-gray-200 dark:border-gray-700/50 rounded-2xl p-6 shadow-sm">
                <div class="flex items-start justify-between mb-4 gap-4">
                    <div class="flex items-center gap-3">
                        <div
                            class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                            :style="{ backgroundColor: currentHeroSlide.color + '20' }"
                        >
                            <component :is="currentHeroSlide.icon" class="w-5 h-5" :style="{ color: currentHeroSlide.color }" />
                        </div>
                        <div>
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">
                                {{ currentHeroSlide.subtitle }}
                            </p>
                            <h3 class="text-lg font-bold text-gray-800 dark:text-gray-200 mt-0.5">
                                {{ currentHeroSlide.title }}
                            </h3>
                            <p class="text-2xl font-bold mt-1" :style="{ color: currentHeroSlide.color }">
                                {{ money(heroTotal) }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-col items-end gap-3">
                        <div class="flex bg-gray-100 dark:bg-gray-800 p-0.5 rounded-lg border dark:border-gray-700/50">
                            <button
                                @click="heroPeriod = 'weekly'"
                                :class="[
                                    'px-3 py-1 text-xs font-medium rounded-md transition-all',
                                    heroPeriod === 'weekly'
                                        ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm'
                                        : 'text-gray-500 hover:text-gray-900 dark:hover:text-gray-300'
                                ]"
                            >
                                {{ __('dashboard.period.weekly') }}
                            </button>
                            <button
                                @click="heroPeriod = 'monthly'"
                                :class="[
                                    'px-3 py-1 text-xs font-medium rounded-md transition-all',
                                    heroPeriod === 'monthly'
                                        ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-sm'
                                        : 'text-gray-500 hover:text-gray-900 dark:hover:text-gray-300'
                                ]"
                            >
                                {{ __('dashboard.period.monthly') }}
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                @click="prevSlide"
                                class="w-7 h-7 flex items-center justify-center rounded-full border border-gray-200 dark:border-gray-700 text-gray-400 hover:text-gray-900 dark:hover:text-white hover:border-gray-400 transition-colors"
                                :aria-label="__('dashboard.hero.prev')"
                            >
                                <ChevronLeftIcon class="w-4 h-4" />
                            </button>
                            <button
                                v-for="(slide, index) in heroSlides"
                                :key="slide.title"
                                @click="goToSlide(index as 0 | 1)"
                                class="w-2 h-2 rounded-full transition-all"
                                :style="{ backgroundColor: heroSlide === index ? slide.color : '#4b5563' }"
                                :aria-label="slide.title"
                            />
                            <button
                                @click="nextSlide"
                                class="w-7 h-7 flex items-center justify-center rounded-full border border-gray-200 dark:border-gray-700 text-gray-400 hover:text-gray-900 dark:hover:text-white hover:border-gray-400 transition-colors"
                                :aria-label="__('dashboard.hero.next')"
                            >
                                <ChevronRightIcon class="w-4 h-4" />
                            </button>
                        </div>
                    </div>
                </div>

                <VueApexCharts type="area" height="260" :options="heroOptions" :series="heroSeries" />
            </div>

            <!-- ENTRADAS X SAÍDAS + PRODUTOS MAIS/MENOS VENDIDOS -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                        {{ __('dashboard.chart.movement_trend_title') }}
                    </p>
                    <VueApexCharts type="area" height="240" :options="trendOptions" :series="trendSeries" />
                </div>

                <div class="flex flex-col gap-6">
                    <div class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                            {{ __('dashboard.list.top_selling_title') }}
                        </p>
                        <div v-if="widgets.top_selling.length === 0" class="text-xs text-gray-400">
                            {{ __('dashboard.list.top_selling_empty') }}
                        </div>
                        <div v-for="item in widgets.top_selling" :key="item.name" class="flex justify-between items-center text-sm py-2 border-b border-gray-100 dark:border-gray-700/30 last:border-0">
                            <div class="flex flex-col">
                                <span class="text-gray-700 dark:text-slate-300">{{ item.name }}</span>
                                <span class="text-[11px] text-gray-400">{{ item.quantity_sold }} {{ __('dashboard.unit.pieces') }}</span>
                            </div>
                            <span class="font-semibold text-green-500">{{ money(item.revenue) }}</span>
                        </div>
                    </div>

                    <div class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                            {{ __('dashboard.list.least_selling_title') }}
                        </p>
                        <div v-if="widgets.least_selling.length === 0" class="text-xs text-gray-400">
                            {{ __('dashboard.list.least_selling_empty') }}
                        </div>
                        <div v-for="item in widgets.least_selling" :key="item.name" class="flex justify-between items-center text-sm py-2 border-b border-gray-100 dark:border-gray-700/30 last:border-0">
                            <div class="flex flex-col">
                                <span class="text-gray-700 dark:text-slate-300">{{ item.name }}</span>
                                <span class="text-[11px] text-gray-400">{{ item.quantity_sold }} {{ __('dashboard.unit.pieces') }}</span>
                            </div>
                            <span class="font-semibold text-gray-400">{{ money(item.revenue) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- FORNECEDORES -->
            <div class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 rounded-xl p-5">
                <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">
                    {{ __('dashboard.chart.top_suppliers_title') }}
                </p>
                <VueApexCharts type="bar" height="220" :options="supplierOptions" :series="[{ name: __('dashboard.trend.purchases'), data: widgets.top_suppliers.values }]" />
            </div>

        </div>
    </AuthenticatedLayout>
</template>