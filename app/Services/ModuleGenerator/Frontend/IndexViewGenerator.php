<?php

namespace App\Services\ModuleGenerator\Frontend;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use \Symfony\Component\Console\Input\ArgvInput;
use \Symfony\Component\Console\Style\SymfonyStyle;
use \Symfony\Component\Console\Output\ConsoleOutput;

class IndexViewGenerator
{
    public function generate(string $model, array $fields): void
    {
        $modelPlural = Str::plural($model);
        $routeName = Str::snake($modelPlural);
        $moduleKey = Str::snake(Str::singular($model));

        $thClass = "px-6 py-4 text-left text-[10px] font-black text-gray-400 dark:text-slate-500 uppercase tracking-[0.2em] cursor-pointer transition-all hover:text-blue-600 dark:hover:text-blue-400 border-b border-gray-100 dark:border-slate-800/50";
        $tdClass = "px-6 py-4 whitespace-nowrap text-sm text-gray-700 dark:text-slate-300 border-b border-gray-50/50 dark:border-slate-800/30";

        $tableBuilder = new TableBuilder($thClass, $tdClass);
        [$tableHeaders, $tableCells] = $tableBuilder->build($fields, $model);

        $searchableFields = collect($fields)
            ->filter(function ($f) {
                if (!$f['show_in_search']) return false;

                $type = $f['type'] ?? 'string';

                $excludedTypes = ['date', 'boolean', 'enum'];

                return !in_array($type, $excludedTypes);
            })
            ->map(fn($f) => ['name' => $f['name'], 'label' => $f['label']])
            ->values()
            ->toArray();

        $advancedFields = collect($fields)
            ->filter(fn($f) => $f['show_in_filter'])
            ->map(function ($f) use ($moduleKey) {
                $data = [
                    'name' => $f['name'],
                    'label' => $f['label'],
                    'type' => $f['type'],
                ];

                if ($f['type'] === 'enum' && !empty($f['relation'])) {
                    $options = explode(',', $f['relation']);
                    $data['options'] = $options;
                }

                return $data;
            })
            ->values()
            ->toBase();
        $advancedFields->push([
            'name' => 'updated_at',
            'label' => 'Updated At',
            'type' => 'date'
        ]);

        $finalAdvancedFields = $advancedFields->values()->toArray();

        $jsonSearchableFields = json_encode($searchableFields, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $jsonAdvancedFields = json_encode($finalAdvancedFields, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $stubPath = base_path('stubs/vue.index.stub');
        $template = File::get($stubPath);

        $content = str_replace(
            [
                '{{ model }}',
                '{{ module }}',
                '{{ routeName }}',
                '{{ tableHeaders }}',
                '{{ tableCells }}',
                '{{ searchableFields }}',
                '{{ advancedFields }}',
            ],
            [
                $model,
                $moduleKey,
                $routeName,
                $tableHeaders,
                $tableCells,
                $jsonSearchableFields,
                $jsonAdvancedFields
            ],
            $template
        );

        $directory = resource_path("js/Pages/{$modelPlural}");
        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        File::put("{$directory}/Index.vue", $content);
        $path = "{$directory}/Index.vue";
        File::put($path, $content);
        $displayPath = str_replace(base_path() . '/', '', $path);
        $output = new ConsoleOutput();
        $style = new SymfonyStyle(new ArgvInput(), $output);
        $style->writeln("  <bg=blue;fg=white> INFO </> View [<fg=white>{$displayPath}</>] created successfully.");
        $style->newLine();
    }
}
