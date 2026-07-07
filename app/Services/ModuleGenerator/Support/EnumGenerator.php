<?php

namespace App\Services\ModuleGenerator\Support;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class EnumGenerator
{
    public function generate(string $modelName, array $field, Command $command): void
    {
        $fieldName = Str::studly($field['name']);
        $enumName = $modelName . $fieldName . 'Enum';
        $translationPrefix = Str::snake(Str::singular($modelName));

        $command->call('make:enum', [
            'name' => $enumName,
        ]);

        $path = app_path("Enums/{$enumName}.php");

        if (!File::exists($path)) {
            return;
        }

        $rawOptions = $field['options'] ?? $field['relation'] ?? '';
        $options = is_array($rawOptions) 
            ? $rawOptions 
            : explode(str_contains($rawOptions, '|') ? '|' : ',', $rawOptions);

        $casesContent = "";
        foreach ($options as $option) {
            $option = trim($option);
            if (empty($option)) continue;

            $caseName = strtoupper(Str::snake($option));
            $casesContent .= "    case {$caseName} = '{$option}';\n";
        }

        $stubPath = base_path('stubs/enum.stub');
        
        if (!File::exists($stubPath)) {
            throw new \Exception("Stub file not found at: {$stubPath}");
        }

        $stub = File::get($stubPath);

        $content = str_replace(
            [
                '{{ namespace }}',
                '{{ class }}',
                '{{ translationPrefix }}',
                '{{ cases }}'
            ],
            [
                'App\Enums',
                $enumName,
                $translationPrefix,
                $casesContent
            ],
            $stub
        );

        File::put($path, $content);
    }
}