<?php

namespace App\Schemas;

use App\Traits\HasSchemaLogic;
use App\Services\ModuleGenerator\Support\FieldDefinition;

class TransitionSchema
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
  'label' => 'transition.field.id',
  'is_foreign' => false,
  'is_lookup' => false,
  'is_nullable' => false,
  'show_in_index' => false,
  'show_in_form' => false,
  'show_in_filter' => false,
  'show_in_search' => false,
  'is_currency' => false,
  'is_cpf' => false,
  'is_cnpj' => false,
  'is_phone' => false,
  'is_cep' => false,
]),
            FieldDefinition::make([
  'name' => 'type',
  'type' => 'enum',
  'label' => 'transition.field.type',
  'format' => '',
  'is_foreign' => false,
  'is_lookup' => false,
  'is_nullable' => false,
  'show_in_index' => true,
  'show_in_form' => true,
  'show_in_filter' => true,
  'show_in_search' => true,
  'options' => 
  [
    0 => 'PURCHASE',
    1 => 'SALE',
    2 => 'RETURN',
    3 => 'TRANSFER',
    4 => 'ADJUSTMENT',
  ],
  'is_currency' => false,
  'is_cpf' => false,
  'is_cnpj' => false,
  'is_phone' => false,
  'is_cep' => false,
]),
            FieldDefinition::make([
  'name' => 'supplier_id',
  'type' => 'integer',
  'label' => 'transition.field.supplier.id',
  'relation' => 'supplier',
  'relation_display_index' => 'name',
  'relation_display_form' => 'name',
  'format' => '',
  'is_foreign' => true,
  'is_lookup' => false,
  'is_nullable' => true,
  'show_in_index' => true,
  'show_in_form' => true,
  'show_in_filter' => false,
  'show_in_search' => true,
  'is_currency' => false,
  'is_cpf' => false,
  'is_cnpj' => false,
  'is_phone' => false,
  'is_cep' => false,
]),
            FieldDefinition::make([
  'name' => 'subtotal',
  'type' => 'decimal',
  'label' => 'transition.field.subtotal',
  'format' => 'currency',
  'is_foreign' => false,
  'is_lookup' => false,
  'is_nullable' => false,
  'show_in_index' => true,
  'show_in_form' => true,
  'show_in_filter' => true,
  'show_in_search' => true,
  'is_currency' => true,
  'is_cpf' => false,
  'is_cnpj' => false,
  'is_phone' => false,
  'is_cep' => false,
]),
            FieldDefinition::make([
  'name' => 'created_at',
  'type' => 'datetime',
  'label' => 'transition.field.created.at',
  'is_foreign' => false,
  'is_lookup' => false,
  'is_nullable' => false,
  'show_in_index' => true,
  'show_in_form' => false,
  'show_in_filter' => true,
  'show_in_search' => true,
  'is_currency' => false,
  'is_cpf' => false,
  'is_cnpj' => false,
  'is_phone' => false,
  'is_cep' => false,
]),
            FieldDefinition::make([
  'name' => 'updated_at',
  'type' => 'datetime',
  'label' => 'transition.field.updated.at',
  'is_foreign' => false,
  'is_lookup' => false,
  'is_nullable' => false,
  'show_in_index' => true,
  'show_in_form' => false,
  'show_in_filter' => true,
  'show_in_search' => true,
  'is_currency' => false,
  'is_cpf' => false,
  'is_cnpj' => false,
  'is_phone' => false,
  'is_cep' => false,
]),
        ];
    }
}