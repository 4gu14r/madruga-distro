<?php

namespace App\Dashboard\Widgets;

class SupplierWidget
{
    public string $model = 'App\\Models\\Supplier';
    public string $title = 'Supplier';
    public string $icon = '📦';
    
    public ?string $valueField = null;
    public ?string $statusField = null;
}