<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Carbon;

trait InteractsWithQueries
{
    public function scopeApplyFilters(Builder $query, array $filters, array $searchableColumns): Builder
    {
        if (!empty($filters['search']) && !empty($filters['field'])) {
            $field = $filters['field'];
            $search = $filters['search'];

            if (array_key_exists($field, $searchableColumns)) {
                $target = $searchableColumns[$field];

                $query->where(function ($nested) use ($target, $search) {
                    if (str_contains($target, '.')) {
                        [$relation, $attribute] = explode('.', $target);
                        $nested->orWhereHas($relation, function ($related) use ($attribute, $search) {
                            $driver = $related->getQuery()->getConnection()->getDriverName();

                            if ($driver === 'pgsql') {
                                $related->whereRaw(
                                    "LOWER(CAST({$attribute} AS TEXT)) LIKE LOWER(?)",
                                    ["%{$search}%"]
                                );
                            } else {
                                $related->where($attribute, 'like', "%{$search}%");
                            }
                        });
                    } else {
                        $driver = $nested->getQuery()->getConnection()->getDriverName();
                        $castType = in_array($driver, ['mysql', 'mariadb'], true) ? 'CHAR' : 'TEXT';

                        $nested->whereRaw(
                            "LOWER(CAST({$target} AS {$castType})) LIKE LOWER(?)",
                            ["%{$search}%"]
                        );
                    }
                });
            }
        }

        $allColumns = Schema::getColumnListing($this->getTable());
        $systemParams = ['search', 'field', 'sort', 'direction', 'page', 'perPage'];

        $applyMinCondition = function ($query, $column, $value) {
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
                $cleanDate = Carbon::parse($value)->toDateString();
                $query->whereDate($column, '>=', $cleanDate);
            } else {
                $query->where($column, '>=', $value);
            }
        };

        $applyMaxCondition = function ($query, $column, $value) {
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
                $cleanDate = Carbon::parse($value)->toDateString();
                $query->whereDate($column, '<=', $cleanDate);
            } else {
                $query->where($column, '<=', $value);
            }
        };

        foreach ($filters as $key => $value) {
            if (in_array($key, $systemParams) || $value === null || $value === '') {
                continue;
            }

            if (str_ends_with($key, '_from') || str_ends_with($key, '_min')) {
                $suffixLength = str_ends_with($key, '_from') ? 5 : 4;
                $baseColumn = substr($key, 0, -$suffixLength);

                if (in_array($baseColumn, $allColumns)) {
                    $applyMinCondition($query, $baseColumn, $value);
                    continue;
                }
            }

            if (str_ends_with($key, '_to') || str_ends_with($key, '_max')) {
                $suffixLength = str_ends_with($key, '_to') ? 3 : 4;
                $baseColumn = substr($key, 0, -$suffixLength);

                if (in_array($baseColumn, $allColumns)) {
                    $applyMaxCondition($query, $baseColumn, $value);
                    continue;
                }
            }

            if (in_array($key, $allColumns)) {
                if (is_array($value)) {
                    if (isset($value['from']) && $value['from'] !== '') {
                        $applyMinCondition($query, $key, $value['from']);
                    }
                    if (isset($value['min']) && $value['min'] !== '') {
                        $applyMinCondition($query, $key, $value['min']);
                    }
                    if (isset($value['to']) && $value['to'] !== '') {
                        $applyMaxCondition($query, $key, $value['to']);
                    }
                    if (isset($value['max']) && $value['max'] !== '') {
                        $applyMaxCondition($query, $key, $value['max']);
                    }

                    if (!isset($value['from']) && !isset($value['to']) && !isset($value['min'])
                        && !isset($value['max']) && count($value) === 2) {
                        $isDate = is_string($value[0]) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value[0]);

                        if ($isDate) {
                            $start = Carbon::parse($value[0])->toDateString();
                            $end = Carbon::parse($value[1])->toDateString();
                            $query->whereBetween($key, [$start.' 00:00:00', $end.' 23:59:59']);
                        } else {
                            $query->whereBetween($key, [$value[0], $value[1]]);
                        }
                    }

                    continue;
                }

                if ($value === 'true' || $value === 1 || $value === '1') {
                    $query->where($key, true);
                } elseif ($value === 'false' || $value === 0 || $value === '0') {
                    $query->where($key, false);
                } elseif (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
                    $query->whereDate($key, Carbon::parse($value)->toDateString());
                } else {
                    $query->where($key, $value);
                }
            }
        }

        $sort = $filters['sort'] ?? 'id';
        $direction = strtolower((string) ($filters['direction'] ?? 'asc'));
        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';

        if (in_array($sort, $allColumns)) {
            $query->orderBy($sort, $direction);
        }

        return $query;
    }

    public static function formatCollection($items)
    {
        $modelClass = (new static)->getMorphClass();
        $modelName = class_basename($modelClass);
        $schemaClass = "App\\Schemas\\{$modelName}Schema";
        $currentLocale = app()->getLocale();

        $items->getCollection()->transform(function ($item) use ($schemaClass, $currentLocale) {
            $fields = $schemaClass::fields();

            foreach ($fields as $field) {
                $name = $field->name;

                if (isset($field->is_currency) && $field->is_currency) {
                    $item->{$name.'_formatted'} = (new \NumberFormatter($currentLocale, \NumberFormatter::CURRENCY))->format($item->{$name});
                }
                if (isset($field->is_cpf) && $field->is_cpf) {
                    $item->{$name.'_formatted'} = preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $item->{$name});
                }
                if (isset($field->is_cnpj) && $field->is_cnpj) {
                    $item->{$name.'_formatted'} = preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $item->{$name});
                }
                if (isset($field->is_phone) && $field->is_phone) {
                    $item->{$name.'_formatted'} = strlen($item->{$name}) === 11
                        ? preg_replace('/(\d{2})(\d{5})(\d{4})/', '($1) $2-$3', $item->{$name})
                        : preg_replace('/(\d{2})(\d{4})(\d{4})/', '($1) $2-$3', $item->{$name});
                }
                if ($field->type === 'date' && $item->{$name}) {
                    $item->{$name.'_formatted'} = $item->{$name}->locale($currentLocale)->isoFormat('L');
                }
                if (in_array($field->type, ['datetime', 'timestamp']) && $item->{$name}) {
                    $item->{$name.'_formatted'} = $item->{$name}->locale($currentLocale)->isoFormat('L LT');
                }
            }

            $item->created_at_formatted = $item->created_at
                ? $item->created_at->locale($currentLocale)->isoFormat('L LT')
                : '-';

            $item->updated_at_formatted = $item->updated_at
                ? $item->updated_at->locale($currentLocale)->isoFormat('L LT')
                : '-';

            return $item;
        });

        return $items;
    }
}
