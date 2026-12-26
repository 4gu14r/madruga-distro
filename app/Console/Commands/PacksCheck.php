<?php

namespace App\Console\Commands;

use App\Services\Stock\PackConversion;
use Illuminate\Console\Command;

/**
 * Confere as conversões de embalagem cadastradas nos produtos e as regras legadas.
 * Somente leitura: não grava nada.
 */
class PacksCheck extends Command
{
    protected $signature = 'packs:check';

    protected $description = 'Mostra quais embalagens estão ligadas a produtos avulsos e quais regras legadas continuam pendentes';

    public function handle(PackConversion $conversion): int
    {
        $report = $conversion->report();

        $this->info('Embalagens com conversão configurada: ' . count($report['converted']));
        $this->table(
            ['Pacote', 'Unidades', 'Unidade avulsa'],
            array_map(fn ($row) => [$row['pack'], $row['units'], $row['unit']], $report['converted'])
        );

        if ($report['no_quantity']) {
            $this->warn('Regra legada com produto correspondente, mas SEM quantidade em units_per_pack (não converte):');
            $this->table(['Pacote', 'Unidade avulsa'], array_map(fn ($r) => [$r['pack'], $r['unit']], $report['no_quantity']));
        }

        if ($report['no_unit']) {
            $this->warn('Regra legada SEM produto avulso correspondente (não converte). Confira o cadastro ou os overrides:');
            $this->table(['Pacote'], array_map(fn ($r) => [$r['pack']], $report['no_unit']));
        }

        if ($report['ambiguous']) {
            $this->warn('Regra legada com mais de um produto avulso possível (ambíguo, não converte). Confira os overrides:');
            $this->table(['Pacote', 'Unidades candidatas'], array_map(fn ($r) => [$r['pack'], implode(' | ', $r['units'])], $report['ambiguous']));
        }

        return self::SUCCESS;
    }
}
