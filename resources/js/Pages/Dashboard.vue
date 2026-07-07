<script setup lang="ts">
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ChartRenderer from '@/Components/ChartRenderer.vue';
import { ChevronLeftIcon, ChevronRightIcon, UserGroupIcon, CalendarDaysIcon, CurrencyDollarIcon } from '@heroicons/vue/20/solid';

interface Props {
    widgets: {
        mode?: string;
        modules?: any[];
        wildcard_widgets?: any[];
        audit_widget?: any;
        total_modules?: number;
    };
}

const props = withDefaults(defineProps<Props>(), {
    widgets: () => ({
        mode: 'standard',
        modules: [],
        wildcard_widgets: [],
        audit_widget: null,
        total_modules: 0
    })
});

// Processing and restructuring of modules
const hasExplodedCarousel = computed(() => {
    // Keeping the logic intact
    const detailed = props.widgets.modules?.filter((m: any) => m.display_type === 'detailed') || [];
    if (detailed.length === 0) return null;
    return detailed[0].components?.find((c: any) => c.type === 'number' || c.type === 'card' || c.title?.toLowerCase().includes('total'));
});

// Banner logic
const topBannerComponent = computed(() => hasExplodedCarousel.value);

// ==========================================================
// NEW: Grouped banner for "normal" modules (non-carousel)
// When there are MORE THAN 2 modules without carousel, they stop
// becoming individual cards in the grid and become a single banner
// at the top (KPI bar style), same as audit_widget.
// ==========================================================
const groupedNormalsBanner = computed(() => {
    // If a single module "exploded banner" already exists, do not change this flow
    if (hasExplodedCarousel.value) return null;

    const detailed = props.widgets.modules?.filter((m: any) => m.display_type === 'detailed') || [];
    if (detailed.length === 0) return null;

    const groupedModulesMap: { [key: string]: any } = {};

    detailed.forEach((mod: any) => {
        if (!mod || !mod.module) return;

        if (!groupedModulesMap[mod.module]) {
            groupedModulesMap[mod.module] = {
                ...mod,
                components: mod.components ? [...mod.components] : []
            };
        } else {
            if (mod.components && Array.isArray(mod.components)) {
                groupedModulesMap[mod.module].components.push(...mod.components);
            }
            if (mod.total_records) {
                groupedModulesMap[mod.module].total_records = (Number(groupedModulesMap[mod.module].total_records) || 0) + Number(mod.total_records);
            }
            if (mod.recent_records) {
                groupedModulesMap[mod.module].recent_records = (Number(groupedModulesMap[mod.module].recent_records) || 0) + Number(mod.recent_records);
            }
        }
    });

    const unifiedModules = Object.values(groupedModulesMap);
    const normals = unifiedModules.filter((m: any) => !m.components || m.components.length <= 1);

    // Rule: only becomes a banner if there are MORE THAN 2 normal modules
    if (normals.length > 2) {
        return normals.map((mod: any) => {
            const comp = mod.components?.[0] || {};
            return {
                module: mod.module,
                icon: mod.icon || comp.icon,
                title: comp.title || mod.module,
                value: comp.value ?? mod.total_records ?? '0',
                recent: comp.recent ?? mod.recent_records,
                growth: comp.growth
            };
        });
    }

    return null;
});

