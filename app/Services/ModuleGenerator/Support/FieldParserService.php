<?php

namespace App\Services\ModuleGenerator\Support;

use Illuminate\Support\Str;

class FieldParserService
{
    protected const ALLOWED_TYPES = [
        'string',
        'integer',
        'boolean',
        'text',
        'decimal',
        'float',
        'date',
        'datetime',
        'timestamp',
        'json',
        'biginteger',
        'enum'
    ];

    public function parse(?string $fieldsString, string $model = ''): array
    {
        if (!$fieldsString) return [];

        $rawFields = [];
        if (str_starts_with($fieldsString, '[')) {
            $decoded = json_decode($fieldsString, true);
            $rawFields = (json_last_error() === JSON_ERROR_NONE) ? $decoded : [];
        } else {
            $items = explode(',', $fieldsString);
            foreach ($items as $item) {
                $parts = array_pad(array_map('trim', explode(':', $item)), 4, null);
                $rawFields[] = [
                    'name'     => $parts[0],
                    'type'     => $parts[1],
                    'relation' => $parts[2],
                    'format'   => $parts[3],
                    'options'  => $parts[2],
                ];
            }
        }

        return array_map(fn($field) => $this->normalize($field, $model), $rawFields);
    }

    private function normalize(array $field, string $model): FieldDefinition
    {
        $name = Str::snake(preg_replace('/[^A-Za-z0-9_]/', '', $field['name'] ?? 'unknown'));

        $module = $model ? Str::snake(Str::singular($model)) : 'module';
        $dottedKey = str_replace('_', '.', $name);
        $label = "{$module}.field.{$dottedKey}";

        $rawType = strtolower(str_replace('?', '', $field['type'] ?? 'string'));
        $isForeign = str_ends_with($name, '_id');
        $format = strtolower(trim($field['format'] ?? ''));

        $isCurrency = $format === 'currency' || $rawType === 'money';
        $isCpf = $format === 'cpf';
        $isCnpj = $format === 'cnpj';
        $isPhone = $format === 'phone';
        $isCep = $format === 'cep';

        $displayAttrRaw = trim($field['relation'] ?? '');
        $invalidValues = ['null', 'none', 'false', 'no', ''];
        $attributeToShow = in_array(strtolower($displayAttrRaw), $invalidValues) ? null : $displayAttrRaw;
        $relationMethod = ($isForeign && $attributeToShow) ? str_replace('_id', '', $name) : null;

        // If the related model was generated as a "lookup" module (php artisan make:module X --lookup),
        // it's registered in config/lookups.php. We use that to switch the form field from a plain
        // <SelectInput> to the self-contained <SelectCreatable> (search + create + delete inline).
        $isLookup = $relationMethod && !empty(config("lookups.{$relationMethod}"));

        $explicitHide = ($format === 'hide');
        $explicitShow = ($format === 'show');
        $shouldShow = ($name === 'id') ? $explicitShow : !$explicitHide;

        $explicitShowInSearch = null;
        if (array_key_exists('show_in_search', $field)) {
            $explicitShowInSearch = filter_var($field['show_in_search'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        $typeMap = ['int' => 'integer', 'bool' => 'boolean', 'txt' => 'text', 'money' => 'decimal'];
        $cleanType = $typeMap[$rawType] ?? $rawType;
        if (!in_array($cleanType, self::ALLOWED_TYPES)) $cleanType = 'string';

        return new FieldDefinition(
            name: $name,
            type: $cleanType,
            label: $label,
            relation: $relationMethod,
            relation_display_index: $attributeToShow,
            relation_display_form: $attributeToShow,
            format: $format,
            is_currency: $isCurrency,
            is_cpf: $isCpf,
            is_cnpj: $isCnpj,
            is_phone: $isPhone,
            is_cep: $isCep,
            is_foreign: $isForeign,
            is_lookup: $isLookup,
            is_nullable: str_contains($field['type'] ?? '', '?'),
            show_in_index: $shouldShow,
            show_in_filter: $isForeign ? false : $shouldShow,
            show_in_search: $explicitShowInSearch ?? $shouldShow,
            show_in_form: ($name !== 'id' && !$explicitHide),
            options: $rawType === 'enum' ? ($field['options'] ?? $field['relation'] ?? null) : null
        );
    }
}
