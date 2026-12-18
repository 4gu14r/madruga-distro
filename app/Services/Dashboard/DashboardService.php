<?php

namespace App\Services\Dashboard;

use App\Models\Product;
use App\Models\Stock;
use App\Models\Transition;
use App\Models\TransitionItem;
use App\Services\Stock\LowStockService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    const LOW_STOCK_THRESHOLD = LowStockService::THRESHOLD;
    const DEAD_STOCK_DAYS = 30;
    const TREND_DAYS = 14;
    const SUPPLIER_WINDOW_DAYS = 30;

    public function build(): array
    {
        return [
            'kpis' => $this->buildKpis(),
            'movement_trend' => $this->movementTrend(),
            'top_suppliers' => $this->topSuppliers(),
            'top_selling' => $this->topSellingProducts(),
            'least_selling' => $this->leastSellingProducts(),
            'revenue' => $this->transitionEvolution('SALE'),
            'spending' => $this->transitionEvolution('PURCHASE'),
        ];
    }

    private function transitionEvolution(string $type): array
    {
        $sevenDaysAgo = now()->subDays(6)->startOfDay();

        $weeklyRows = Transition::query()
            ->selectRaw('DATE(created_at) AS day, SUM(subtotal) AS total')
            ->where('created_at', '>=', $sevenDaysAgo)
            ->where('type', $type)
            ->whereNull('deleted_at')
            ->groupByRaw('DATE(created_at)')
            ->get();

        $weeklyLabels = [];
        $weeklyValues = [];

        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $dateString = $date->toDateString();

            $weeklyLabels[] = $date->translatedFormat('D d/m');

            $dayMatch = $weeklyRows->firstWhere('day', $dateString);
            $weeklyValues[] = $dayMatch ? round((float) $dayMatch->total, 2) : 0;
        }

        $sixMonthsAgo = now()->subMonths(5)->startOfMonth();
        $driver = DB::connection()->getDriverName();

        [$yearExpression, $monthExpression] = match ($driver) {
            'pgsql' => ['EXTRACT(YEAR FROM created_at)', 'EXTRACT(MONTH FROM created_at)'],
            'sqlite' => [
                "CAST(strftime('%Y', created_at) AS INTEGER)",
                "CAST(strftime('%m', created_at) AS INTEGER)",
            ],
            'mysql', 'mariadb' => ['YEAR(created_at)', 'MONTH(created_at)'],
            default => throw new \RuntimeException("Unsupported dashboard database driver: {$driver}"),
        };

        $monthlyRows = Transition::query()
            ->selectRaw("{$yearExpression} AS year, {$monthExpression} AS month, SUM(subtotal) AS total")
            ->where('created_at', '>=', $sixMonthsAgo)
            ->where('type', $type)
            ->whereNull('deleted_at')
            ->groupByRaw("{$yearExpression}, {$monthExpression}")
            ->get();

        $monthlyLabels = [];
        $monthlyValues = [];

        for ($i = 5; $i >= 0; $i--) {
            $monthDate = now()->subMonths($i);
            $monthlyLabels[] = $monthDate->translatedFormat('M/Y');

            $monthMatch = $monthlyRows->first(function ($row) use ($monthDate) {
                return (int) $row->year === $monthDate->year
                    && (int) $row->month === $monthDate->month;
            });

            $monthlyValues[] = $monthMatch ? round((float) $monthMatch->total, 2) : 0;
        }

        return [
            'weekly' => [
                'labels' => $weeklyLabels,
                'values' => $weeklyValues,
            ],
            'monthly' => [
                'labels' => $monthlyLabels,
                'values' => $monthlyValues,
            ],
        ];
    }

    private function averageCostSubquery()
    {
        return TransitionItem::query()
            ->join('transitions', 'transitions.id', '=', 'transition_items.transition_id')
            ->where('transitions.type', 'PURCHASE')
            ->whereNull('transitions.deleted_at')
            ->select('transition_items.product_id', DB::raw('AVG(transition_items.unit_price) as avg_cost'))
            ->groupBy('transition_items.product_id');
    }

    private function deadStockQuery()
    {
        $threshold = now()->subDays(self::DEAD_STOCK_DAYS);

        $lastMovement = TransitionItem::query()
            ->select('product_id', DB::raw('MAX(created_at) as last_moved'))
            ->groupBy('product_id');

        return Product::query()
            ->whereNull('products.deleted_at')
            ->leftJoinSub($lastMovement, 'movement', function ($join) {
                $join->on('products.id', '=', 'movement.product_id');
            })
            ->where(function ($query) use ($threshold) {
                $query->where('movement.last_moved', '<', $threshold)
                    ->orWhereNull('movement.last_moved');
            });
    }

    private function buildKpis(): array
    {
        $stockValue = Stock::query()
            ->joinSub($this->averageCostSubquery(), 'costs', function ($join) {
                $join->on('stocks.product_id', '=', 'costs.product_id');
            })
            ->sum(DB::raw('stocks.quantity * costs.avg_cost'));

        $lowStockCount = app(LowStockService::class)->count();
        $recentTransitions = Transition::where('created_at', '>=', now()->subDays(7))->count();

        $activeSuppliers = Transition::where('type', 'PURCHASE')
            ->where('created_at', '>=', now()->subDays(self::SUPPLIER_WINDOW_DAYS))
            ->whereNotNull('supplier_id')
            ->distinct('supplier_id')
            ->count('supplier_id');

        $deadStockCount = $this->deadStockQuery()->count('products.id');

        return [
            'stock_value' => round($stockValue ?? 0, 2),
            'low_stock_count' => $lowStockCount,
            'low_stock_threshold' => self::LOW_STOCK_THRESHOLD,
            'recent_transitions' => $recentTransitions,
            'active_suppliers' => $activeSuppliers,
            'dead_stock_count' => $deadStockCount,
            'dead_stock_days' => self::DEAD_STOCK_DAYS,
        ];
    }

    private function movementTrend(): array
    {
        $since = now()->subDays(self::TREND_DAYS - 1)->startOfDay();

        $rows = Transition::query()
            ->selectRaw('DATE(created_at) AS day, type, COUNT(*) AS total')
            ->where('created_at', '>=', $since)
            ->whereIn('type', ['PURCHASE', 'SALE'])
            ->groupByRaw('DATE(created_at), type')
            ->get();

        $days = collect(range(0, self::TREND_DAYS - 1))
            ->map(fn ($index) => $since->copy()->addDays($index)->toDateString());

        $purchases = $days->map(fn ($day) => (int) optional(
            $rows->first(fn ($row) => $row->day === $day && $row->type === 'PURCHASE')
        )->total);

        $sales = $days->map(fn ($day) => (int) optional(
            $rows->first(fn ($row) => $row->day === $day && $row->type === 'SALE')
        )->total);

        return [
            'labels' => $days->map(fn ($day) => Carbon::parse($day)->format('d/m'))->toArray(),
            'purchases' => $purchases->toArray(),
            'sales' => $sales->toArray(),
        ];
    }

    private function topSuppliers(int $limit = 5): array
    {
        $rows = Transition::query()
            ->join('suppliers', 'suppliers.id', '=', 'transitions.supplier_id')
            ->whereNull('suppliers.deleted_at')
            ->where('transitions.type', 'PURCHASE')
            ->where('transitions.created_at', '>=', now()->subDays(self::SUPPLIER_WINDOW_DAYS))
            ->select('suppliers.name', DB::raw('SUM(transitions.subtotal) as total'))
            ->groupBy('suppliers.id', 'suppliers.name')
            ->orderByDesc('total')
            ->limit($limit)
            ->get();

        return [
            'labels' => $rows->pluck('name')->toArray(),
            'values' => $rows->pluck('total')->map(fn ($value) => round($value, 2))->toArray(),
        ];
    }

    private function sellingProducts(int $limit, string $direction): array
    {
        return TransitionItem::query()
            ->join('transitions', 'transitions.id', '=', 'transition_items.transition_id')
            ->join('products', 'products.id', '=', 'transition_items.product_id')
            ->where('transitions.type', 'SALE')
            ->whereNull('transitions.deleted_at')
            ->whereNull('transition_items.parent_item_id')
            ->whereNull('products.deleted_at')
            ->where('transitions.created_at', '>=', now()->subDays(self::TREND_DAYS))
            ->select(
                'products.name',
                DB::raw('SUM(transition_items.quantity) as quantity_sold'),
                DB::raw('SUM(transition_items.quantity * transition_items.unit_price) as revenue')
            )
            ->groupBy('products.id', 'products.name')
            ->orderBy('quantity_sold', $direction)
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'quantity_sold' => (int) $row->quantity_sold,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->toArray();
    }

    private function topSellingProducts(int $limit = 5): array
    {
        return $this->sellingProducts($limit, 'desc');
    }

    private function leastSellingProducts(int $limit = 5): array
    {
        return $this->sellingProducts($limit, 'asc');
    }
}
