<?php

/**
 * Registry of "lookup" modules (auxiliary/foreign tables).
 *
 * Written automatically by `php artisan make:module {Name} --lookup`.
 * Each entry powers the generic /lookups/{key} endpoint used by the
 * <SelectCreatable> form field (search + create + delete inline).
 */

return [
    'category' => [
        'model'   => \App\Models\Category::class,
        'table'   => 'categories',
        'display' => 'name',
        'label'   => 'category',
    ],

];
