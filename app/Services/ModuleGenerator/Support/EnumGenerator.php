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

        // Define o caminho correto da pasta e do arquivo
        $directory = app_path("Enums");
        $path = "{$directory}/{$enumName}.php";

        // Garante que a pasta app/Enums exista antes de criar o arquivo
        File::ensureDirectoryExists($directory);

        // Verifica se o seu Stub customizado existe
        $stubPath = base_path('stubs/enum.stub');
        if (!File::exists($stubPath)) {
            throw new \Exception("Stub file not found at: {$stubPath}");
        }

        // Lê o conteúdo do seu stub limpo
        $stub = File::get($stubPath);

        // Processa as opções do enum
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

        // Substitui perfeitamente as tags do SEU stub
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

        $command->info("Enum [{$enumName}] criado com sucesso!");
    }
}