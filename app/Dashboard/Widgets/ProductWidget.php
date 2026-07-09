<?php

namespace App\Dashboard\Widgets;

class ProductWidget
{
    public string $model = 'App\\Models\\Product';
    public string $title = 'Product';
    public string $icon = '📦';
    
    public ?string $valueField = null;
    public ?string $statusField = null;
}