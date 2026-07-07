<?php

namespace App\Services\ModuleGenerator\Support;

use Illuminate\Support\Facades\File;

class SchemaGenerator
{
    public function generate(string $modelName, array $fields): void
    {
        $directory = app_path("Schemas");
        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $path = "{$directory}/{$modelName}Schema.php";
    
        $moduleKey = strtolower($modelName);

        $startFields = [
            new FieldDefinition(
                name: 'id', 
                type: 'integer', 
                label: "{$moduleKey}.field.id",
                show_in_index: false, 
                show_in_form: false, 
                show_in_filter: false,
                show_in_search: false
            ),
        ];

        $endFields = [
            new FieldDefinition(
                name: 'created_at', 
                type: 'datetime', 
                label: "{$moduleKey}.field.created.at",
                show_in_index: true,
                show_in_form: false
            ),
            new FieldDefinition(
                name: 'updated_at', 
                type: 'datetime', 
                label: "{$moduleKey}.field.updated.at",
                show_in_index: true,
                show_in_form: false
            ),
        ];

        $allFields = collect($startFields)->concat($fields)->concat($endFields);

        $fieldsCode = $allFields->map(function (FieldDefinition $field) {
            $data = array_filter($field->toArray(), fn($v) => !is_null($v));

            $export = var_export($data, true);
            $export = str_replace(['array (', ')', '=> \NULL'], ['[', ']', '=> null'], $export);

            return "            FieldDefinition::make($export),";
        })->implode("\n");

        $stub = File::get(base_path('stubs/schema.stub'));

        $content = str_replace(
            ['{{ class }}', '{{ fieldsList }}'],
            ["{$modelName}Schema", $fieldsCode],
            $stub
        );

        File::put($path, $content);
    }
}