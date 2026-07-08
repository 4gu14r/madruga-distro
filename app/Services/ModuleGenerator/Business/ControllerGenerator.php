<?php

namespace App\Services\ModuleGenerator\Business;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ControllerGenerator
{
    public function generate(string $modelName, array $fields): void
    {
        $path = app_path("Http/Controllers/{$modelName}Controller.php");
        $folder = Str::plural($modelName);

        $relations = collect($fields)
            ->filter(fn($f) => !empty($f->relation) && $f->is_foreign && $f->relation !== 'null' && !str_contains((string)$f->relation, ','))
            ->pluck('relation')
            ->unique()
            ->toArray();

        $withRelations = count($relations) > 0 ? "['" . implode("', '", $relations) . "']" : "[]";

        $searchableColumns = collect($fields)->mapWithKeys(function ($field) {
            $displayField = data_get($field, 'relation_display_index') ?? data_get($field, 'relation_display_form');

            if (!empty($field->relation) && !empty($displayField)) {
                return [$field->name => "{$field->relation}.{$displayField}"];
            }

            return [$field->name => $field->name];
        });

        if (! $searchableColumns->has('id')) {
            $searchableColumns->prepend('id', 'id');
        }

        $searchableColumns = $searchableColumns->toArray();

        $relationDataLines = [];
        $enumOptionsLines = [];

        foreach ($fields as $field) {
            if (!empty($field->is_foreign) && !empty($field->relation) && !str_contains((string)$field->relation, ',') && empty($field->is_lookup)) {
                $relatedModel = Str::studly($field->relation);
                $relationKey = Str::plural($field->relation);
                $relationDataLines[] = "'{$relationKey}' => \\App\\Models\\{$relatedModel}::all(),";
            }

            if (isset($field->type) && $field->type === 'enum') {
                $enumClass = "{$modelName}" . Str::studly($field->name) . "Enum";
                $enumOptionsLines[] = "'{$field->name}' => \\App\\Enums\\{$enumClass}::options(),";
            }
        }

        $enumMethods = "";
        $enumInjection = "";
        if (count($enumOptionsLines) > 0) {
            $enumMethods = "\n    private function getModuleEnums(): array\n    {\n        return [\n            " . implode("\n            ", $enumOptionsLines) . "\n        ];\n    }\n";
            $enumInjection = ",\n            'enums' => \$this->getModuleEnums()";
        }

        $formDataInjected = count($relationDataLines) > 0
            ? ",\n            " . implode("\n            ", $relationDataLines)
            : "";

        $replace = [
            '{{ namespace }}'          => 'App\Http\Controllers',
            '{{ class }}'              => "{$modelName}Controller",
            '{{ model }}'              => $modelName,
            '{{ modelVariable }}'      => Str::camel($modelName),
            '{{ folder }}'             => $folder,
            '{{ routeName }}'          => Str::snake($folder),
            '{{ moduleKey }}'          => Str::snake(Str::singular($modelName)),
            '{{ namespacedModel }}'    => "App\\Models\\{$modelName}",
            '{{ namespacedSchema }}'   => "App\\Schemas\\{$modelName}Schema",
            '{{ rootNamespace }}'      => app()->getNamespace(),
            '{{ storeRequestClass }}'  => "Store{$modelName}Request",
            '{{ updateRequestClass }}' => "Update{$modelName}Request",
            '{{ withRelations }}'      => $withRelations,
            '{{ searchableColumns }}'  => $this->formatSearchableColumns($searchableColumns),
            '{{ formDataInjected }}'   => $formDataInjected,
            '{{ enumMethods }}'        => $enumMethods,
            '{{ enumInjection }}'      => $enumInjection,
        ];

        $stub = File::get(base_path('stubs/controller.model.stub'));
        $content = str_replace(array_keys($replace), array_values($replace), $stub);

        $content = preg_replace("/\n\s*\n\s*\n/", "\n\n", $content);

        File::put($path, $content);
    }
    private function guessDisplayColumn(string $relatedModel, array $allFields): string
    {
        $className = "\\App\\Models\\{$relatedModel}";
        
        if (class_exists($className)) {
            try {
                $modelInstance = new $className;
                
                if (method_exists($modelInstance, 'getConnection')) {
                    $schema = $modelInstance->getConnection()->getSchemaBuilder();
                    $columns = $schema->getColumnListing($modelInstance->getTable());
                    
                    $priorities = ['name', 'model', 'title', 'brand', 'label', 'code', 'plate'];
                    foreach ($priorities as $priority) {
                        if (in_array($priority, $columns)) {
                            return $priority;
                        }
                    }
                    
                    foreach ($columns as $column) {
                        if (!in_array($column, ['id', 'created_at', 'updated_at', 'deleted_at', 'password'])) {
                            return $column;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return 'id';
    }

    private function formatSearchableColumns(array $columns): string
    {
        $export = var_export($columns, true);
        $export = str_replace(['array (', ')'], ['[', ']'], $export);
        return $export;
    }
}