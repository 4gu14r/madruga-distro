<script setup lang="ts">
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { ChevronLeftIcon, ChevronRightIcon } from '@heroicons/vue/20/solid';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Props {
    meta: {
        current_page: number;
        last_page: number;
        from?: number;
        to?: number;
        total?: number;
        links: Array<{
            url: string | null;
            label: string;
            active: boolean;
        }>;
    };
}

const props = defineProps<Props>();

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
    isTag?: boolean;
};

const displayedLinks = computed<PaginationLink[]>(() => {
    const current = props.meta.current_page;
    const last = props.meta.last_page;
    const allLinks = props.meta.links;

    if (last <= 5) {
        return allLinks.map((link) => ({ ...link }));
    }

    const result: PaginationLink[] = [];

    result.push(allLinks[0]);

    const firstPage = allLinks.find((l) => l.label === '1');
    if (firstPage) {
        result.push({
            ...firstPage,
            label: current === 1 ? '1' : 'global.pagination.start',
            isTag: current !== 1,
        });
    }

    let n1, n2, n3;
    if (current <= 3) {
        [n1, n2, n3] = [2, 3, 4];
    } else if (current >= last - 2) {
        [n1, n2, n3] = [last - 3, last - 2, last - 1];
    } else {
        [n1, n2, n3] = [current - 1, current, current + 1];
    }

    [n1, n2, n3].forEach((num) => {
        const found = allLinks.find((l) => l.label === String(num));
        if (found) result.push(found);
    });

    const lastPage = allLinks.find((l) => l.label === String(last));
    if (lastPage) {
        result.push({
            ...lastPage,
            label: current === last ? String(last) : 'global.pagination.end',
            isTag: current !== last,
        });
    }

    result.push(allLinks[allLinks.length - 1]);

    return result;
});
</script>

<template>
    <div
        class="mt-4 flex items-center justify-between border-t border-gray-200 px-4 py-3 sm:px-6 dark:border-white/10"
    >
        <div class="flex flex-1 items-center justify-between gap-2 sm:hidden">
            <Link
                :href="meta.links[0].url || '#'"
                :class="{ 'pointer-events-none': !meta.links[0].url }"
            >
                <button
                    type="button"
                    class="inline-flex size-10 items-center justify-center rounded-lg border border-gray-300 bg-white text-gray-500 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800/50 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white"
                    :class="{ 'opacity-30': !meta.links[0].url }"
                >
                    <ChevronLeftIcon class="size-5" />
                </button>
            </Link>

            <div class="min-w-0 flex-1 text-center">
                <p
                    class="truncate text-[11px] font-medium uppercase tracking-[0.15em] text-gray-500 dark:text-gray-400"
                >
                    {{ meta.current_page }} / {{ meta.last_page }}
                </p>
            </div>

            <Link
                :href="meta.links[meta.links.length - 1].url || '#'"
                :class="{
                    'pointer-events-none':
                        !meta.links[meta.links.length - 1].url,
                }"
            >
                <button
                    type="button"
                    class="inline-flex size-10 items-center justify-center rounded-lg border border-gray-300 bg-white text-gray-500 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800/50 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white"
                    :class="{
                        'opacity-30': !meta.links[meta.links.length - 1].url,
                    }"
                >
                    <ChevronRightIcon class="size-5" />
                </button>
            </Link>
        </div>

        <div
            class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between"
        >
            <div>
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    {{ $t('global.pagination.showing') }}
                    <span class="font-semibold text-gray-900 dark:text-white">{{
                        meta.from
                    }}</span>
                    {{ $t('global.pagination.to') }}
                    <span class="font-semibold text-gray-900 dark:text-white">{{
                        meta.to
                    }}</span>
                    {{ $t('global.pagination.of') }}
                    <span class="font-semibold text-gray-900 dark:text-white">{{
                        meta.total
                    }}</span>
                </p>
            </div>

            <nav
                class="isolate inline-flex -space-x-px rounded-md border border-gray-300 shadow-sm dark:border-gray-700"
            >
                <template v-for="(link, key) in displayedLinks" :key="key">
                    <Link
                        :href="link.url || '#'"
                        :class="{ 'pointer-events-none': !link.url }"
                    >
                        <PrimaryButton
                            :disabled="!link.url"
                            class="!inline-flex h-10 min-w-[44px] !items-center !justify-center !rounded-none border-r border-gray-300 !px-4 !py-2 !text-sm !font-semibold !shadow-none !ring-0 !transition-all last:border-r-0 dark:border-gray-700"
                            :class="[
                                link.active
                                    ? '!bg-indigo-600 !text-white opacity-100'
                                    : '!bg-transparent !text-gray-600 hover:!bg-gray-50 dark:!text-gray-300 dark:hover:!bg-white/5',
                                !link.url ? 'opacity-30' : '',
                                key === 0 ? '!rounded-l-md' : '',
                                key === displayedLinks.length - 1
                                    ? '!rounded-r-md'
                                    : '',
                            ]"
                        >
                            <ChevronLeftIcon v-if="key === 0" class="size-5" />
                            <ChevronRightIcon
                                v-else-if="key === displayedLinks.length - 1"
                                class="size-5"
                            />

                            <span
                                v-else
                                :class="{
                                    'text-[10px] uppercase tracking-widest':
                                        link.isTag,
                                }"
                            >
                                {{ link.isTag ? $t(link.label) : link.label }}
                            </span>
                        </PrimaryButton>
                    </Link>
                </template>
            </nav>
        </div>
    </div>
</template>
