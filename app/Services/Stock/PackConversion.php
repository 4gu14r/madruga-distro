<?php

namespace App\Services\Stock;

use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Conversão de pacotes (caixinha/pack/caixa) em unidades avulsas (lata/long neck).
 *
 * As regras ficam em config/pack_conversions.php (veja o cabeçalho daquele arquivo).
 * Esta classe só descobre os pares pacote -> unidade e calcula quantos pacotes abrir;
 * quem grava a abertura é o TransitionItemBuilder (como um Ajuste automático).
 */
class PackConversion
{
    /** @var array<string, mixed> */
    private array $config;

    /** @var array<int, array{pack_id:int, units:int}>|null unitProductId => pacote */
    private ?array $map = null;

    /** @var array<string, array<int, array<string, mixed>>>|null */
    private ?array $report = null;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? (array) config('pack_conversions', []);
    }

    // ------------------------------------------------------------------ normalização

    /**
     * Normaliza um nome: sem acento, minúsculo, volumes colados ("350 ml" -> "350ml"),
     * sem "(8 latas)" e sem pontuação.
     */
    public static function normalize(?string $name): string
    {
        $name = mb_strtolower(Str::ascii((string) $name));

        // "(8 latas)", "(12 un)" etc.: informação de quantidade, não faz parte do nome base.
        $name = preg_replace('/\(\s*\d+\s*(latas?|un\w*|unidades?|garrafas?)\s*\)/u', ' ', $name);

        // "350 ml" -> "350ml", "2 kg" -> "2kg"
        $name = preg_replace('/(\d)\s*(ml|l|kg|g)\b/u', '$1$2', $name);

        $name = preg_replace('/[^a-z0-9]+/u', ' ', $name);

        return trim(preg_replace('/\s+/', ' ', $name));
    }

    /**
     * Remove frases (palavras ou expressões como "long neck") de um nome já normalizado.
     */
    private function stripWords(string $normalized, array $words): string
    {
        foreach ($words as $word) {
            $word = self::normalize($word);

            if ($word === '') {
                continue;
            }

            $normalized = preg_replace('/(?<![a-z0-9])' . preg_quote($word, '/') . '(?![a-z0-9])/u', ' ', $normalized);
        }

        return trim(preg_replace('/\s+/', ' ', $normalized));
    }

    private function containsAny(string $normalized, array $words): bool
    {
        foreach ($words as $word) {
            $word = self::normalize($word);

            if ($word !== '' && preg_match('/(?<![a-z0-9])' . preg_quote($word, '/') . '(?![a-z0-9])/u', $normalized)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nome base: o que sobra do nome sem as palavras de pacote/unidade, com as palavras em ordem alfabética
     * (assim "Brahma Chopp lata 269ml" e "Caixinha Brahma Chopp 269ml" geram a mesma chave).
     */
    private function baseKey(string $normalized): string
    {
        $base = $this->stripWords(
            $normalized,
            array_merge($this->config['pack_words'] ?? [], $this->config['unit_words'] ?? [])
        );

        $tokens = array_values(array_filter(explode(' ', $base)));
        sort($tokens);

        return implode(' ', $tokens);
    }

    // ------------------------------------------------------------------ descoberta dos pares

    /**
     * @return array<string, array<int, array<string, mixed>>>  Relatório completo (usado pelo packs:check)
     */
    public function report(): array
    {
        if ($this->report !== null) {
            return $this->report;
        }

        // Product-configured relationships work across every category and do not rely on names.
        $manualConversions = Product::query()
            ->with('packProduct:id,name')
            ->whereNotNull('pack_product_id')
            ->whereNotNull('units_per_pack')
            ->get(['id', 'name', 'pack_product_id', 'units_per_pack'])
            ->filter(fn (Product $unit) => $unit->packProduct !== null && (int) $unit->units_per_pack > 0)
            ->map(fn (Product $unit) => [
                'pack_id' => (int) $unit->pack_product_id,
                'pack' => $unit->packProduct->name,
                'unit_id' => (int) $unit->id,
                'unit' => $unit->name,
                'units' => (int) $unit->units_per_pack,
            ])
            ->values()
            ->all();

        $manualUnitIds = array_column($manualConversions, 'unit_id');
        $manualPackIds = array_column($manualConversions, 'pack_id');

        // Keep the previous catalog rules as a compatibility fallback for existing installations.
        // A product configured in the form always takes precedence over the legacy name-based rule.
        $categories = array_map([self::class, 'normalize'], $this->config['categories'] ?? []);

        $products = Product::query()
            ->with('category:id,name')
            ->get(['id', 'name', 'category_id'])
            ->filter(fn (Product $p) => in_array(self::normalize($p->category?->name), $categories, true))
            ->reject(fn (Product $p) => in_array((int) $p->id, $manualUnitIds, true)
                || in_array((int) $p->id, $manualPackIds, true));

        $packWords = $this->config['pack_words'] ?? [];
        $unitWords = $this->config['unit_words'] ?? [];

        $packs = [];
        $units = [];

        foreach ($products as $product) {
            $normalized = self::normalize($product->name);
            $entry = ['id' => $product->id, 'name' => $product->name, 'normalized' => $normalized, 'base' => $this->baseKey($normalized)];

            if ($this->containsAny($normalized, $packWords)) {
                $packs[] = $entry;
            } elseif ($this->containsAny($normalized, $unitWords)) {
                $units[] = $entry;
            }
        }

        $report = ['converted' => [], 'no_unit' => [], 'ambiguous' => [], 'no_quantity' => []];
        $overrides = $this->normalizedOverrides();

        foreach ($packs as $pack) {
            $override = $overrides[$pack['normalized']] ?? null;

            if ($override) {
                $matchedUnits = array_values(array_filter($units, fn ($u) => $u['normalized'] === $override['unit']));
            } else {
                $matchedUnits = array_values(array_filter($units, fn ($u) => $pack['base'] !== '' && $u['base'] === $pack['base']));
            }

            if (count($matchedUnits) === 0) {
                $report['no_unit'][] = ['pack' => $pack['name']];
                continue;
            }

            if (count($matchedUnits) > 1) {
                $report['ambiguous'][] = ['pack' => $pack['name'], 'units' => array_column($matchedUnits, 'name')];
                continue;
            }

            $quantity = $override['units'] ?? $this->unitsPerPack($pack['base']);

            if (! $quantity) {
                $report['no_quantity'][] = ['pack' => $pack['name'], 'unit' => $matchedUnits[0]['name']];
                continue;
            }

            $report['converted'][] = [
                'pack_id' => $pack['id'],
                'pack' => $pack['name'],
                'unit_id' => $matchedUnits[0]['id'],
                'unit' => $matchedUnits[0]['name'],
                'units' => $quantity,
            ];
        }

        // Legacy name-based matches must also be unambiguous before they are enabled.
        $byUnit = [];
        foreach ($report['converted'] as $row) {
            $byUnit[$row['unit_id']][] = $row;
        }

        $legacyConverted = [];
        foreach ($byUnit as $rows) {
            if (count($rows) > 1) {
                $report['ambiguous'][] = ['pack' => implode(' / ', array_column($rows, 'pack')), 'units' => [$rows[0]['unit']]];
                continue;
            }

            $legacyConverted[] = $rows[0];
        }

        $report['converted'] = array_merge($manualConversions, $legacyConverted);

        return $this->report = $report;
    }

    /**
     * @return array<string, array{unit:string, units:int}>  pacote normalizado => exceção
     */
    private function normalizedOverrides(): array
    {
        $result = [];

        foreach ($this->config['overrides'] ?? [] as $override) {
            if (empty($override['pack']) || empty($override['unit']) || (int) ($override['units'] ?? 0) <= 0) {
                continue;
            }

            $result[self::normalize($override['pack'])] = [
                'unit' => self::normalize($override['unit']),
                'units' => (int) $override['units'],
            ];
        }

        return $result;
    }

    private function unitsPerPack(string $baseKey): ?int
    {
        $tokens = explode(' ', $baseKey);

        foreach ($this->config['units_per_pack'] ?? [] as $rule) {
            $units = (int) ($rule['units'] ?? 0);
            $needed = array_map([self::class, 'normalize'], $rule['match'] ?? []);

            if ($units > 0 && $needed && ! array_diff($needed, $tokens)) {
                return $units;
            }
        }

        return null;
    }

    /**
     * Mapa unidade => pacote, só com os pares convertíveis.
     *
     * @return array<int, array{pack_id:int, units:int}>
     */
    public function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        $map = [];

        foreach ($this->report()['converted'] as $row) {
            $map[$row['unit_id']] = ['pack_id' => $row['pack_id'], 'units' => $row['units']];
        }

        return $this->map = $map;
    }

    // ------------------------------------------------------------------ planejamento

    /**
     * Calcula quantos pacotes abrir para cobrir o consumo de unidades.
     *
     * @param  array<int, int>  $needs      productId => quantidade consumida (positiva) nesta venda
     * @param  array<int, int>  $available  productId => estoque disponível (já descontado o efeito da própria venda, na edição)
     * @return array{openings: array<int, array{pack_id:int, packs:int, units_per_pack:int}>, unmet: int[], reachable: array<int,int>}
     *         openings  = unitId => pacotes a abrir
     *         unmet     = unidades que NÃO conseguem ser cobertas (nem abrindo pacotes)
     *         reachable = unitId => total que dá para vender (avulsas + pacotes fechados x unidades)
     */
    public function plan(array $needs, array $available): array
    {
        $openings = [];
        $unmet = [];
        $reachable = [];
        $packsLeft = [];

        foreach ($this->map() as $unitId => $pack) {
            $needed = $needs[$unitId] ?? 0;
            $loose = $available[$unitId] ?? 0;

            $packId = $pack['pack_id'];
            $packsLeft[$packId] ??= ($available[$packId] ?? 0) - ($needs[$packId] ?? 0);

            $reachable[$unitId] = max(0, $loose) + max(0, $packsLeft[$packId]) * $pack['units'];

            if ($needed <= $loose) {
                continue;
            }

            $packsNeeded = (int) ceil(($needed - max(0, $loose)) / $pack['units']);

            if ($packsNeeded > $packsLeft[$packId]) {
                $unmet[] = $unitId;
                continue;
            }

            $packsLeft[$packId] -= $packsNeeded;
            $openings[$unitId] = ['pack_id' => $packId, 'packs' => $packsNeeded, 'units_per_pack' => $pack['units']];
        }

        return ['openings' => $openings, 'unmet' => $unmet, 'reachable' => $reachable];
    }
}
