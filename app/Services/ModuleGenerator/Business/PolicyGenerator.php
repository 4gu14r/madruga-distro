<?php

namespace App\Services\ModuleGenerator\Business;

use Illuminate\Support\Str;

class PolicyGenerator
{
    public function generate(string $modelName): void
    {
        $targetPath = base_path("app/Policies/{$modelName}Policy.php");

        $stubPath = base_path("stubs/policy.stub");

        if (!file_exists($stubPath)) {
            throw new \Exception("Stub file not found at: {$stubPath}");
        }

        $stubContent = file_get_contents($stubPath);

        $replacements = [
            '{{ namespace }}'         => 'App\Policies',
            '{{ namespacedModel }}'    => "App\Models\\{$modelName}",
            '{{ namespacedUserModel }}'=> 'App\Models\User',
            '{{ class }}'              => "{$modelName}Policy",
            '{{ user }}'               => 'User',
            '{{ model }}'              => $modelName,
            '{{ modelVariable }}'      => Str::camel($modelName),
            '{{ permissionPrefix }}'   => Str::snake($modelName),
        ];

        $processedContent = str_replace(
            array_keys($replacements),
            array_values($replacements),
            $stubContent
        );

        if (!is_dir(base_path('app/Policies'))) {
            mkdir(base_path('app/Policies'), 0755, true);
        }

        file_put_contents($targetPath, $processedContent);
    }
}