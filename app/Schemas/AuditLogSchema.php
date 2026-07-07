<?php

namespace App\Schemas;

use App\Traits\HasSchemaLogic;
use App\Services\ModuleGenerator\Support\FieldDefinition;

class AuditLogSchema
{
    use HasSchemaLogic;

    /**
     * Define the fields for this module.
     */
    public static function fields(): array
    {
        return [
            FieldDefinition::make([
                'name' => 'id',
                'type' => 'integer',
                'label' => 'audit.field.id',
                'is_foreign' => false,
                'is_nullable' => false,
                'show_in_index' => true,
                'show_in_form' => false,
                'show_in_filter' => false,
                'show_in_search' => false,
            ]),
            FieldDefinition::make([
                'name' => 'user',
                'type' => 'string',
                'label' => 'audit.field.user',
                'is_foreign' => false,
                'is_nullable' => false,
                'show_in_index' => true,
                'show_in_form' => false,
                'show_in_filter' => true,
                'show_in_search' => true,
            ]),
            FieldDefinition::make([
                'name' => 'action',
                'type' => 'enum',
                'label' => 'audit.field.action',
                'is_foreign' => false,
                'is_nullable' => false,
                'show_in_index' => true,
                'show_in_form' => false,
                'show_in_filter' => true,
                'show_in_search' => false,
                'options' => [
                    'auth'    => 'auth',
                    'created' => 'created',
                    'updated' => 'updated',
                    'deleted' => 'deleted',
                ],
            ]),
            FieldDefinition::make([
                'name' => 'description',
                'type' => 'string',
                'label' => 'audit.field.description',
                'is_foreign' => false,
                'is_nullable' => false,
                'show_in_index' => false,
                'show_in_form' => false,
                'show_in_filter' => false,
                'show_in_search' => false,
            ]),
            FieldDefinition::make([
                'name' => 'created_at',
                'type' => 'timestamp',
                'label' => 'audit.field.date',
                'is_foreign' => false,
                'is_nullable' => false,
                'show_in_index' => true,
                'show_in_form' => false,
                'show_in_filter' => true,
                'show_in_search' => false,
            ]),
        ];
    }
}