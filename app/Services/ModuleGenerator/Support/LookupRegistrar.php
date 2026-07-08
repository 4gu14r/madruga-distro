<?php

namespace App\Services\ModuleGenerator\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Handles everything specific to "lookup" modules (auxiliary/foreign tables
 * that only exist to be selected from another module's form — e.g. Category,
 * Brand, Status...). Created via: php artisan make:module Category --lookup
 */
class LookupRegistrar
{
    /**
     * Adds/updates the module entry inside config/lookups.php.
     */
    public function register(string $modelName, array $fields): void
    {
        $key = Str::snake(Str::singular($modelName));
        $displayField = $this->guessDisplayField($fields);

        $configPath = config_path('lookups.php');

        if (!File::exists($configPath)) {
            File::put($configPath, "<?php\n\nreturn [\n\n];\n");
        }

        $entries = require $configPath;
        if (!is_array($entries)) {
            $entries = [];
        }

        $entries[$key] = [
            'model'   => "\\App\\Models\\{$modelName}::class",
            'table'   => Str::snake(Str::plural($modelName)),
            'display' => $displayField,
            'label'   => $key,
        ];

        $this->writeConfig($configPath, $entries);
    }

    /**
     * The first field that looks like a "name"/display column, falling back
     * to the first field defined, and finally to 'name'.
     */
    private function guessDisplayField(array $fields): string
    {
        $priorities = ['name', 'title', 'label', 'description'];

        foreach ($priorities as $priority) {
            foreach ($fields as $field) {
                if (($field->name ?? null) === $priority) {
                    return $priority;
                }
            }
        }

        return $fields[0]->name ?? 'name';
    }

    private function writeConfig(string $path, array $entries): void
    {
        $export = "<?php\n\n/**\n * Registry of \"lookup\" modules (auxiliary/foreign tables).\n *\n * Written automatically by `php artisan make:module {Name} --lookup`.\n * Each entry powers the generic /lookups/{key} endpoint used by the\n * <SelectCreatable> form field (search + create + delete inline).\n */\n\nreturn [\n";

        foreach ($entries as $key => $entry) {
            $export .= "    '{$key}' => [\n";
            $export .= "        'model'   => {$entry['model']},\n";
            $export .= "        'table'   => '{$entry['table']}',\n";
            $export .= "        'display' => '{$entry['display']}',\n";
            $export .= "        'label'   => '{$entry['label']}',\n";
            $export .= "    ],\n\n";
        }

        $export .= "];\n";

        File::put($path, $export);
    }

    /**
     * Creates the shared LookupController and the routes/lookups.php file the
     * first time a lookup module is generated. Safe to call every time — it
     * no-ops if the files already exist.
     */
    public function ensureInfrastructure(): void
    {
        $this->ensureController();
        $this->ensureRoutes();
        $this->ensureRoutesAreLoaded();
    }

    private function ensureController(): void
    {
        $path = app_path('Http/Controllers/Api/LookupController.php');

        if (File::exists($path)) {
            return;
        }

        if (!File::isDirectory(dirname($path))) {
            File::makeDirectory(dirname($path), 0755, true);
        }

        $stub = File::get(base_path('stubs/controller.lookup.stub'));
        File::put($path, $stub);
    }

    private function ensureRoutes(): void
    {
        $path = base_path('routes/lookups.php');

        if (File::exists($path)) {
            return;
        }

        $stub = File::get(base_path('stubs/routes.lookups.stub'));
        File::put($path, $stub);
    }

    private function ensureRoutesAreLoaded(): void
    {
        $webPath = base_path('routes/web.php');
        $content = File::get($webPath);

        if (str_contains($content, "routes/lookups.php") || str_contains($content, "'/lookups.php'")) {
            return;
        }

        $needle = "require __DIR__.'/auth.php';";
        if (str_contains($content, $needle)) {
            $content = str_replace(
                $needle,
                $needle . "\nrequire __DIR__.'/lookups.php';",
                $content
            );
            File::put($webPath, $content);
        }
    }
}
