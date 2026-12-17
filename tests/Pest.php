<?php

declare(strict_types=1);

use App\Models\Emitente;
use App\Models\Produto;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Testes de Feature sobem o Laravel e usam o banco, que é desfeito a cada teste.
// Testes de Unit rodam PHP puro, sem framework, e por isso são mais rápidos.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Aqui vários processos usam o banco ao mesmo tempo. Uma transação aberta pelo teste
// seria invisível para os outros, então os dados são gravados e limpos no fim.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concorrencia');

/** Emitente com a série de testes começando no número 1. */
function emitente(): Emitente
{
    $emitente = Emitente::factory()->create();
    $emitente->numeracoes()->create(['modelo' => 55, 'serie' => config()->integer('nfe.serie'), 'proximo_numero' => 1]);

    return $emitente;
}

/**
 * Pedido de nota válido: 2 unidades do produto, pagas em dinheiro.
 *
 * @param  array<string, mixed>  $mudancas
 * @return array<string, mixed>
 */
function pedido(Produto $produto, array $mudancas = []): array
{
    return array_replace([
        'destinatario' => [
            'nome' => 'CLIENTE DE EXEMPLO',
            'documento' => '52998224725', // CPF fictício
            'endereco' => [
                'logradouro' => 'RUA DE EXEMPLO',
                'numero' => '10',
                'bairro' => 'CENTRO',
                'municipio' => 'PALMAS',
                'codigo_municipio' => '1721000',
                'uf' => 'TO',
                'cep' => '77000000',
            ],
        ],
        'itens' => [['produto_id' => $produto->id, 'quantidade' => '2']],
        'pagamentos' => [['forma' => 'dinheiro', 'valor_centavos' => $produto->preco_centavos * 2]],
    ], $mudancas);
}
