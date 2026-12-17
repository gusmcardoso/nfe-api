<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Emitente;
use App\Models\Produto;
use App\Models\RegraTributaria;
use Illuminate\Database\Seeder;

/**
 * ATENÇÃO: dados fictícios, só para testar em homologação.
 * Os códigos de imposto NÃO foram conferidos por contador e não servem de referência.
 */
class DadosDeExemploSeeder extends Seeder
{
    public function run(): void
    {
        $usaCsosn = Emitente::query()->firstOrFail()->crt->usaCsosn();

        $regra = RegraTributaria::firstOrCreate(['nome' => 'EXEMPLO - venda sem imposto destacado']);

        $regra->vigencias()->firstOrCreate(['valida_desde' => '2026-01-01'], [
            'cfop_interno' => '5102',
            'cfop_interestadual' => '6102',
            'icms_cst' => $usaCsosn ? null : '41',
            'icms_csosn' => $usaCsosn ? '102' : null,
            'pis_cst' => '08',
            'cofins_cst' => '08',
            'conferida_pelo_contador' => false,
        ]);

        foreach ([
            ['codigo' => 'EX-001', 'descricao' => 'RACAO DE EXEMPLO 25KG', 'ncm' => '23099010', 'unidade' => 'SC', 'preco_centavos' => 8990],
            ['codigo' => 'EX-002', 'descricao' => 'BALDE DE EXEMPLO 12L', 'ncm' => '39249000', 'unidade' => 'UN', 'preco_centavos' => 2350],
        ] as $produto) {
            Produto::updateOrCreate(['codigo' => $produto['codigo']], [...$produto, 'regra_tributaria_id' => $regra->id]);
        }
    }
}