const sortedDetailedCards = computed(() => {
    const detailed = props.widgets.modules?.filter((m: any) => m.display_type === 'detailed') || [];
    
    // CASE 1: If there is only a single module with carousel on the entire screen
    if (hasExplodedCarousel.value) {
        const singleModule = detailed[0];
        const banner = topBannerComponent.value;
        
        const remainingComponents = banner 
            ? singleModule.components.filter((c: any) => c.title !== banner.title)
            : singleModule.components;

        return [{
            ...singleModule,
            components: remainingComponents,
            isExplodedBase: true,
            id: singleModule.module
        }];
    }
    
    // CASE 2: Multiple modules on screen (Grouping)
    const groupedModulesMap: { [key: string]: any } = {};
    
    detailed.forEach((mod: any) => {
        if (!mod || !mod.module) return;
        
        if (!groupedModulesMap[mod.module]) {
            groupedModulesMap[mod.module] = {
                ...mod,
                components: mod.components ? [...mod.components] : []
            };
        } else {
            if (mod.components && Array.isArray(mod.components)) {
                groupedModulesMap[mod.module].components.push(...mod.components);
            }
            if (mod.total_records) {
                groupedModulesMap[mod.module].total_records = (Number(groupedModulesMap[mod.module].total_records) || 0) + Number(mod.total_records);
            }
            if (mod.recent_records) {
                groupedModulesMap[mod.module].recent_records = (Number(groupedModulesMap[mod.module].recent_records) || 0) + Number(mod.recent_records);
            }
        }
    });

    const unifiedModules = Object.values(groupedModulesMap);
    
    // We consider carousel any unified module that has MORE THAN 1 component
    const carousels = unifiedModules.filter((m: any) => m.components && m.components.length > 1);
    const normals = unifiedModules.filter((m: any) => !m.components || m.components.length <= 1);
    
    // NEW: if the grouped banner is active (>2 normals), these normal
    // modules LEAVE the grid (since they are already shown in the top banner)
    const orderedNormals = groupedNormalsBanner.value
        ? []
        : [...normals].sort((a, b) => {
            const typeA = a.components?.[0]?.type || '';
            const typeB = b.components?.[0]?.type || '';
            return typeA.localeCompare(typeB);
        });
    
    const finalCards: any[] = [];
    
    // 1. Adds the single component modules first
    orderedNormals.forEach((mod) => {
        finalCards.push({
            ...mod,
            id: mod.module
        });
    });
    
    // 2. Processes modules with multiple components
    carousels.forEach((mod) => {
        if (mod.components.length <= 1) {
            mod.components.forEach((comp: any, idx: number) => {
                finalCards.push({
                    ...mod,
                    module: mod.module,
                    components: [comp],
                    id: `${mod.module}-${idx}`
                });
            });
        } else {
            finalCards.push({
                ...mod,
                id: mod.module
            });
        }
    });
    
    return finalCards;
});

const compactModules = computed(() => 
    props.widgets.modules?.filter((m: any) => m.display_type !== 'detailed') || []
);

// Carousel slides state
const activeSlides = ref<Record<string, number>>({});

const initSlide = (moduleName: string) => {
    if (activeSlides.value[moduleName] === undefined) {
        activeSlides.value[moduleName] = 0;
    }
};

const nextSlide = (moduleName: string, max: number) => {
    initSlide(moduleName);
    if (activeSlides.value[moduleName] < max - 1) {
        activeSlides.value[moduleName]++;
    } else {
        activeSlides.value[moduleName] = 0;
    }
};

const prevSlide = (moduleName: string, max: number) => {
    initSlide(moduleName);
    if (activeSlides.value[moduleName] > 0) {
        activeSlides.value[moduleName]--;
    } else {
        activeSlides.value[moduleName] = max - 1;
    }
};

// DYNAMIC GRID DECISION
const getCardGridClass = (index: number) => {
    if (hasExplodedCarousel.value) return 'md:col-span-2';
    
    const total = sortedDetailedCards.value.length;
    
    if (total === 1) return 'md:col-span-2';
    if (total === 2) return 'md:col-span-1';
    
    if (total === 3) {
        if (index === 0) return 'md:col-span-1 md:row-span-2';
        return 'md:col-span-1';
    }
    
    if (index === total - 1 && total % 2 !== 0) return 'md:col-span-2';
    return 'md:col-span-1';
};

const isModuleExpanded = (module: any, index: number) => {
    if (hasExplodedCarousel.value) return true;

    const total = sortedDetailedCards.value.length;

    if (total <= 2) return true;

    // When there are exactly 3 modules,
    // only the first remains expanded.
    if (total === 3) {
        return index === 0;
    }

    if (index === total - 1 && total % 2 !== 0) {
        return true;
    }

    return false;
};
</script>

