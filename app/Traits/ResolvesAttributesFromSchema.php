<?php

namespace App\Traits;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\App;

trait ResolvesAttributesFromSchema
{
    public function attributes(): array
    {
        $className = class_basename($this);
        $modelName = str_replace(['Store', 'Update', 'Request'], '', $className);
        $moduleKey = Str::snake($modelName);

        $locale = App::getLocale();
        $jsonPath = lang_path("{$locale}/{$moduleKey}.json");

        if (file_exists($jsonPath)) {
            $jsonContent = json_decode(file_get_contents($jsonPath), true);
            
            if (is_array($jsonContent)) {
                App::make('translator')->addLines($jsonContent, $locale);
            }
        }

        $schemaClass = "App\\Schemas\\{$modelName}Schema";

        if (class_exists($schemaClass) && method_exists($schemaClass, 'fields')) {
            $attributes = [];
            
            foreach ($schemaClass::fields() as $field) {
                $attributes[$field->name] = __($field->label);
            }

            return $attributes;
        }

        return [];
    }
}