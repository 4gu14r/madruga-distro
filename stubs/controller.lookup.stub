<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

/**
 * Generic CRUD endpoint for "lookup" modules (auxiliary/foreign tables such as
 * Category, Brand, Status...) generated with `php artisan make:module X --lookup`.
 *
 * One controller serves every lookup module, resolved through config/lookups.php.
 * This is intentionally light-weight (no policies/requests) since these tables
 * only exist to feed a <SelectCreatable> field on another module's form. If a
 * given lookup table needs stricter permissions, add your own check in
 * resolve() or override authorize() below.
 */
class LookupController extends Controller
{
    public function index(string $key, Request $request): JsonResponse
    {
        $lookup = $this->resolve($key);

        $search = trim((string) $request->query('q', ''));
        $limit = (int) $request->query('limit', 20);
        $limit = $limit > 0 && $limit <= 100 ? $limit : 20;

        $model = $lookup['model'];
        $display = $lookup['display'];

        $items = $model::query()
            ->when($search !== '', fn ($query) => $query->where($display, 'like', "%{$search}%"))
            ->orderBy($display)
            ->limit($limit)
            ->get(['id', $display]);

        return response()->json([
            'data' => $items->map(fn ($item) => [
                'id'    => $item->id,
                'label' => $item->{$display},
            ]),
        ]);
    }

    public function store(string $key, Request $request): JsonResponse
    {
        $lookup = $this->resolve($key);
        $model = $lookup['model'];
        $display = $lookup['display'];
        $table = $lookup['table'];

        $validator = Validator::make($request->all(), [
            'value' => [
                'required',
                'string',
                'max:255',
                Rule::unique($table, $display)->whereNull('deleted_at'),
            ],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $item = $model::create([$display => $request->input('value')]);

        return response()->json([
            'data' => ['id' => $item->id, 'label' => $item->{$display}],
        ], 201);
    }

    public function destroy(string $key, int|string $id): JsonResponse
    {
        $lookup = $this->resolve($key);
        $model = $lookup['model'];

        $item = $model::query()->findOrFail($id);

        try {
            $item->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'Não é possível excluir este item porque ele está em uso.',
            ], 409);
        }

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array{model: class-string<\Illuminate\Database\Eloquent\Model>, table: string, display: string, label: string}
     */
    private function resolve(string $key): array
    {
        $lookup = config("lookups.{$key}");

        abort_if(!$lookup, 404, "Unknown lookup module [{$key}].");

        return $lookup;
    }
}
