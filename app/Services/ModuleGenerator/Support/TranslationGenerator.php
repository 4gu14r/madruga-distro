<?php

namespace App\Services\ModuleGenerator\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class TranslationGenerator
{
    public function generate(string $model, array $fields): void
    {
        $module = Str::snake(Str::singular($model));

        $pluralLabel = Str::title(Str::plural($model));
        $singularLabel = Str::title($model);

        $data = [
            "{$module}.title" => $singularLabel,
            "{$module}.navigation" => $pluralLabel,
            "{$module}.list.title" => "{$pluralLabel} List",

            // Action
            "{$module}.action.list" => "List {$pluralLabel}",
            "{$module}.action.create" => "New {$singularLabel}",
            "{$module}.action.edit" => "Edit {$singularLabel}",
            "{$module}.action.save" => "Save Record",
            "{$module}.action.update" => "Update Data",
            "{$module}.action.cancel" => "Cancel",
            "{$module}.action.processing" => "Processing...",
            "{$module}.action.delete" => "Delete {$singularLabel}",
            "{$module}.action.delete.selected" => "Delete Selected",
            "{$module}.action.delete.record" => "Delete Record",

            // Mensagens
            "{$module}.message.create.success" => "{$singularLabel} created successfully.",
            "{$module}.message.update.success" => "{$singularLabel} updated successfully.",
            "{$module}.message.delete.success" => "{$singularLabel} deleted successfully.",
            "{$module}.message.bulk.delete.success" => "Selected items deleted successfully.",
            "{$module}.message.delete.confirm" => "Are you sure you want to delete the selected items?",
            "{$module}.message.delete.confirm.single" => "Are you sure you want to delete this record?",

            // Fields Base
            "{$module}.search.placeholder" => "Search in",
            "{$module}.field.id" => "ID",
            "{$module}.field.created.at" => "Created At",
            "{$module}.field.updated.at" => "Updated At",
            "{$module}.state.yes" => "Yes",
            "{$module}.state.no" => "No",

            // Permissions
            "permissions.categories.{$module}" => "{$singularLabel} Permissions",
        ];

        foreach ($fields as $field) {
            $name = $field['name'];
            $type = $field['type'];
            
            if (in_array($name, ['id', 'created_at', 'updated_at'])) continue;

            $fieldName = strtolower(str_replace('_', '.', $name));
            $dottedKey = "{$module}.field.{$fieldName}";

            $labelValue = $field['label'] ?? '';

            if (str_contains($labelValue, "{$module}.field.")) {
                $cleanLabel = str_replace("{$module}.field.", '', $labelValue);
                
                if (str_ends_with($cleanLabel, '.id')) {
                    $cleanLabel = str_replace('.id', '', $cleanLabel);
                }
                
                $data[$dottedKey] = Str::title(str_replace('.', ' ', $cleanLabel));
            } else {
                $data[$dottedKey] = $labelValue ?: Str::title(str_replace('_', ' ', $name));
            }

            if ($type === 'enum') {
                $rawOptions = $field['options'] ?? $field['relation'] ?? '';
                $options = is_array($rawOptions) ? $rawOptions : explode(',', $rawOptions);

                foreach ($options as $option) {
                    $option = trim($option);
                    if (empty($option)) continue;

                    $optionKey = "{$module}.enums.{$option}";
                    $data[$optionKey] = Str::title(str_replace('_', ' ', $option));
                }
            }
        }

        $path = lang_path("en/{$module}.json");
        File::ensureDirectoryExists(dirname($path));

        File::put($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}
