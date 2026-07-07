<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Schemas\AuditLogSchema;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $currentLocale = app()->getLocale();

        // 1. Changed from 'log_name' to 'action' to match the parameter sent by the FilterPanel
        $filters = $request->only([
            'search', 'field', 'created_at_min', 'created_at_max', 'action', 'page'
        ]);

        $query = Activity::with('causer');

        // --- DYNAMIC TEXT FILTERS ---
        if (!empty($filters['search']) && !empty($filters['field'])) {
            $search = $filters['search'];
            
            match ($filters['field']) {
                // Direct search by ID
                'id' => $query->where('id', $search),

                // Search the causer or the mocked name in JSON properties
                'user' => $query->where(function (Builder $q) use ($search) {
                    $q->whereHas('causer', function (Builder $rel) use ($search) {
                        $rel->where('name', 'like', "%{$search}%");
                    })->orWhere('properties->user_name', 'like', "%{$search}%");
                }),
                
                // The "Action" is actually stored in the 'description' column or mapped via log_name
                'action' => $query->where(function (Builder $q) use ($search) {
                    $q->where('description', 'like', "%{$search}%")
                      ->orWhere('log_name', 'like', "%{$search}%");
                }),
                
                // The description can be in the description column, subject_type, or custom properties
                'description' => $query->where(function (Builder $q) use ($search) {
                    $q->where('description', 'like', "%{$search}%")
                      ->orWhere('subject_type', 'like', "%{$search}%")
                      ->orWhere('properties->email_attempted', 'like', "%{$search}%");
                }),
                
                default => null
            };
        }

        // --- ADVANCED FILTERS ---
        // Intercepts the action chosen in the FilterPanel select and maps it to the correct Spatie column
        $query->when(!empty($filters['action']), function (Builder $q) use ($filters) {
            $selectedValue = $filters['action'];

            if ($selectedValue === 'auth') {
                // If the user filtered by 'auth', search in the log_name column
                $q->where('log_name', 'auth');
            } else {
                // If filtered by 'created', 'updated' or 'deleted', search in the description column
                $q->where('description', $selectedValue);
            }
        });

        $query->when(!empty($filters['created_at_min']), function (Builder $q) use ($filters) {
            $q->whereDate('created_at', '>=', $filters['created_at_min']);
        });

        $query->when(!empty($filters['created_at_max']), function (Builder $q) use ($filters) {
            $q->whereDate('created_at', '<=', $filters['created_at_max']);
        });

        $logs = $query->latest()
            ->paginate($request->input('perPage', 10))
            ->withQueryString()
            ->through(function ($activity) use ($currentLocale) {
                $properties = $activity->properties ?? [];

                return [
                    'id' => $activity->id,
                    'user' => $properties['user_name'] ?? $activity->causer?->name ?? 'system',
                    'action' => $activity->log_name === 'auth' ? 'auth' : $activity->description,
                    'description' => match ($activity->description) {
                        'created', 'updated', 'deleted' => [
                            'key' => "log.{$activity->description}.message",
                            'params' => [
                                'model' => $activity->subject_type
                                    ? class_basename($activity->subject_type)
                                    : 'System'
                            ]
                        ],
                        default => isset($properties['email_attempted'])
                        ? [
                            'key' => 'user.login.failed',
                            'params' => ['email' => $properties['email_attempted']]
                        ]
                        : [
                            'key' => $activity->description,
                            'params' => []
                        ],
                    },
                    'created_at_formatted' => $activity->created_at
                        ? $activity->created_at->locale($currentLocale)->isoFormat('L LT')
                        : '-',
                ];
            });

        return Inertia::render('Admin/AuditLogs/Index', [
            'logs'             => $logs,
            'filters'          => $request->all(),
            'rangeLimits'      => AuditLogSchema::rangeLimits(Activity::class),
            'advancedFields'   => AuditLogSchema::fields(),
            'searchableFields' => AuditLogSchema::searchable(),
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Activity $auditLog): Response
    {
        $currentLocale = app()->getLocale();
        $auditLog->load('causer');
        $properties = $auditLog->properties ?? [];

        $logDetails = [
            'id' => $auditLog->id,
            'user' => $properties['user_name'] ?? $auditLog->causer?->name ?? 'system',
            'action' => $auditLog->log_name === 'auth' ? 'auth' : $auditLog->description,
            'description' => match ($auditLog->description) {
                'created', 'updated', 'deleted' => [
                    'key' => "log.{$auditLog->description}.message.detail",
                    'params' => [
                        'model' => $auditLog->subject_type ? class_basename($auditLog->subject_type) : 'System'
                    ]
                ],
                default => isset($properties['email_attempted'])
                ? [
                    'key' => 'user.login.failed.email',
                    'params' => ['email' => $properties['email_attempted']]
                ]
                : [
                    'key' => $auditLog->description,
                    'params' => []
                ],
            },
            'ip_address'   => $properties['ip_address'] ?? 'N/A',
            'properties'   => $properties,
            'changes'      => $auditLog->attribute_changes,
            'subject_type' => $auditLog->subject_type ? class_basename($auditLog->subject_type) : null,
            'subject_id'   => $auditLog->subject_id,
            'created_at_formatted' => $auditLog->created_at ? $auditLog->created_at->locale($currentLocale)->isoFormat('LLLL') : '-',
        ];

        return Inertia::render('Admin/AuditLogs/Show', [
            'log' => $logDetails,
        ]);
    }
}