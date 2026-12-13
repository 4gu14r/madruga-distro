<?php

namespace App\Console\Commands;

use App\Services\Stock\PackConversion;
use Illuminate\Console\Command;

/**
 * Confere config/pack_conversions.php contra os produtos cadastrados.
 * Somente leitura: não grava nada.
 */
class PacksCheck extends Command
{
    protected $signature = 'packs:check';

    protected $description = 'Mostra quais pacotes (caixinha/pack) estão ligados a qual unidade avulsa e quais ficaram sem conversão';

    public function handle(PackConversion $conversion): int
    {
        $report = $conversion->report();

        $this->info('Pacotes com conversão configurada: ' . count($report['converted']));
        $this->table(
            ['Pacote', 'Unidades', 'Unidade avulsa'],
            array_map(fn ($row) => [$row['pack'], $row['units'], $row['unit']], $report['converted'])
        );

        if ($report['no_quantity']) {
            $this->warn('Pacote com unidade correspondente, mas SEM quantidade em units_per_pack (não converte):');
            $this->table(['Pacote', 'Unidade avulsa'], array_map(fn ($r) => [$r['pack'], $r['unit']], $report['no_quantity']));
        }

        if ($report['no_unit']) {
            $this->warn('Pacote SEM unidade avulsa correspondente (não converte). Corrija o nome no cadastro ou use "overrides":');
            $this->table(['Pacote'], array_map(fn ($r) => [$r['pack']], $report['no_unit']));
        }

        if ($report['ambiguous']) {
            $this->warn('Pacote com mais de uma unidade possível (ambíguo, não converte). Use "overrides":');
            $this->table(['Pacote', 'Unidades candidatas'], array_map(fn ($r) => [$r['pack'], implode(' | ', $r['units'])], $report['ambiguous']));
        }

        return self::SUCCESS;
    }
}
