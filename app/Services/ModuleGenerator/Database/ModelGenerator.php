<?php

namespace App\Services\ModuleGenerator\Database;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ModelGenerator
{
    public function generate(string $modelName, array $fields): void
    {
        $path = app_path("Models/{$modelName}.php");
        $stubPath = base_path('stubs/model.stub');

        if (!File::exists($stubPath)) return;

        $fillableArr = [];
        $castsArr = [];
        $relationsArr = [];
        $relationStub = File::get(base_path('stubs/model.relation.stub'));

        foreach ($fields as $field) {
            $name = $field['name'];
            
            $fillableArr[] = "'{$name}'";

            if ($cast = $this->getCastType($field['type'])) {
                $castsArr[] = "'{$name}' => '{$cast}'";
            }

            if (!empty($field['is_foreign']) && !empty($field['relation'])) {
                $relationsArr[] = str_replace(
                    ['{{ methodName }}', '{{ relatedModel }}', '{{ foreignKey }}'],
                    [Str::camel($field['relation']), Str::studly($field['relation']), $name],
                    $relationStub
                );
            }
        }

        $indent = str_repeat(' ', 8);
        
        $replacements = [
            '{{ namespace }}'     => 'App\Models',
            '{{ class }}'         => $modelName,
            '{{ factoryImport }}' => "use App\Traits\InteractsWithQueries;\nuse App\Traits\HasAuditLogs;\nuse Illuminate\Database\Eloquent\Factories\HasFactory;\nuse Illuminate\Database\Eloquent\SoftDeletes;",
            '{{ factory }}'       => "use HasFactory, SoftDeletes, InteractsWithQueries, HasAuditLogs;",
            '{{ fillable }}'      => $indent . implode(",\n" . $indent, $fillableArr),
            '{{ casts }}'         => $indent . implode(",\n" . $indent, $castsArr),
            '{{ relations }}'     => implode("\n", $relationsArr),
        ];

        $content = str_replace(array_keys($replacements), array_values($replacements), File::get($stubPath));

        File::put($path, $content);
    }

    private function getCastType(string $type): ?string
    {
        return match ($type) {
            'decimal', 'float' => 'decimal:2',
            'boolean'          => 'boolean',
            'date'             => 'date',
            'datetime', 'timestamp' => 'datetime',
            default            => null,
        };
    }
}