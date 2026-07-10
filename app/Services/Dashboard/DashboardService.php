<?php

namespace App\Services\Dashboard;

use App\Models\Product;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\Transition;
use App\Models\TransitionItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    // TODO: replace with a real `minimum_quantity` column on products/stocks once it exists.
    const LOW_STOCK_THRESHOLD = 5;
    const DEAD_STOCK_DAYS = 30;
    const TREND_DAYS = 14;
    const SUPPLIER_WINDOW_DAYS = 30;

    public function build(): array
    {
        return [
            'kpis' => $this->buildKpis(),
            'stock_by_category' => $this->stockByCategory(),
            'movement_trend' => $this->movementTrend(),
            'top_suppliers' => $this->topSuppliers(),
            'low_stock' => $this->lowStockAlerts(),
            'dead_stock' => $this->deadStock(),
        ];
    }

    /**
     * Average price paid per product across active (non soft-deleted) purchase items.
     * Used as a cost proxy since products has no cost/price column.
     */
    private function averageCostSubquery()
    {
        return TransitionItem::query()
            ->join('transitions', 'transitions.id', '=', 'transition_items.transition_id')
            ->where('transitions.type', 'PURCHASE')
            ->whereNull('transitions.deleted_at')
            ->select('transition_items.product_id', DB::raw('AVG(transition_items.unit_price) as avg_cost'))
            ->groupBy('transition_items.product_id');
    }

    private function buildKpis(): array
    {
        $stockValue = Stock::query()
            ->joinSub($this->averageCostSubquery(), 'costs', function ($join) {
                $join->on('stocks.product_id', '=', 'costs.product_id');
            })
            ->sum(DB::raw('stocks.quantity * costs.avg_cost'));

        $lowStockCount = Stock::where('quantity', '<=', self::LOW_STOCK_THRESHOLD)->count();

        $recentTransitions = Transition::where('created_at', '>=', now()->subDays(7))->count();

        $activeSuppliers = Transition::where('type', 'PURCHASE')
            ->where('created_at', '>=', now()->subDays(self::SUPPLIER_WINDOW_DAYS))
            ->whereNotNull('supplier_id')
            ->distinct('supplier_id')
            ->count('supplier_id');

        return [
            'stock_value' => round($stockValue ?? 0, 2),
            'low_stock_count' => $lowStockCount,
            'recent_transitions' => $recentTransitions,
            'active_suppliers' => $activeSuppliers,
        ];
    }

    private function stockByCategory(): array
    {
        $rows = Stock::query()
            ->join('products', 'products.id', '=', 'stocks.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->joinSub($this->averageCostSubquery(), 'costs', function ($join) {
                $join->on('stocks.product_id', '=', 'costs.product_id');
            })
            ->whereNull('products.deleted_at')
            ->whereNull('categories.deleted_at')
            ->select('categories.name', DB::raw('SUM(stocks.quantity * costs.avg_cost) as value'))
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('value')
            ->get();

        return [
            'labels' => $rows->pluck('name')->toArray(),
            'values' => $rows->pluck('value')->map(fn ($v) => round($v, 2))->toArray(),
        ];
    }

    private function movementTrend(): array
    {
        $since = now()->subDays(self::TREND_DAYS - 1)->startOfDay();

        $rows = Transition::query()
            ->select(DB::raw('DATE(created_at) as day'), 'type', DB::raw('COUNT(*) as total'))
            ->where('created_at', '>=', $since)
            ->whereIn('type', ['PURCHASE', 'SALE'])
            ->groupBy('day', 'type')
            ->get();

        $days = collect(range(0, self::TREND_DAYS - 1))
            ->map(fn ($i) => $since->copy()->addDays($i)->toDateString());

        $purchases = $days->map(fn ($day) => (int) optional(
            $rows->first(fn ($r) => $r->day === $day && $r->type === 'PURCHASE')
        )->total);

        $sales = $days->map(fn ($day) => (int) optional(
            $rows->first(fn ($r) => $r->day === $day && $r->type === 'SALE')
        )->total);

        return [
            'labels' => $days->map(fn ($d) => Carbon::parse($d)->format('d/m'))->toArray(),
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
            'values' => $rows->pluck('total')->map(fn ($v) => round($v, 2))->toArray(),
        ];
    }

    private function lowStockAlerts(int $limit = 10): array
    {
        return Stock::query()
            ->join('products', 'products.id', '=', 'stocks.product_id')
            ->whereNull('products.deleted_at')
            ->where('stocks.quantity', '<=', self::LOW_STOCK_THRESHOLD)
            ->orderBy('stocks.quantity')
            ->limit($limit)
            ->get(['products.name', 'stocks.quantity'])
            ->map(fn ($row) => ['name' => $row->name, 'quantity' => $row->quantity])
            ->toArray();
    }

    private function deadStock(int $limit = 10): array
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
            ->where(function ($q) use ($threshold) {
                $q->where('movement.last_moved', '<', $threshold)
                  ->orWhereNull('movement.last_moved');
            })
            ->orderBy('movement.last_moved')
            ->limit($limit)
            ->get(['products.name', 'movement.last_moved'])
            ->map(fn ($row) => [
                'name' => $row->name,
                'days_idle' => $row->last_moved ? now()->diffInDays($row->last_moved) : null,
            ])
            ->toArray();
    }
}