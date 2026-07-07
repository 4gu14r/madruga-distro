<?php

namespace App\Services\ModuleGenerator\Database;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class FactoryGenerator
{
    public function generate(string $modelName, array $fields): void
    {
        $path = database_path("factories/{$modelName}Factory.php");

        if (!File::exists($path)) return;

        $factoryFields = "";

        foreach ($fields as $field) {
            $name   = $field['name'];
            $type   = $field['type'];
            $format = $field['format'] ?? '';

           if (Str::endsWith($name, '_id')) {
                $relatedModel = Str::studly(Str::beforeLast($name, '_id'));
                $modelClass = "\\App\\Models\\{$relatedModel}";
                $faker = "{$modelClass}::inRandomOrder()->first()?->id ?? {$modelClass}::factory()";

            } elseif ($format === 'cpf') {
                $faker = "fake()->numerify('###########')";

            } elseif ($format === 'cnpj') {
                $faker = "fake()->numerify('##############')";

            } elseif ($format === 'phone') {
                $faker = "fake()->numerify('###########')";

            } elseif ($format === 'cep') {
                $faker = "fake()->numerify('########')";

            } elseif ($format === 'currency') {
                $faker = "fake()->randomFloat(2, 10, 1000)";

            } elseif ($type === 'enum') {
                $enumClass = "\\App\\Enums\\{$modelName}" . Str::studly($name) . "Enum";

                $faker = "fake()->randomElement({$enumClass}::cases())->value";

            } else {
                $faker = match ($type) {
                    'integer', 'biginteger' => "fake()->randomNumber(2)",
                    'decimal', 'float'      => "fake()->randomFloat(2, 10, 1000)",
                    'boolean'               => "fake()->boolean()",
                    'date'                  => "fake()->date()",
                    'datetime', 'timestamp' => "fake()->dateTime()",
                    'json'                  => "json_encode(['value' => fake()->word()])",
                    'text'                  => "fake()->paragraph()",
                    'email'                 => "fake()->unique()->safeEmail()",
                    default                 => "fake()->word()",
                };
            }

            $factoryFields .= "            '{$name}' => {$faker},\n";
        }

        $content = File::get($path);

        $content = preg_replace(
            '/return\s*\[\s*(\/\/)?\s*\];/',
            "return [\n{$factoryFields}        ];",
            $content
        );

        File::put($path, $content);
    }
}