<?php

namespace App\Services\Dashboard;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    // Mode definitions
    const MODE_EXPANSION = 'expansion';   // 0-3 modules
    const MODE_STANDARD = 'standard';     // 4-7 modules
    const MODE_COMPACT = 'compact';       // 8+ modules

    const TOP_MODULES_COMPACT = 5;
    const COLORS = [
        'primary' => '#3B82F6',
        'success' => '#10B981',
        'warning' => '#F59E0B',
        'danger' => '#EF4444',
        'purple' => '#8B5CF6',
        'cyan' => '#06B6D4',
    ];

    public function buildDashboard(): array
    {
        $widgets = $this->discoverWidgets();
        
        if (empty($widgets)) {
            return [
                'mode' => self::MODE_EXPANSION,
                'modules' => [],
                'wildcard_widgets' => $this->buildWildcardWidgets(),
                'total_modules' => 0
            ];
        }

        // 1. Calculate temperature of each to rank
        $rankedWidgets = $this->rankWidgets($widgets);
        $totalModules = count($rankedWidgets);

        // 2. Determine mode based on module count
        $mode = $this->determineMode($totalModules);

        // 3. Filter and process widgets according to the mode
        $processedModules = $this->processModules($rankedWidgets, $mode);

        // 4. Calculate elastic rendering (column sizes)
        $processedModules = $this->calculateElasticRendering($processedModules, $mode);

        return [
            'mode' => $mode,
            'modules' => $processedModules,
            'wildcard_widgets' => ($mode === self::MODE_EXPANSION) ? $this->buildWildcardWidgets() : [],
            'audit_widget' => $this->buildAuditWidget(),
            'total_modules' => $totalModules
        ];
    }

    /**
     * Process modules according to the selected mode
     */
    private function processModules(array $rankedWidgets, string $mode): array
    {
        $processed = [];
        $sevenDaysAgo = now()->subDays(7);

        foreach ($rankedWidgets as $index => $w) {
            $modelClass = $w['instance']->model;

            // PROTECTION: Ensures independence if model doesn't exist physically
            if (!$this->isValidModel($modelClass)) {
                continue;
            }

            try {
                $isTopModule = ($index < self::TOP_MODULES_COMPACT);
                $totalCount = $modelClass::count(); // Keeps the count here to use in both places
                
                // In compact mode, outside the top 5 goes to simple card
                if ($mode === self::MODE_COMPACT && !$isTopModule) {
                    $moduleData = [
                        'module' => $w['instance']->title,
                        'icon' => $w['instance']->icon ?? '📦',
                        'total_records' => $totalCount,
                        'recent_records' => $w['temperature'],
                        'temperature_level' => $this->getTemperatureLevel($w['temperature']),
                        'display_type' => 'compact',
                        'components' => []
                    ];
                } else {
                    // Detailed mode
                    $moduleData = [
                        'module' => $w['instance']->title,
                        'icon' => $w['instance']->icon ?? '📦',
                        'total_records' => $totalCount,
                        'recent_records' => $w['temperature'],
                        'temperature_level' => $this->getTemperatureLevel($w['temperature']),
                        'display_type' => 'detailed',
                        'components' => []
                    ];

                    // Status Chart (Pie/Donut)
                    if ($w['instance']->statusField && $w['instance']->statusField !== 'null') {
                        $statusFieldClean = trim($w['instance']->statusField, "'");
                        $statusData = $modelClass::select($statusFieldClean, DB::raw('count(*) as total'))
                                            ->groupBy($statusFieldClean)
                                            ->get();

                        $moduleData['components'][] = [
                            'type' => 'donut',
                            'title' => [
                                'key' => 'dashboard.component.distribution.by',
                                'params' => [
                                    'field' => ucfirst(str_replace('_', ' ', $statusFieldClean))
                                ]
                            ],
                            'series' => $statusData->pluck('total')->toArray(),
                            'labels' => $statusData->pluck($statusFieldClean)->map(fn($s) => ucfirst($s))->toArray(),
                        ];
                    }

                    // KPI Card (Value aggregator)
                    if ($w['instance']->valueField && $w['instance']->valueField !== 'null') {
                        $valueFieldClean = trim($w['instance']->valueField, "'");
                        $total = $modelClass::sum($valueFieldClean);
                        $recent = $modelClass::where('created_at', '>=', $sevenDaysAgo)->sum($valueFieldClean);

                        $moduleData['components'][] = [
                            'type' => 'kpi',
                            'title' => [
                                'key' => 'dashboard.component.total.in',
                                'params' => [
                                    'field' => ucfirst(str_replace('_', ' ', $valueFieldClean))
                                ]
                            ],
                            'value' => number_format($total, 2, '.', ','),
                            'recent' => number_format($recent, 2, '.', ','),
                            'growth' => $recent > 0 ? '↑ ' . number_format(($recent / ($total ?: 1)) * 100, 0) . '%' : '→ 0%',
                            'icon' => '💰'
                        ];
                    }

                    // ================================================================
                    // CORRECTION: If no charts are configured, create default KPI
                    // ================================================================
                    if (empty($moduleData['components'])) {
                        $moduleData['components'][] = [
                            'type' => 'kpi',
                            'title' => 'dashboard.component.records.volume',
                            'value' => number_format($totalCount, 0, '.', ','),
                            'recent' => number_format($w['temperature'], 0, '.', ','),
                            'growth' => [
                                'key' => $w['temperature'] > 0 ? 'dashboard.component.growth.new' : 'dashboard.component.no.movement',
                                'params' => [
                                    'count' => $w['temperature']
                                ]
                            ],
                            'icon' => '📊'
                        ];
                    }
                }

                $processed[] = $moduleData;
            } catch (\Throwable $e) {
                continue;
            }
        }

        return $processed;
    }

    /**
     * Calculate column sizes (elastic rendering)
     */
    private function calculateElasticRendering(array $modules, string $mode): array
    {
        foreach ($modules as &$module) {
            // All modules are placed in 2 columns per row (horizontal)
            $module['grid_class'] = 'col-span-1 md:col-span-2';
        }

        return $modules;
    }

    /**
     * Determine mode based on module count
     */
    private function determineMode(int $totalModules): string
    {
        return match (true) {
            $totalModules <= 3 => self::MODE_EXPANSION,
            $totalModules <= 7 => self::MODE_STANDARD,
            default => self::MODE_COMPACT,
        };
    }

    /**
     * Return temperature level based on count
     */
    private function getTemperatureLevel(int $count): string
    {
        return match (true) {
            $count >= 100 => 'hot',      // 🔴 Super hot
            $count >= 30 => 'warm',      // 🟠 Hot
            $count >= 5 => 'cool',       // 🟡 Warm
            default => 'cold',           // 🔵 Cold
        };
    }

    /**
     * Build special widgets (Welcome, Audit, etc.)
     */
    private function buildWildcardWidgets(): array
    {
        return [
            [
                'type' => 'welcome',
                'title' => 'dashboard.welcome.title',
                'message' => [
                    'key' => 'dashboard.welcome.message',
                    'params' => [
                        'datetime' => now()->format('Y-m-d H:i')
                    ]
                ],
                'grid_class' => 'col-span-1'
            ]
        ];
    }

    /**
     * Build the audit widget (fixed, always visible)
     */
    private function buildAuditWidget(): array
    {
        $today = now()->startOfDay();
        $sevenDaysAgo = now()->subDays(7)->startOfDay();

        // CRUD counters
        $creates = DB::table('activity_log')
            ->where('event', 'created')
            ->where('created_at', '>=', $today)
            ->count();

        $updates = DB::table('activity_log')
            ->where('event', 'updated')
            ->where('created_at', '>=', $today)
            ->count();

        $deletes = DB::table('activity_log')
            ->where('event', 'deleted')
            ->where('created_at', '>=', $today)
            ->count();

        // Failed login attempts (last day)
        $failedLogins = DB::table('activity_log')
            ->where('description', 'like', '%failed%')
            ->where('description', 'like', '%login%')
            ->where('created_at', '>=', $today)
            ->count();

        // Potential intrusion attempts (multiple failures in short time)
        $suspiciousAttempts = DB::table('activity_log')
            ->select('causer_id')
            ->where('description', 'like', '%failed%')
            ->where('created_at', '>=', now()->subHours(1))
            ->groupBy('causer_id')
            ->havingRaw('count(*) > 3')
            ->get()
            ->count(); // The count() here is performed on PHP Collection to prevent SQL errors

        return [
            'type' => 'audit',
            'title' => 'dashboard.audit.title',
            'cards' => [
                [
                    'label' => 'dashboard.audit.card.creations',
                    'icon' => '➕',
                    'value' => $creates,
                    'color' => 'green',
                    'period' => 'dashboard.audit.period.today'
                ],
                [
                    'label' => 'dashboard.audit.card.updates',
                    'icon' => '✏️',
                    'value' => $updates,
                    'color' => 'blue',
                    'period' => 'dashboard.audit.period.today'
                ],
                [
                    'label' => 'dashboard.audit.card.deletions',
                    'icon' => '🗑️',
                    'value' => $deletes,
                    'color' => 'orange',
                    'period' => 'dashboard.audit.period.today'
                ],
                [
                    'label' => 'dashboard.audit.card.failed.logins',
                    'icon' => '⚠️',
                    'value' => $failedLogins,
                    'color' => 'warning',
                    'period' => 'dashboard.audit.period.today'
                ],
                [
                    'label' => 'dashboard.audit.card.suspicious',
                    'icon' => '🚨',
                    'value' => $suspiciousAttempts,
                    'color' => 'danger',
                    'period' => 'dashboard.audit.period.last.hour'
                ]
            ]
        ];
    }

    /**
     * Discover all generated configuration classes
     */
    private function discoverWidgets(): array
    {
        $widgetsPath = app_path('Dashboard/Widgets');
        $widgets = [];

        if (!File::exists($widgetsPath)) {
            return [];
        }

        foreach (File::allFiles($widgetsPath) as $file) {
            $className = 'App\\Dashboard\\Widgets\\' . $file->getFilenameWithoutExtension();
            if ($this->isValidModel($className) && class_exists($className)) {
                $widgets[] = new $className();
            }
        }

        return $widgets;
    }

    /**
     * Rank widgets based on model updates
     */
    private function rankWidgets(array $widgets): array
    {
        $ranked = [];
        $sevenDaysAgo = now()->subDays(7);

        foreach ($widgets as $widget) {
            $modelClass = $widget->model;

            // PROTECTION: Ensures independence if model doesn't exist physically
            if (!$this->isValidModel($modelClass)) {
                continue;
            }

            try {
                $recentCount = $modelClass::where('created_at', '>=', $sevenDaysAgo)->count();
                $ranked[] = [
                    'instance' => $widget,
                    'temperature' => $recentCount
                ];
            } catch (\Throwable $e) { // Changed to Throwable
                continue;
            }
        }

        // Sort by highest temperature
        usort($ranked, fn($a, $b) => $b['temperature'] <=> $a['temperature']);

        return $ranked;
    }

    /**
     * Check if a mapped class/model actually exists as a file in the system
     * Prevents Composer from breaking by trying to load non-existent files
     */
    private function isValidModel(?string $modelClass): bool
    {
        if (empty($modelClass)) {
            return false;
        }

        // If the class is already loaded in memory by some other request, it is safe
        if (class_exists($modelClass, false)) {
            return true;
        }

        // If it is a standard Laravel model (App\Models\...), verify its physical path
        if (str_starts_with($modelClass, 'App\\')) {
            $relativePath = str_replace(['App\\', '\\'], ['', '/'], $modelClass) . '.php';
            return file_exists(app_path($relativePath));
        }

        return false;
    }
}