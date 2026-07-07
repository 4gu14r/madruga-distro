<template>
    <div
        class="w-full overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700"
    >
        <table
            class="w-full min-w-[800px] table-fixed border-collapse text-left"
        >
            <thead
                class="bg-gray-200/100 text-xs font-bold uppercase tracking-widest text-gray-600 dark:bg-white/5 dark:text-gray-400"
            >
                <tr>
                    <slot name="head" />
                </tr>
            </thead>
            <tbody
                class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-800"
            >
                <slot name="body" />
            </tbody>
        </table>
    </div>
</template>
