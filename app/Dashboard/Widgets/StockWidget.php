<?php

namespace App\Dashboard\Widgets;

class StockWidget
{
    public string $model = 'App\\Models\\Stock';
    public string $title = 'Stock';
    public string $icon = '📦';
    
    public ?string $valueField = null;
    public ?string $statusField = null;
}