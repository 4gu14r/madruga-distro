<?php

namespace App\Services\ModuleGenerator\Database;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MigrationGenerator
{
    public function generate(string $modelName, array $fields): void
    {
        $table = Str::snake(Str::pluralStudly($modelName));

        $migrationPath = collect(File::files(database_path('migrations')))
            ->filter(fn($file) => str_contains($file->getFilename(), "create_{$table}_table"))
            ->sortByDesc(fn($file) => $file->getCTime())
            ->first();

        if (!$migrationPath) return;

        $content = File::get($migrationPath->getPathname());

        if (str_contains($content, '$table->softDeletes();')) {
            return;
        }

        $columns = "";

        foreach ($fields as $field) {
            $name     = $field['name'];
            $type     = $field['type'];
            $nullable = $field['is_nullable'] ?? false;

            // FOREIGN KEY
            if (Str::endsWith($name, '_id')) {
                $relatedTable = Str::plural(Str::beforeLast($name, '_id'));

                $columns .= "\$table->foreignId('{$name}')";

                if ($nullable) {
                    $columns .= "->nullable()";
                }

                $columns .= "->constrained('{$relatedTable}')";

                if ($nullable) {
                    $columns .= "->nullOnDelete()";
                } else {
                    $columns .= "->cascadeOnDelete()";
                }

                $columns .= ";\n";
                continue;
            }

            // ENUM
            if ($type === 'enum') {
                $options = $field['options'] ?? [];

                if (is_string($options)) {
                    $options = array_map('trim', explode(',', $options));
                }

                $options = array_filter($options, fn($v) => $v !== '');

                if (empty($options)) {
                    $columns .= "\$table->string('{$name}')";
                    if ($nullable) $columns .= "->nullable()";
                    $columns .= ";\n";
                    continue;
                }

                $optionsPhp = "['" . implode("', '", $options) . "']";
                $default = $options[0];

                $columns .= "\$table->enum('{$name}', {$optionsPhp})->default('{$default}')";
                if ($nullable) $columns .= "->nullable()";
                $columns .= ";\n";

                continue;
            }

            // BOOLEAN
            if ($type === 'boolean') {
                $columns .= "\$table->boolean('{$name}')->default(false)";
                if ($nullable) $columns .= "->nullable()";
                $columns .= ";\n";
                continue;
            }

            // DECIMAL
            if ($type === 'decimal') {
                $columns .= "\$table->decimal('{$name}', 10, 2)";
                if ($nullable) $columns .= "->nullable()";
                $columns .= ";\n";
                continue;
            }

            // DEFAULT TYPES
            $columns .= "\$table->{$type}('{$name}')";
            if ($nullable) $columns .= "->nullable()";
            $columns .= ";\n";
        }

        $columns .= "\$table->softDeletes();\n";

        if (str_contains($content, '$table->id();')) {
            $content = str_replace(
                '$table->id();',
                "\$table->id();\n{$columns}",
                $content
            );
        }

        File::put($migrationPath->getPathname(), $content);
    }
}
