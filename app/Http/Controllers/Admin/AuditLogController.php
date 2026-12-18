<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Schemas\AuditLogSchema;
use App\Traits\InteractsWithQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $currentLocale = app()->getLocale();
        $query = Activity::with('causer')
            ->where(function ($query): void {
                // Hide legacy Stock created/updated entries. New ones are no longer
                // recorded; deletion entries remain available in the audit history.
                $query->where('log_name', '!=', 'stock')
                    ->orWhereNotIn('description', ['created', 'updated']);
            });

        $searchableColumns = [
            'id' => 'activity_log.id',
            'user' => 'causer.name',
            'action' => 'activity_log.description',
            'description' => 'activity_log.description',
        ];

        $filters = $request->all();

        if (! empty($filters['action'])) {
            if ($filters['action'] === 'auth') {
                $query->where('log_name', 'auth');
            } else {
                $query->where('description', $filters['action']);
            }

            unset($filters['action']);
        }

        $allowedSorts = ['id', 'user', 'action', 'created_at'];
        $sort = (string) $request->input('sort', 'id');
        $sort = in_array($sort, $allowedSorts, true) ? $sort : 'id';

        $direction = strtolower((string) $request->input('direction', 'desc'));
        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : 'desc';

        // Sorting is AuditLog-specific. Do not let the shared query trait add
        // a default or request ordering before the selected order is applied.
        unset($filters['sort'], $filters['direction']);

        $helperModel = new class extends Activity {
            use InteractsWithQueries;
        };

        $query = $helperModel->scopeApplyFilters($query, $filters, $searchableColumns)
            ->reorder();

        switch ($sort) {
            case 'user':
                $driver = DB::connection()->getDriverName();

                $userNameExpression = match ($driver) {
                    'pgsql' => "activity_log.properties->>'user_name'",
                    'mysql', 'mariadb' => "JSON_UNQUOTE(JSON_EXTRACT(activity_log.properties, '$.user_name'))",
                    'sqlite' => "json_extract(activity_log.properties, '$.user_name')",
                    default => throw new \RuntimeException("Unsupported database driver for audit sorting: {$driver}"),
                };

                $sortCollation = match ($driver) {
                    'pgsql' => '"C"',
                    'mysql', 'mariadb' => 'utf8mb4_bin',
                    'sqlite' => 'BINARY',
                    default => throw new \\RuntimeException("Unsupported database driver for audit sorting: {$driver}"),
                };

                $query->leftJoin('users', function ($join): void {
                    $join->on('activity_log.causer_id', '=', 'users.id')
                        ->where('activity_log.causer_type', User::class);
                })
                    ->select('activity_log.*')
                    ->orderByRaw("LOWER(COALESCE({$userNameExpression}, users.name, 'system')) COLLATE {$sortCollation} {$direction}");
                break;

            case 'action':
                // Match the value rendered in the table for authentication events.
                $query->orderByRaw(
                    "CASE WHEN activity_log.log_name = 'auth' THEN 'auth' ELSE activity_log.description END {$direction}"
                );
                break;

            case 'created_at':
                $query->orderBy('activity_log.created_at', $direction);
                break;

            case 'id':
            default:
                $query->orderBy('activity_log.id', $direction);
                break;
        }

        // Stable pagination when multiple rows share the selected sort value.
        if ($sort !== 'id') {
            $query->orderBy('activity_log.id', 'desc');
        }

        $logs = $query->paginate($request->input('perPage', 10))
            ->withQueryString()
            ->through(function ($activity) use ($currentLocale) {
                $properties = $activity->properties ?? [];

                return [
                    'id' => $activity->id,
                    'user' => $properties['user_name'] ?? $activity->causer?->name ?? 'system',
                    'action' => $activity->log_name === 'auth' ? 'auth' : $activity->description,
                    'description' => $activity->log_name === 'transition' && class_basename($activity->subject_type ?? '') === 'Transition'
                        ? ['key' => "transition.audit.{$activity->description}.message", 'params' => []]
                        : match ($activity->description) {
                        'created', 'updated', 'deleted' => [
                            'key' => "log.{$activity->description}.message",
                            'params' => [
                                'model' => $activity->subject_type
                                    ? class_basename($activity->subject_type)
                                    : 'System',
                            ],
                        ],
                        default => isset($properties['email_attempted'])
                            ? [
                                'key' => 'user.login.failed',
                                'params' => ['email' => $properties['email_attempted']],
                            ]
                            : [
                                'key' => $activity->description,
                                'params' => [],
                            ],
                    },
                    'created_at_formatted' => $activity->created_at
                        ? $activity->created_at->locale($currentLocale)->isoFormat('L LT')
                        : '-',
                ];
            });

        return Inertia::render('Admin/AuditLogs/Index', [
            'logs' => $logs,
            'filters' => $request->all(),
            'rangeLimits' => AuditLogSchema::rangeLimits(Activity::class),
            'advancedFields' => AuditLogSchema::fields(),
            'searchableFields' => AuditLogSchema::searchable(),
        ]);
    }

    public function show(Activity $auditLog): Response
    {
        abort_if(
            $auditLog->log_name === 'stock'
                && in_array($auditLog->description, ['created', 'updated'], true),
            404,
        );

        $currentLocale = app()->getLocale();
        $auditLog->load('causer');
        $properties = $auditLog->properties ?? [];

        $logDetails = [
            'id' => $auditLog->id,
            'user' => $properties['user_name'] ?? $auditLog->causer?->name ?? 'system',
            'action' => $auditLog->log_name === 'auth' ? 'auth' : $auditLog->description,
            'description' => $auditLog->log_name === 'transition' && class_basename($auditLog->subject_type ?? '') === 'Transition'
                ? ['key' => "transition.audit.{$auditLog->description}.detail", 'params' => []]
                : match ($auditLog->description) {
                'created', 'updated', 'deleted' => [
                    'key' => "log.{$auditLog->description}.message.detail",
                    'params' => [
                        'model' => $auditLog->subject_type ? class_basename($auditLog->subject_type) : 'System',
                    ],
                ],
                default => isset($properties['email_attempted'])
                    ? [
                        'key' => 'user.login.failed.email',
                        'params' => ['email' => $properties['email_attempted']],
                    ]
                    : [
                        'key' => $auditLog->description,
                        'params' => [],
                    ],
            },
            'ip_address' => $properties['ip_address'] ?? 'N/A',
            'properties' => $properties,
            'changes' => $auditLog->log_name === 'transition' && class_basename($auditLog->subject_type ?? '') === 'Transition'
                ? []
                : $auditLog->attribute_changes,
            'movement' => $properties['movement'] ?? null,
            'movement_before' => $properties['movement_before'] ?? null,
            'movement_after' => $properties['movement_after'] ?? null,
            'subject_type' => $auditLog->subject_type ? class_basename($auditLog->subject_type) : null,
            'subject_id' => $auditLog->subject_id,
            'created_at_formatted' => $auditLog->created_at
                ? $auditLog->created_at->locale($currentLocale)->isoFormat('LLLL')
                : '-',
        ];

        return Inertia::render('Admin/AuditLogs/Show', [
            'log' => $logDetails,
        ]);
    }
}
