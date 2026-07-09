<?php

namespace App\Models;

use App\Traits\InteractsWithQueries;
use App\Traits\HasAuditLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use \Illuminate\Database\Eloquent\Relations\BelongsTo;

class Category extends Model
{
    use HasFactory, SoftDeletes, InteractsWithQueries, HasAuditLogs;

    protected $fillable = [
        'name'
    ];

    protected $casts = [
        
    ];


}