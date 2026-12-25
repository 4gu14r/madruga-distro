<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductCatalogSeeder extends Seeder
{
    /**
     * Recipes were transcribed only where every stock-controlled component
     * can be matched to one unambiguous product in the source catalog.
     *
     * "Copo" is intentionally omitted: it has no product/SKU in the workbook.
     */
    private const COMBO_COMPONENTS = [
        "Combo Gold Label (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)" => [
            ['category' => 'Whisky', 'name' => 'Gold Label', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
            ['category' => 'Água', 'name' => 'Agua DuCoco 1l', 'quantity' => 1],
        ],
        "Combo Red Label (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)" => [
            ['category' => 'Whisky', 'name' => 'Red Label', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
            ['category' => 'Água', 'name' => 'Agua DuCoco 1l', 'quantity' => 1],
        ],
        "Combo Chivas (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)" => [
            ['category' => 'Whisky', 'name' => 'Chivas', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
            ['category' => 'Água', 'name' => 'Agua DuCoco 1l', 'quantity' => 1],
        ],
        "Combo Buchana's (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)" => [
            ['category' => 'Whisky', 'name' => "Buchana's", 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
            ['category' => 'Água', 'name' => 'Agua DuCoco 1l', 'quantity' => 1],
        ],
        "Combo Old Parr (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)" => [
            ['category' => 'Whisky', 'name' => 'Old Parr', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
            ['category' => 'Água', 'name' => 'Agua DuCoco 1l', 'quantity' => 1],
        ],
        "Combo Tanqueray (5 red bull + 1 gelo 2kg)" => [
            ['category' => 'Gin', 'name' => 'Tanqueray', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
        "Combo White Horse (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)" => [
            ['category' => 'Whisky', 'name' => 'White Horse', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
            ['category' => 'Água', 'name' => 'Agua DuCoco 1l', 'quantity' => 1],
        ],
        "Combo Absolut (5 red bull + 1 gelo 2kg)" => [
            ['category' => 'Vodka', 'name' => 'Absolut 1L', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
        "Combo Orloff (1 Baly, copo, 1 gelo de 2kg)" => [
            ['category' => 'Vodka', 'name' => 'Orloff', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Baly 2l', 'quantity' => 1],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
        "Combo Beefeater (5 red bull + 1 gelo 2kg)" => [
            ['category' => 'Gin', 'name' => 'Beefeater', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
        "Combo Bombay (5 red bull + 1 gelo 2kg)" => [
            ['category' => 'Gin', 'name' => 'Bombay', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Red Bull', 'quantity' => 5],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
        "Combo Taiga (1 Baly, copo, 1 gelo de 2kg)" => [
            ['category' => 'Vodka', 'name' => 'Taiga', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Baly 2l', 'quantity' => 1],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
        "Combo Smirnoff (1Baly, copo, gelo de 2kg)" => [
            ['category' => 'Vodka', 'name' => 'Smirnoff', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Baly 2l', 'quantity' => 1],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
        "Combo Rock's (1 Baly, copo, 1 gelo 2kg)" => [
            ['category' => 'Gin', 'name' => "Rock's", 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Baly 2l', 'quantity' => 1],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
        "Combo Kriskof  (1 Baly, copo, 1 gelo 2kg)" => [
            ['category' => 'Vodka', 'name' => 'Kriskof', 'quantity' => 1],
            ['category' => 'Energético', 'name' => 'Baly 2l', 'quantity' => 1],
            ['category' => 'Gelo', 'name' => 'Gelo 2kg', 'quantity' => 1],
        ],
    ];

    private const UNRESOLVED_COMBO_NOTES = [
        "Combo Jack Daniel's (5 red bull + 1 gelo 2kg + 1 água de coco de 1l)"
            => "A planilha tem Jack Daniel's Maça Verde e Jack Daniel's Tradicional; confirme qual compõe o combo.",
    ];

    public function run(): void
    {
        $rows = $this->loadRows();
        $productsToImport = [];
        $missingSalePrice = [];
        $manuallyExcluded = [];
        $seen = [];

        foreach ($rows as $row) {
            $sourceRow = (int) $row['source_row'];
            $enabled = trim($row['import_enabled']);

            if (! in_array($enabled, ['0', '1'], true)) {
                throw new RuntimeException("Valor import_enabled inválido na linha {$sourceRow} da planilha.");
            }

            if ($enabled === '0') {
                $manuallyExcluded[] = $row;
                continue;
            }

            $categoryName = trim($row['category']);
            $productName = trim($row['name']);

            if ($categoryName === '' || $productName === '') {
                throw new RuntimeException("Categoria ou produto vazio na linha {$sourceRow} da planilha.");
            }

            $key = $this->catalogKey($categoryName, $productName);

            if (isset($seen[$key])) {
                throw new RuntimeException("Produto duplicado na mesma categoria na linha {$sourceRow}: {$productName}.");
            }

            $seen[$key] = true;

            $salePrice = trim($row['sale_price']);

            if ($salePrice === '') {
                $missingSalePrice[] = $row;
                continue;
            }

            if (! is_numeric($salePrice) || (float) $salePrice <= 0) {
                throw new RuntimeException("Preço de venda inválido na linha {$sourceRow}: {$productName}.");
            }

            $purchasePrice = trim($row['purchase_price']);

            if ($purchasePrice !== '' && (! is_numeric($purchasePrice) || (float) $purchasePrice < 0)) {
                throw new RuntimeException("Preço de compra inválido na linha {$sourceRow}: {$productName}.");
            }

            $productsToImport[] = [
                'source_row' => $sourceRow,
                'category' => $categoryName,
                'name' => $productName,
                'purchase_price' => $purchasePrice === '' ? null : number_format((float) $purchasePrice, 2, '.', ''),
                'sale_price' => number_format((float) $salePrice, 2, '.', ''),
            ];
        }

        if ($productsToImport === []) {
            throw new RuntimeException('Nenhum produto válido foi encontrado no catálogo.');
        }

        $result = DB::transaction(function () use ($productsToImport): array {
            $categories = [];
            $products = [];

            foreach (array_unique(array_column($productsToImport, 'category')) as $categoryName) {
                $category = Category::withTrashed()
                    ->where('name', $categoryName)
                    ->first();

                if (! $category) {
                    $category = Category::create(['name' => $categoryName]);
                } elseif ($category->trashed()) {
                    $category->restore();
                }

                $categories[$categoryName] = $category;
            }

            foreach ($productsToImport as $row) {
                $category = $categories[$row['category']];
                $product = Product::withTrashed()
                    ->where('category_id', $category->id)
                    ->where('name', $row['name'])
                    ->first();

                if (! $product) {
                    $product = new Product([
                        'category_id' => $category->id,
                        'name' => $row['name'],
                    ]);
                }

                $wasTrashed = $product->trashed();

                $product->fill([
                    'purchase_price' => $row['purchase_price'],
                    'sale_price' => $row['sale_price'],
                ]);
                $product->save();

                if ($wasTrashed) {
                    $product->restore();
                }

                $products[$this->catalogKey($row['category'], $row['name'])] = $product;
            }

            $componentCount = 0;

            foreach (self::COMBO_COMPONENTS as $comboName => $components) {
                $combo = $products[$this->catalogKey('Combo', $comboName)] ?? null;

                if (! $combo) {
                    continue;
                }

                $resolvedComponents = [];

                foreach ($components as $component) {
                    $componentProduct = $products[$this->catalogKey($component['category'], $component['name'])] ?? null;

                    if (! $componentProduct) {
                        throw new RuntimeException(
                            "Componente não encontrado para {$comboName}: {$component['name']} ({$component['category']})."
                        );
                    }

                    if ($componentProduct->isCombo()) {
                        throw new RuntimeException("Um combo não pode ser componente de outro combo: {$component['name']}.");
                    }

                    $resolvedComponents[] = [
                        'component_id' => $componentProduct->id,
                        'quantity' => $component['quantity'],
                    ];
                }

                $combo->components()->delete();

                foreach ($resolvedComponents as $component) {
                    $combo->components()->create($component);
                    $componentCount++;
                }
            }

            return [
                'category_count' => count($categories),
                'product_count' => count($products),
                'component_count' => $componentCount,
            ];
        });

        $this->command?->info(
            "Catálogo cadastrado: {$result['category_count']} categorias, {$result['product_count']} produtos e {$result['component_count']} componentes de combos."
        );

        foreach ($missingSalePrice as $row) {
            $this->command?->warn(
                "Ignorado (sem preço de venda) — linha {$row['source_row']}: {$row['name']}."
            );
        }

        foreach ($manuallyExcluded as $row) {
            $note = trim($row['review_note']);
            $this->command?->warn(
                "Excluído para revisão — linha {$row['source_row']}: {$row['name']}. {$note}"
            );
        }

        $importedComboNames = array_column(
            array_filter($productsToImport, static fn (array $row): bool => $row['category'] === 'Combo'),
            'name'
        );

        foreach (self::UNRESOLVED_COMBO_NOTES as $comboName => $note) {
            if (in_array($comboName, $importedComboNames, true)) {
                $this->command?->warn("Composição não configurada — {$comboName}. {$note}");
            }
        }

        $this->command?->comment('Nenhum registro de estoque foi criado ou alterado.');
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function loadRows(): array
    {
        $path = database_path('seeders/data/product_catalog.csv');
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Não foi possível abrir o arquivo do catálogo: {$path}");
        }

        try {
            $headers = fgetcsv($handle, null, ',', '"', '');
            $expectedHeaders = [
                'source_row',
                'category',
                'name',
                'purchase_price',
                'sale_price',
                'import_enabled',
                'review_note',
            ];

            if ($headers !== $expectedHeaders) {
                throw new RuntimeException('O cabeçalho do arquivo product_catalog.csv não corresponde ao formato esperado.');
            }

            $rows = [];

            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if ($values === [null]) {
                    continue;
                }

                if (count($values) !== count($headers)) {
                    throw new RuntimeException('Foi encontrada uma linha inválida no arquivo product_catalog.csv.');
                }

                $rows[] = array_combine($headers, $values);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function catalogKey(string $category, string $name): string
    {
        return mb_strtolower(trim($category))."\0".mb_strtolower(trim($name));
    }
}
