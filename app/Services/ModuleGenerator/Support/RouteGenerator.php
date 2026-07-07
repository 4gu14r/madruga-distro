<?php

namespace App\Services\ModuleGenerator\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class RouteGenerator
{
    public function generate(string $modelName): void
    {
        $pluralKebab = Str::kebab(Str::plural($modelName));
        $pluralSnake = Str::snake(Str::plural($modelName));

        $stub = File::get(base_path('stubs/routes.module.stub'));

        $content = str_replace(
            ['{{ model }}', '{{ prefix }}', '{{ routeName }}'],
            [$modelName, $pluralKebab, $pluralSnake],
            $stub
        );

        $directory = base_path('routes/modules');

        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        File::put("{$directory}/{$pluralKebab}.php", $content);
    }
}