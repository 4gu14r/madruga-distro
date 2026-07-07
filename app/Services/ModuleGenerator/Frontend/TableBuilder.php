<?php

namespace App\Services\ModuleGenerator\Frontend;

use Illuminate\Support\Str;

class TableBuilder
{
    public function __construct(
        protected string $thClass,
        protected string $tdClass
    ) {}

    public function build(array $fields, string $model): array
    {
        $headers = "";
        $cells = "";
        $module = Str::snake(Str::singular($model));

        $baseTh = "py-4 text-xs font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest cursor-pointer transition-all hover:text-black dark:hover:text-gray-200 border-b border-gray-100 dark:border-slate-800/50";
        $baseTd = "py-4 text-sm text-gray-700 dark:text-slate-300 border-b border-gray-50/50 dark:border-slate-800/30 relative";

        foreach ($fields as $field) {
            $name = $field['name'];
            if (!$field['show_in_index']) continue;

            $label = $field['label']; 

            $headers .= "<th class=\"{$baseTh} px-6 text-left\" @click.stop=\"toggleSort('{$name}')\">{{ __('{$label}') }}</th>";
            $cells .= "<td class=\"{$baseTd} px-6\">" . $this->renderCellValue($field, $module) . "</td>";
        }

        return [$headers, $cells];
    }

    private function renderCellValue(array $field, string $module): string
    {
        $name = $field['name'];

        if (data_get($field, 'is_foreign') && !empty($field['relation'])) {
            $relation = $field['relation'];
            $display = $field['relation_display_index'] ?? 'id';
            return "{{ item.{$relation}?.{$display} ?? item.{$name} }}";
        }

        if ($field['type'] === 'boolean') {
            return "{{ item.{$name} ? __('{$module}.state.yes') : __('{$module}.state.no') }}";
        }
        if ($field['type'] === 'enum') {
            return "{{ __('{$module}.enums.' + item.{$name}) }}";
        }

$hasMask = $field['is_currency'] || $field['is_cpf'] || $field['is_cnpj'] || $field['is_phone'] || in_array($field['type'], ['date', 'datetime', 'timestamp']);

    if ($hasMask) {
        return "{{ item.{$name}_formatted }}";
    }

        return "{{ item.{$name} }}";
    }
}
