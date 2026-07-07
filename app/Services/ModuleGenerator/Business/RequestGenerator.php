<?php

namespace App\Services\ModuleGenerator\Business;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class RequestGenerator
{
    /**
     * list to keep track of Enums used in the fields,
     * so we can generate the appropriate "use" statements in the request classes.
     */
    private array $usedEnums = [];

    public function generate(string $modelName, array $fields): void
    {
        $this->usedEnums = [];
        
        $directory = app_path("Http/Requests/{$modelName}");
        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $rulesArr = [];
        $sanitizersArr = [];

        foreach ($fields as $field) {
            $rulesArr[] = $this->buildRule($field, $modelName);

            if ($sanitizer = $this->buildSanitizer($field)) {
                $sanitizersArr[] = $sanitizer;
            }
        }

        $rulesStr = implode(",\n" . str_repeat(' ', 12), $rulesArr);

        $enumImports = "";
        foreach (array_unique($this->usedEnums) as $enumClass) {
            $enumImports .= "use App\\Enums\\{$enumClass};\n";
        }

        $stub = File::get(base_path('stubs/request.stub'));

        $replacements = [
            '{{ namespace }}'    => "App\\Http\\Requests\\{$modelName}",
            '{{ extraImports }}' => $enumImports,
            '{{ rules }}'        => str_repeat(' ', 12) . $rulesStr,
            '{{ prepare }}'      => $this->generatePrepareMethod($sanitizersArr)
        ];

        $this->saveRequest($directory, $modelName, 'Store', $stub, $replacements);
        $this->saveRequest($directory, $modelName, 'Update', $stub, $replacements);
    }

    private function buildRule(array $field, string $modelName): string
    {
        $rules = [];

        if (!empty($field['is_nullable'])) {
            $rules[] = "'nullable'";
        } else {
            $rules[] = "'required'";
        }

        if (!empty($field['is_foreign']) && !empty($field['relation'])) {
            $table = Str::plural($field['relation']);
            $rules[] = "'exists:{$table},id'";
        } else {
            if (!empty($field['is_cpf'])) {
                $rules[] = "'digits:11'";
            } elseif (!empty($field['is_cnpj'])) {
                $rules[] = "'digits:14'";
            } elseif (!empty($field['is_phone'])) {
                $rules[] = "'digits:11'";
            } elseif (!empty($field['is_cep'])) {
                $rules[] = "'digits:8'";
            } else {
                $type = $field['type'];

                if ($type === 'enum') {
                    $enumClassName = $modelName . Str::studly($field['name']) . 'Enum';
                    $this->usedEnums[] = $enumClassName;
                    
                    $rules[] = "Rule::enum({$enumClassName}::class)";
                } else {
                    $rules[] = match ($type) {
                        'integer', 'bigInteger', 'decimal', 'float' => "'numeric'",
                        'boolean' => "'boolean'",
                        'date'    => "'date'",
                        default   => "'string'",
                    };
                }
            }
        }

        $rulesStr = implode(', ', $rules);
        return "'{$field['name']}' => [{$rulesStr}]";
    }

    private function generatePrepareMethod(array $sanitizers): string
    {
        if (empty($sanitizers)) {
            return "";
        }

        $prepareStub = File::get(base_path('stubs/request.prepare.stub'));
        $sanitizersList = implode(",\n" . str_repeat(' ', 12), $sanitizers);
        
        return str_replace(
            '{{ sanitizers }}', 
            str_repeat(' ', 12) . $sanitizersList, 
            $prepareStub
        );
    }

    private function buildSanitizer(array $field): ?string
    {
        $name = $field['name'];
        $specialFields = ['is_cpf', 'is_cnpj', 'is_phone', 'is_cep'];

        foreach ($specialFields as $key) {
            if (!empty($field[$key])) {
                return "'{$name}' => preg_replace('/[^0-9]/', '', (string) \$this->{$name})";
            }
        }

        return null;
    }

    private function saveRequest($dir, $model, $prefix, $stub, $replaces): void
    {
        $class = "{$prefix}{$model}Request";
        
        $allReplaces = array_merge($replaces, ['{{ class }}' => $class]);

        $content = str_replace(
            array_keys($allReplaces),
            array_values($allReplaces),
            $stub
        );

        File::put("{$dir}/{$class}.php", $content);
    }
}