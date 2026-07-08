<?php

namespace App\Services\ModuleGenerator\Frontend;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use \Symfony\Component\Console\Input\ArgvInput;
use \Symfony\Component\Console\Style\SymfonyStyle;
use \Symfony\Component\Console\Output\ConsoleOutput;

class FormViewGenerator
{
    public function generate(string $model, array $fields): void
    {
        $modelPlural = Str::plural($model);
        $routeName = Str::snake($modelPlural);
        $moduleKey = Str::snake(Str::singular($model));

        $stateLines = [];
        $htmlBlocks = [];
        $extraPropsLines = [];

        $hasEnumFields = collect($fields)->contains(fn($f) => $f['type'] === 'enum');
        if ($hasEnumFields) {
            $extraPropsLines[] = "    enums?: { [key: string]: Array<{ value: string; label: string }> };";
        }

        foreach ($fields as $field) {
            if (!empty($field['is_foreign']) && !empty($field['relation']) && empty($field['is_lookup'])) {
                $relationPlural = Str::plural($field['relation']);
                $extraPropsLines[] = "    {$relationPlural}?: Array<any>;";
            }

            $name = $field['name'];
            $type = $field['type'];

            $stateLines[] = $this->generateStateLine($name, $type, $field);

            $shouldRenderInForm = !empty($field['show_in_form']) || (!empty($field['is_foreign']) && !empty($field['relation']));
            if (!$shouldRenderInForm) {
                continue;
            }

            $dottedKey = "{$moduleKey}.field." . str_replace('_', '.', $name);
            $htmlBlocks[] = $this->generateHtmlBlock($name, $type, $dottedKey, $field);
        }

        $template = File::get(base_path('stubs/vue.form.stub'));

        $content = str_replace(
            [
                '{{ model }}',
                '{{ module }}',
                '{{ routeName }}',
                '{{ formFields }}',
                '{{ formHtml }}',
                '{{ extraProps }}'
            ],
            [
                $model,
                $moduleKey,
                $routeName,
                implode("\n", $stateLines),
                implode("\n", $htmlBlocks),
                implode("\n", $extraPropsLines)
            ],
            $template
        );

        $directory = resource_path("js/Pages/{$modelPlural}");
        if (!File::isDirectory($directory))
            File::makeDirectory($directory, 0755, true);
        $path = "{$directory}/Form.vue";
        File::put($path, $content);
        $displayPath = str_replace(base_path() . '/', '', $path);
        $output = new ConsoleOutput();
        $style = new SymfonyStyle(new ArgvInput(), $output);
        $style->writeln("  <bg=blue;fg=white> INFO </> View [<fg=white>{$displayPath}</>] created successfully.");
        $style->newLine();
    }

    private function generateStateLine($name, $type, $field): string
    {
        if ($type === 'date') {
            $valuePath = "props.item?.{$name} ? props.item.{$name}.substring(0, 10) : ''";
            return "    {$name}: {$valuePath},";
        }

        if (in_array($type, ['datetime', 'timestamp'])) {
            $valuePath = "props.item?.{$name} ? props.item.{$name}.substring(0, 16) : ''";
            return "    {$name}: {$valuePath},";
        }

        if ($type === 'boolean') {
            $valuePath = "props.item?.{$name} ?? false";
            return "    {$name}: {$valuePath},";
        }

        $valuePath = "props.item?.{$name} ?? ''";
        return "    {$name}: {$valuePath},";
    }

    private function generateHtmlBlock($name, $type, $label, $field): string
    {
        $isFullWidth = in_array($type, ['textarea', 'richtext']);
        $gridClass = $isFullWidth ? "col-span-1 md:col-span-2" : "col-span-1";

        // Generate the translated error handling string cleanly for Vue
        $errorMessageValue = "form.errors.{$name} ? __(form.errors.{$name}) : undefined";

        if ($type === 'boolean') {
            $stub = File::get(base_path('stubs/vue.form.field.checkbox.stub'));
            return str_replace(
                ['{{ gridClass }}', '{{ name }}', '{{ label }}', '{{ errorMessage }}'],
                [$gridClass, $name, $label, $errorMessageValue],
                $stub
            );
        }

        $stub = File::get(base_path('stubs/vue.form.field.html.stub'));
        $component = $this->renderComponentHtml($name, $type, $field);

        return str_replace(
            ['{{ gridClass }}', '{{ name }}', '{{ label }}', '{{ component }}', '{{ errorMessage }}'],
            [$gridClass, $name, $label, $component, $errorMessageValue],
            $stub
        );
    }
    private function renderComponentHtml($name, $type, $field): string
    {
        if ($type === 'date') {
            return "<DateInput id=\"{$name}\" v-model=\"form.{$name}\" class=\"mt-1 block w-full\" />";
        }

        if (in_array($type, ['datetime', 'timestamp'])) {
            return "<DateTimeInput id=\"{$name}\" v-model=\"form.{$name}\" class=\"mt-1 block w-full\" />";
        }

        if (!empty($field['is_foreign']) && !empty($field['relation']) && !empty($field['is_lookup'])) {
            $lookupKey = $field['relation'];
            $displayField = $field['relation_display_form'] ?? 'name';
            $moduleKey = Str::snake($lookupKey);

            return "<SelectCreatable id=\"{$name}\" v-model=\"form.{$name}\" endpoint=\"/lookups/{$lookupKey}\" display-field=\"{$displayField}\" module=\"{$moduleKey}\" class=\"mt-1 block w-full\" />";
        }

        if (!empty($field['is_foreign']) && !empty($field['relation'])) {
            $relationPlural = Str::plural($field['relation']);
            $displayField = $field['relation_display_form'] ?? 'id';
            $options = "props.{$relationPlural} ?? []";
            $mappedOptions = "({$options}).map(u => ({ id: u.id, name: u.{$displayField}, value: u.id, label: __(u.{$displayField})}))";

            return "<SelectInput id=\"{$name}\" v-model=\"form.{$name}\" :options=\"{$mappedOptions}\" class=\"mt-1 block w-full\" />";
        }

        if ($type === 'enum') {
            $options = "props.enums?.{$name} ?? []";
            $translatedOptions = "({$options}).map(o => ({ value: o.value, label: __(o.label) }))";
            return "<SelectInput id=\"{$name}\" v-model=\"form.{$name}\" :options=\"{$translatedOptions}\" class=\"mt-1 block w-full\" />";
        }

        $mask = "null";
        if ($field['is_cpf'] ?? false) {
            $mask = "'###.###.###-##'";
        } elseif ($field['is_cnpj'] ?? false) {
            $mask = "'##.###.###/####-##'";
        } elseif ($field['is_phone'] ?? false) {
            $mask = "'(##) #####-####'";
        } elseif ($field['is_cep'] ?? false) {
            $mask = "'#####-###'";
        } elseif ($field['is_currency'] ?? false) {
            $mask = "'###.###.###,##'";
        }

        $directive = ":mask=\"{$mask}\"";

        return "<TextInput id=\"{$name}\" v-model=\"form.{$name}\" class=\"mt-1 block w-full\" {$directive} />";
    }
}
