<script setup>
import { computed } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { trans as __ } from 'laravel-vue-i18n';

const props = defineProps({
    type: {
        type: String,
        required: true,
        // Added 'line' to validator to allow both linear formats
        validator: (v) => ['donut', 'area', 'line', 'kpi'].includes(v)
    },
    title: String,
    series: Array,
    labels: Array,
    categories: Array,
    value: [String, Number], // Aceita string ou número
    recent: String,
    growth: String,
    icon: String,
});

const chartOptions = computed(() => {
    const baseOptions = {
        colors: ['#3B82F6', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6', '#06B6D4'],
        chart: {
            fontFamily: 'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
            toolbar: { show: false },
            sparkline: { enabled: false },
        },
        plotOptions: {
            pie: {
                donut: {
                    size: '65%',
                    labels: {
                        show: true,
                        name: { show: true, fontSize: '12px' },
                        value: { show: true, fontSize: '14px', fontWeight: 600 },
                    }
                }
            }
        },
        // Removed global stroke: { show: false } to keep lines on line/area charts
        stroke: { show: props.type !== 'donut', curve: 'smooth', width: 2 },
        tooltip: {
            enabled: true,
            theme: 'dark', // Changed to dark to match your dashboard theme
        },
        dataLabels: { enabled: false },
        legend: {
            position: 'bottom',
            fontSize: '12px',
            itemMargin: { horizontal: 8 }
        },
        grid: {
            borderColor: '#334155/30', // Makes grid lines subtle in dark mode
            xaxis: { lines: { show: false } }
        }
    };

    if (props.type === 'donut') {
        return {
            ...baseOptions,
            labels: props.labels,
        };
    } else if (props.type === 'area' || props.type === 'line') {
        return {
            ...baseOptions,
            xaxis: {
                categories: props.categories || [],
                labels: { 
                    style: { colors: '#94a3b8', fontSize: '11px' } 
                },
            },
            yaxis: {
                labels: { 
                    style: { colors: '#94a3b8' },
                    formatter: (v) => v ? v.toFixed(0) : 0 
                }
            },
            fill: { 
                type: props.type === 'area' ? 'gradient' : 'solid', 
                gradient: { opacityFrom: 0.4, opacityTo: 0.05 } 
            },
            tooltip: {
                ...baseOptions.tooltip,
                y: { formatter: (v) => v.toFixed(0) + ' ' + __('dashboard.module.records_label').toLowerCase() }
            }
        };
    }

    return baseOptions;
});

const seriesData = computed(() => {
    if (props.type === 'donut') {
        return props.series;
    } else if (props.type === 'area' || props.type === 'line') {
        // If it is already formatted as an array of objects from parent component, return it directly
        if (props.series?.[0] && typeof props.series[0] === 'object' && 'data' in props.series[0]) {
            return props.series;
        }
        // Fallback case when only raw array of numbers is provided
        return [{ name: __('dashboard.module.registrations'), data: props.series || [] }];
    }
    return [];
});
</script>

<template>
    <div v-if="type === 'donut'" class="w-full">
        <VueApexCharts 
            type="donut" 
            :options="chartOptions" 
            :series="seriesData"
            height="280"
        />
    </div>

    <div v-else-if="type === 'area' || type === 'line'" class="w-full">
        <VueApexCharts 
            :type="type" 
            :options="chartOptions" 
            :series="seriesData"
            height="180"
        />
    </div>

    <div v-else-if="type === 'kpi'" class="bg-gradient-to-br from-blue-50 to-indigo-50 dark:from-slate-800 dark:to-slate-900 rounded-lg p-6 border border-blue-200 dark:border-slate-700">
        <div class="flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-600 dark:text-slate-400 font-medium">{{ title }}</p>
                <p class="text-3xl font-bold text-gray-900 dark:text-slate-100 mt-2">{{ value }}</p>
                <div class="flex items-center gap-4 mt-4">
                    <span class="text-sm text-gray-600 dark:text-slate-400">
                        {{ $t('dashboard.module.last.7.days.label') }} <span class="font-semibold text-blue-600 dark:text-blue-400">{{ recent }}</span>
                    </span>
                    <span class="inline-block px-2 py-1 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400 text-xs font-semibold rounded">
                        {{ growth }}
                    </span>
                </div>
            </div>
            <div class="text-4xl">{{ icon }}</div>
        </div>
    </div>
</template>

<style scoped>
</style>