<template>
    <Head :title="$t('dashboard.title')" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                {{ $t('dashboard.header') }}
            </h2>
        </template>

        <div class="py-6 px-4 sm:px-6 lg:px-8 min-h-[calc(100vh-70px)] flex flex-col justify-between box-border">
            <div class="mx-auto max-w-7xl w-full flex-1 flex flex-col space-y-6">
                
                <div v-if="widgets.audit_widget" class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 sm:rounded-xl p-4 flex-none">
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                        <div v-for="card in widgets.audit_widget.cards" :key="card.label"
                            class="px-4 py-2 border-r border-gray-100 dark:border-gray-700/30 last:border-0"
                        >
                            <span class="block text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest">
                                {{ $t(card.label) }}
                            </span>
                            <span class="text-xl font-semibold text-gray-800 dark:text-slate-200 block mt-1">
                                {{ card.value }}
                            </span>
                        </div>
                    </div>
                </div>

                <div v-if="topBannerComponent" 
                    class="bg-gradient-to-r from-blue-600/10 via-[#1f2937]/40 to-transparent dark:bg-[#1f2937]/40 border border-blue-500/30 dark:border-gray-700/50 sm:rounded-xl p-4 flex flex-col sm:flex-row items-center justify-between gap-4 flex-none"
                >
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 bg-blue-500/10 text-blue-400 rounded-xl border border-blue-500/20">
                            <CurrencyDollarIcon class="w-6 h-6" />
                        </div>
                        <div>
                            <span class="block text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest">
                                {{ typeof topBannerComponent.title === 'object' && topBannerComponent.title?.key ? $t(topBannerComponent.title.key, topBannerComponent.title.params) : $t(topBannerComponent.title || '') }}
                            </span>
                            <h4 class="text-2xl font-bold text-gray-900 dark:text-white mt-0.5">
                                {{ topBannerComponent.value || '0.00' }}
                            </h4>
                        </div>
                    </div>
                    <div v-if="topBannerComponent.growth" class="flex items-center gap-2 bg-green-500/10 border border-green-500/20 px-3 py-1.5 rounded-lg">
                        <span class="text-xs font-semibold text-green-400">
                            {{ $t('dashboard.module.last.7.days.label') }} {{ topBannerComponent.recent || topBannerComponent.value }}
                        </span>
                        <span class="text-[10px] bg-green-500 text-white font-bold px-1.5 py-0.5 rounded">
                            ↑ {{ typeof topBannerComponent.growth === 'object' && topBannerComponent.growth?.key ? $t(topBannerComponent.growth.key, topBannerComponent.growth.params) : $t(topBannerComponent.growth || '') }}
                        </span>
                    </div>
                </div>

                <!-- 
                    NEW: Grouped banner of normal modules (>2 without carousel).
                    Same visual style as audit_widget, but populated by 
                    single-component detailed modules.
                -->
                <div v-if="groupedNormalsBanner" 
                    class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 sm:rounded-xl p-4 flex-none"
                >
                    <p class="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest mb-3">
                        {{ $t('dashboard.module.general.summary') }}
                    </p>
                    <div class="grid gap-4" :style="{ gridTemplateColumns: `repeat(auto-fit, minmax(${groupedNormalsBanner.length <= 4 ? '160px' : '140px'}, 1fr))` }">
                        <div v-for="item in groupedNormalsBanner" :key="item.module"
                            class="px-4 py-2 border-r border-gray-100 dark:border-gray-700/30 last:border-0 min-w-0"
                        >
                            <div class="flex items-center gap-2">
                                <span v-if="item.icon" class="text-base text-gray-400">{{ item.icon }}</span>
                                <span class="block text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest">
                                    {{ typeof item.title === 'object' && item.title?.key ? $t(item.title.key, item.title.params) : $t(item.title || '') }}
                                </span>
                            </div>
                            <div class="flex items-baseline gap-2 mt-1">
                                <span class="text-xl font-semibold text-gray-800 dark:text-slate-200">
                                    {{ item.value }}
                                </span>
                                <span v-if="item.growth" class="text-[10px] bg-green-500 text-white font-bold px-1.5 py-0.5 rounded">
                                    ↑ {{ typeof item.growth === 'object' && item.growth?.key ? $t(item.growth.key, item.growth.params) : $t(item.growth || '') }}
                                </span>
                            </div>
                            <span v-if="item.recent" class="text-[10px] text-gray-400 dark:text-slate-500 block mt-0.5">
                                {{ $t('dashboard.module.recent', { value: item.recent }) }}
                            </span>
                        </div>
                    </div>
                </div>

                <div v-if="sortedDetailedCards.length > 0" 
                    class="flex-1 grid grid-cols-1 md:grid-cols-2 gap-6 items-stretch min-h-[400px]"
                >
                    <div v-for="(module, index) in sortedDetailedCards" :key="module.id"
                        :class="[
                            'bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 sm:rounded-xl p-5 flex flex-col justify-between transition-all duration-300 w-full h-full box-border',
                            getCardGridClass(index)
                        ]"
                    >
                        <div class="flex items-center justify-between mb-4 flex-none">
                            <div class="flex items-center gap-2">
                                <span class="text-lg text-gray-400">{{ module.icon }}</span>
                                <h3 class="text-sm font-medium text-gray-900 dark:text-gray-200">
                                    {{ module.isExplodedBase ? $t('dashboard.module.detailed.view', { module: $t(module.module) }) : $t(module.module) }}
                                </h3>
                            </div>
                            
                            <div v-if="module.components?.length > 1" class="flex items-center gap-1.5 bg-gray-50 dark:bg-slate-900/60 p-1 rounded-md border border-gray-200/50 dark:border-gray-700/40">
                                <button @click="prevSlide(module.module, module.components.length)" class="p-1 hover:bg-gray-200 dark:hover:bg-gray-700 rounded text-gray-400">
                                    <ChevronLeftIcon class="w-4 h-4" />
                                </button>
                                <span class="text-[10px] text-gray-400 px-1 font-mono">
                                    {{ (activeSlides[module.module] || 0) + 1 }}/{{ module.components.length }}
                                </span>
                                <button @click="nextSlide(module.module, module.components.length)" class="p-1 hover:bg-gray-200 dark:hover:bg-gray-700 rounded text-gray-400">
                                    <ChevronRightIcon class="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <div class="flex-1 flex flex-col md:flex-row items-stretch justify-center gap-6 relative overflow-hidden w-full mb-auto">
                            
                            <div class="flex-1 w-full flex flex-col justify-center transition-all duration-200">
                                <div v-for="(component, idx) in module.components" :key="component.title"
                                    v-show="idx === (activeSlides[module.module] || 0)"
                                >
                                    <p class="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest mb-3">
                                        {{ typeof component.title === 'object' && component.title?.key ? $t(component.title.key, component.title.params) : $t(component.title || '') }}
                                    </p>
                                    
                                    <ChartRenderer 
                                        :type="component.type" :series="component.series" :labels="component.labels"
                                        :categories="component.categories"
                                        :title="typeof component.title === 'object' && component.title?.key ? $t(component.title.key, component.title.params) : $t(component.title || '')"
                                        :value="component.value"
                                        :recent="component.recent"
                                        :growth="typeof component.growth === 'object' && component.growth?.key ? $t(component.growth.key, component.growth.params) : $t(component.growth || '')"
                                        :icon="component.icon"
                                    />
                                </div>
                            </div>

                            <div v-if="isModuleExpanded(module, index)" 
                                class="w-full md:w-80 flex flex-col justify-between border-t md:border-t-0 md:border-l border-gray-100 dark:border-gray-800/60 pt-6 md:pt-0 md:pl-6 space-y-6 flex-none"
                            >
                                <div class="flex-1">
                                    <p class="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest mb-5">
                                        {{ $t('dashboard.module.summary') }}
                                    </p>
                                    
                                    <div class="space-y-4">
                                        <div class="flex items-center gap-4 bg-gray-50/60 dark:bg-slate-900/40 border border-gray-100 dark:border-gray-800 p-4 rounded-xl">
                                            <div class="p-3 bg-blue-50 dark:bg-blue-900/20 rounded-xl text-blue-500 shadow-sm">
                                                <UserGroupIcon class="w-6 h-6" />
                                            </div>
                                            <div>
                                                <span class="block text-xs font-medium text-gray-400 dark:text-slate-400">{{ $t('dashboard.module.total.accumulated') }}</span>
                                                <span class="text-2xl font-bold text-gray-800 dark:text-gray-100 mt-0.5 block">
                                                    {{ module.total_records ?? 10 }}
                                                </span>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-4 bg-gray-50/60 dark:bg-slate-900/40 border border-gray-100 dark:border-gray-800 p-4 rounded-xl">
                                            <div class="p-3 bg-green-50 dark:bg-green-900/20 rounded-xl text-green-500 shadow-sm">
                                                <CalendarDaysIcon class="w-6 h-6" />
                                            </div>
                                            <div>
                                                <span class="block text-xs font-medium text-gray-400 dark:text-slate-400">{{ $t('dashboard.module.recent.activity') }}</span>
                                                <span class="text-base font-semibold text-green-600 dark:text-green-400 mt-0.5 block">
                                                    {{ $t('dashboard.module.this.week', { count: module.recent_records ?? 10 }) }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-[11px] text-gray-400/80 dark:text-slate-500 font-medium bg-gray-50/30 dark:bg-slate-900/10 p-3 rounded-lg text-center border border-dashed border-gray-200/60 dark:border-gray-800/40 flex-none">
                                    {{ $t('dashboard.module.operating') }}
                                </div>
                            </div>
                        </div>

                        <div v-if="isModuleExpanded(module, index)" 
                            class="mt-6 pt-4 border-t border-gray-100 dark:border-gray-700/30 w-full block flex-none"
                        >
                            <p class="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-wider mb-3">
                                {{ $t('dashboard.module.registration.history') }}
                            </p>
                            <div class="w-full">
                                <ChartRenderer 
                                    type="line" 
                                    :title="$t(module.module)"
                                    :value="module.total_records ?? 10"
                                    :series="[{ name: $t('dashboard.module.registrations'), data: [2, 4, 3, 7, Number(module.total_records ?? 10)] }]" 
                                    :categories="[$t('dashboard.weekdays.mon'), $t('dashboard.weekdays.tue'), $t('dashboard.weekdays.wed'), $t('dashboard.weekdays.thu'), $t('dashboard.weekdays.fri')]"
                                    :labels="[$t('dashboard.weekdays.mon'), $t('dashboard.weekdays.tue'), $t('dashboard.weekdays.wed'), $t('dashboard.weekdays.thu'), $t('dashboard.weekdays.fri')]"
                                />
                            </div>
                        </div>

                        <div class="mt-4 pt-3 border-t border-gray-100 dark:border-gray-700/30 flex justify-between items-center text-[11px] text-gray-400 dark:text-slate-500 flex-none">
                            <span>{{ $t('dashboard.module.records.in.system') }}</span>
                            <span class="font-medium text-gray-700 dark:text-slate-300">{{ $t('dashboard.module.updated.now') }}</span>
                        </div>
                    </div>
                </div>

                <div v-if="compactModules.length > 0" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-6 pt-2 flex-none">
                    <div v-for="module in compactModules" :key="module.module"
                        class="bg-white dark:bg-[#1f2937]/40 border border-gray-200 dark:border-gray-700/50 sm:rounded-xl p-4 flex flex-col justify-between h-[110px] transition-all hover:border-gray-300 dark:hover:border-gray-600"
                    >
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="text-base text-gray-400">{{ module.icon }}</span>
                                <h3 class="text-xs font-medium text-gray-800 dark:text-slate-200">
                                    {{ $t(module.module) }}
                                </h3>
                            </div>
                            <span class="text-[9px] bg-gray-100 dark:bg-slate-800 text-gray-400 dark:text-slate-500 px-1.5 py-0.5 rounded uppercase tracking-wider font-semibold">
                                {{ $t('dashboard.module.compact.label') }}
                            </span>
                        </div>

                        <div class="flex items-baseline justify-between mt-auto">
                            <span class="text-[9px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest">{{ $t('dashboard.module.accumulated') }}</span>
                            <div class="text-right">
                                <span class="text-xl font-semibold text-gray-800 dark:text-slate-200">{{ module.total_records }}</span>
                                <span class="text-[10px] text-green-500 dark:text-green-400 ml-1.5 font-medium">+{{ module.recent_records }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>