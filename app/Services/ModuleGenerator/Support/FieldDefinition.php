<?php

namespace App\Services\ModuleGenerator\Support;

class FieldDefinition
{
    public function __construct(
        public string $name,
        public string $type = 'string',
        public ?string $label = null,
        public ?string $relation = null,
        public ?string $relation_display_index = null,
        public ?string $relation_display_form = null,
        public ?string $format = null,
        public bool $is_foreign = false,
        public bool $is_lookup = false,
        public bool $is_nullable = false,
        public bool $show_in_index = true,
        public bool $show_in_form = true,
        public bool $show_in_filter = true,
        public bool $show_in_search = true,
        public string|array|null $options = null,
        public bool $is_currency = false,
        public bool $is_cpf = false,
        public bool $is_cnpj = false,
        public bool $is_phone = false,
        public bool $is_cep = false,
    ) {
        $this->label ??= ucwords(str_replace(['_id', '_'], ['', ' '], $this->name));
    }

    public static function make(array $attributes): self
    {
        return new self(...$attributes);
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
