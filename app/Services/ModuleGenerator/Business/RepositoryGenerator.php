<?php

namespace App\Services\ModuleGenerator\Business;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class RepositoryGenerator
{
    public function generate(string $modelName, array $fields): void
    {
        $dir = app_path("Repositories");

        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $path = "{$dir}/{$modelName}Repository.php";
        $hasUserId = collect($fields)->contains('name', 'user_id');
        $relationColumns = collect($fields)->whereNotNull('relation')->pluck('name')->toArray();

        $replace = [
            '{{ model }}' => $modelName,
            '{{ class }}' => "{$modelName}Repository",
            '{{ queryBase }}' => $hasUserId
                ? "\$this->model->where('user_id', auth()->id())->with(\$relations)"
                : "\$this->model->query()->with(\$relations)",
            '{{ findBase }}' => $hasUserId
                ? "\$this->model->where('user_id', auth()->id())->with(\$relations)->findOrFail(\$id)"
                : "\$this->model->with(\$relations)->findOrFail(\$id)",
            '{{ bulkDeleteBase }}' => $hasUserId
                ? "\$this->model->where('user_id', auth()->id())->whereIn('id', \$ids)->delete()"
                : "\$this->model->whereIn('id', \$ids)->delete()",
            '{{ searchableColumns }}' => $this->buildSearchableColumns($fields),
            '{{ filterIgnoreColumns }}' => "['" . implode("', '", $relationColumns) . "']",
            '{{ formatters }}' => $this->generateFormatters($fields),
        ];

        $stub = File::get(base_path('stubs/repository.stub'));
        $content = str_replace(array_keys($replace), array_values($replace), $stub);

        File::put($path, $content);
    }

    /**
     * Generate field formatters (Document, Phone, Currency, Date)
     */
    private function generateFormatters(array $fields): string
    {
        $formatters = "";

        foreach ($fields as $field) {
            $name = $field['name'];
            $format = data_get($field, 'format');

            // Currency (R$ 1.234,56)
            if (data_get($field, 'is_currency') === true) {
                $formatters .= "\$item->{$name}_formatted = (new \NumberFormatter(app()->getLocale(), \NumberFormatter::CURRENCY))->format(\$item->{$name});\n";
            }

            // CPF (###.###.###-##)
            if (data_get($field, 'is_cpf')) {
                $formatters .= "\$item->{$name}_formatted = preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', \$item->{$name});\n";
            }

            // CNPJ (##.###.###/####-##)
            if (data_get($field, 'is_cnpj')) {
                $formatters .= "\$item->{$name}_formatted = preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', \$item->{$name});\n";
            }

            // Phone ( (##) #####-#### ou (##) ####-#### )
            if (data_get($field, 'is_phone')) {
                $formatters .= "\$item->{$name}_formatted = (strlen(\$item->{$name}) === 11) 
                ? preg_replace('/(\d{2})(\d{5})(\d{4})/', '($1) $2-$3', \$item->{$name})
                : preg_replace('/(\d{2})(\d{4})(\d{4})/', '($1) $2-$3', \$item->{$name});\n";
            }

            // Date (DD/MM/YYYY)
            if ($field['type'] === 'date') {
                $formatters .= "\$item->{$name}_formatted = \$item->{$name} ? \$item->{$name}->isoFormat('L') : '-';\n";
            }
        }

        // Timestamps
        $formatters .= "\$item->created_at_formatted = \$item->created_at ? \$item->created_at->isoFormat('L LT') : '-';\n";
        $formatters .= "\$item->updated_at_formatted = \$item->updated_at ? \$item->updated_at->isoFormat('L LT') : '-';";

        return $formatters;
    }

    private function buildSearchableColumns(array $fields): string
    {
        $columns = collect($fields)->mapWithKeys(function ($field) {
            if (!empty($field['relation']) && !empty($field['relation_display'])) {
                return [$field['name'] => "{$field['relation']}.{$field['relation_display']}"];
            }
            return [$field['name'] => $field['name']];
        })->prepend('id', 'id');

        return var_export($columns->toArray(), true);
    }
}
