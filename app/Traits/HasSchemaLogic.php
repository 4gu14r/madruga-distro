<?php

namespace App\Traits;

use Illuminate\Support\Collection;

trait HasSchemaLogic
{
    /**
     * Get fields that are searchable.
     */
    public static function searchable(): array
    {
        return collect(static::fields())
            ->filter(fn($f) => 
                $f->show_in_search === true &&
                $f->show_in_index === true && 
                in_array($f->type, ['string', 'text', 'integer', 'decimal', 'float', 'number'])
            )
            ->map(fn($f) => [
                'name'  => $f->name,
                'label' => $f->label,
            ])
            ->values()
            ->toArray();
    }

    /**
     * Get range limits for numeric and date fields.
     */
    public static function rangeLimits(string $modelClass): array
    {
        $limits = [];
        $filterableTypes = ['integer', 'decimal', 'float', 'number', 'date', 'datetime', 'timestamp'];

        foreach (static::fields() as $field) {
            if ($field->show_in_filter && in_array($field->type, $filterableTypes)) {
                $name = $field->name;
                $limits[$name] = [
                    'min' => $modelClass::min($name) ?? 0,
                    'max' => $modelClass::max($name) ?? 100,
                ];
            }
        }
        return $limits;
    }
}