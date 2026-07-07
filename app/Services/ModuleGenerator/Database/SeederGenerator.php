<?php

namespace App\Services\ModuleGenerator\Database;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class SeederGenerator
{
    public function generate(string $modelName, array $fields): void
    {
        $path = database_path("seeders/{$modelName}Seeder.php");
        $stubPath = base_path('stubs/seeder.stub');

        if (!File::exists($stubPath)) {
            throw new \Exception("Stub file not found at: {$stubPath}");
        }

        $factoryCall = "{$modelName}::factory(10)->create()";
        if (collect($fields)->contains('name', 'user_id')) {
            $factoryCall = "{$modelName}::factory(10)->create(['user_id' => 1])";
        }

        $replace = [
            '{{ namespace }}'        => 'Database\Seeders',
            '{{ class }}'            => "{$modelName}Seeder",
            '{{ namespacedModel }}'  => "App\\Models\\{$modelName}",
            '{{ permissionPrefix }}' => Str::snake($modelName),
            '{{ factoryCall }}'      => $factoryCall,
        ];

        $stub = File::get($stubPath);
        $content = str_replace(array_keys($replace), array_values($replace), $stub);

        File::put($path, $content);
    }
}