<?php

namespace App\Services\ModuleGenerator\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class NavigationGenerator
{
    public function generate(string $modelName): void
    {
        $path = resource_path('js/navigation.ts');

        if (!File::exists($path)) return;

        $pluralSnake = Str::snake(Str::plural($modelName));
        $singularLower = Str::lower(Str::singular($modelName));

        $route = $pluralSnake . '.index';
        $label = $singularLower; 
        
        $permission = $singularLower . '.action.list'; 

        $content = File::get($path);

        if (str_contains($content, $route)) {
            return;
        }

        $newItem = "    { label: '{$label}.navigation', route: '{$route}', permission: '{$permission}' },\n";

        $content = preg_replace(
            '/(\];)/',
            "{$newItem}$1",
            $content
        );

        File::put($path, $content);
    }
}