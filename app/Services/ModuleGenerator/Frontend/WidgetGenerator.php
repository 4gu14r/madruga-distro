<?php

namespace App\Services\ModuleGenerator\Frontend;

use Illuminate\Support\Facades\File;

class WidgetGenerator
{
    private array $iconMap = [
        'project' => '📋',
        'task' => '✓',
        'user' => '👤',
        'product' => '📦',
        'order' => '🛒',
        'invoice' => '📄',
        'client' => '🤝',
        'vendor' => '🏢',
        'report' => '📊',
        'setting' => '⚙️',
        'document' => '📑',
        'payment' => '💳',
        'subscription' => '🔁',
        'ticket' => '🎫',
        'contact' => '📞',
    ];

    public function generate(string $modelName, array $fields): void
    {
        $className = "{$modelName}Widget";
        $directory = app_path('Dashboard/Widgets');

        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $valueField = 'null';
        $statusField = 'null';
        $icon = $this->detectIcon($modelName);

        foreach ($fields as $field) {
            if (($field['is_currency'] ?? false) || in_array($field['type'], ['decimal', 'float'])) {
                $valueField = "'{$field['name']}'";
            }
            if ($field['type'] === 'enum') {
                $statusField = "'{$field['name']}'";
            }
        }

        $stub = $this->getStub($modelName, $className, $valueField, $statusField, $icon);
        File::put("{$directory}/{$className}.php", $stub);
    }

    /**
     * Detecta automaticamente um ícone baseado no nome do modelo
     */
    private function detectIcon(string $modelName): string
    {
        $lowerName = strtolower($modelName);

        foreach ($this->iconMap as $key => $icon) {
            if (str_contains($lowerName, $key)) {
                return $icon;
            }
        }

        return '📦'; // Ícone padrão
    }

    protected function getStub(string $modelName, string $className, string $valueField, string $statusField, string $icon): string
    {
        return <<<PHP
<?php

namespace App\Dashboard\Widgets;

class {$className}
{
    public string \$model = 'App\\\Models\\\\{$modelName}';
    public string \$title = '{$modelName}';
    public string \$icon = '{$icon}';
    
    public ?string \$valueField = {$valueField};
    public ?string \$statusField = {$statusField};
}
PHP;
    }
}