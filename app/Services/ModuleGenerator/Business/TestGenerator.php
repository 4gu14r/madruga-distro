<?php

namespace App\Services\ModuleGenerator\Business;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class TestGenerator
{
    public function generate(string $modelName, array $fields): void
    {
        $routeName = Str::snake(Str::plural($modelName));
        $table = Str::snake(Str::plural($modelName));
        $path = base_path("tests/Feature/{$modelName}Test.php");

        $payload = "";
        $updatePayload = "";
        $firstField = collect($fields)->firstWhere('name', '!=', 'user_id')['name'] ?? 'id';

        foreach ($fields as $field) {
            if (in_array($field['name'], ['user_id', 'userId'])) continue;

            $name = $field['name'];
            $type = $field['type'];
            $extra = $field['relation'] ?? '';

            $enumOptions = ($type === 'enum') ? explode(',', $extra) : [];

            if ($type === 'enum' && !empty($enumOptions)) {
                $val = "'" . trim($enumOptions[0]) . "'";
                $upVal = isset($enumOptions[1]) ? "'" . trim($enumOptions[1]) . "'" : $val;
            } else {
                $val = match ($type) {
                    'integer', 'bigInteger' => "10",
                    'decimal', 'float'      => "99.99",
                    'boolean'               => "true",
                    'date'                  => "now()->format('Y-m-d')",
                    default                 => "'Test Value'",
                };

                $upVal = match ($type) {
                    'integer', 'bigInteger' => "20",
                    'decimal', 'float'      => "150.50",
                    'boolean'               => "false",
                    'date'                  => "now()->addDay()->format('Y-m-d')",
                    default                 => "'Updated Value'",
                };
            }

            $payload .= "'{$name}' => {$val},\n";
            $updatePayload .= "'{$name}' => {$upVal},\n";
        }

        $template = File::get(base_path('stubs/test.feature.stub'));

        $content = str_replace(
            ['{{ model }}', '{{ routeName }}', '{{ table }}', '{{ firstField }}', '{{ payload }}', '{{ updatePayload }}'],
            [
                $modelName,
                $routeName,
                $table,
                $firstField,
                rtrim($payload),
                rtrim($updatePayload)
            ],
            $template
        );

        File::put($path, $content);
    }
}