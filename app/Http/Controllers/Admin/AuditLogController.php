<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Schemas\AuditLogSchema;
use App\Traits\InteractsWithQueries;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    // Nós trazemos a trait para dentro do Controller ou simulamos a chamada dela!
    // Como a model Activity não tem a trait, nós a executamos manualmente aqui de forma super limpa:

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $currentLocale = app()->getLocale();

        // 1. Iniciamos a query com o causer
        $query = Activity::with('causer')->latest();

        // 2. Mapeamos os campos virtuais de busca para o interpretador da Trait saber onde procurar
        $searchableColumns = [
            'id'          => 'activity_log.id',
            'user'        => 'causer.name', // A Trait resolve relações com "." automaticamente!
            'action'      => 'activity_log.description',
            'description' => 'activity_log.description',
        ];

        // 3. Captura os filtros da request
        $filters = $request->all();

        // Caso o usuário queira buscar por "auth" ou ações específicas passadas pelo FilterPanel
        if (!empty($filters['action'])) {
            if ($filters['action'] === 'auth') {
                $query->where('log_name', 'auth');
            } else {
                $query->where('description', $filters['action']);
            }
            // Remove o 'action' temporariamente para a Trait não tentar tratá-lo como coluna física
            unset($filters['action']); 
        }

        // 4. Se houver ordenação especial por usuário (que exige Join por não ser coluna física direta)
        $sort = $request->input('sort', 'id');
        $direction = $request->input('direction', 'desc');

        if ($sort === 'user') {
            $query->leftJoin('users', 'activity_log.causer_id', '=', 'users.id')
                ->select('activity_log.*')
                ->orderByRaw("COALESCE(users.name, JSON_UNQUOTE(JSON_EXTRACT(activity_log.properties, '$.user_name'))) {$direction}");
            
            // Removemos para a Trait não tentar ordenar novamente
            unset($filters['sort']);
        }

        // 5. Instanciamos uma model temporária para usar os recursos da Trait de forma estática/dinâmica
        // Usamos uma classe anônima que estende o Activity do Spatie para ganhar o comportamento da sua Trait!
        $helperModel = new class extends Activity {
            use InteractsWithQueries;
        };

        // 6. Aplicamos os filtros usando a Trait!
        $query = $helperModel->scopeApplyFilters($query, $filters, $searchableColumns);

        // 7. Paginação e formatação rápida de retorno
        $logs = $query->paginate($request->input('perPage', 10))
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