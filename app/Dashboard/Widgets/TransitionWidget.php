<?php

namespace App\Dashboard\Widgets;

class TransitionWidget
{
    public string $model = 'App\\Models\\Transition';
    public string $title = 'Transition';
    public string $icon = '📦';
    
    public ?string $valueField = 'subtotal';
    public ?string $statusField = 'type';
}