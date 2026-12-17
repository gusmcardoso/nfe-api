<?php

declare(strict_types=1);

use App\Models\Emitente;
use App\Models\Produto;
use App\Models\RegraTributaria;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EmitenteSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    config(['nfe.serie' => 880, 'nfe.emitente' => [...Emitente::factory()->raw(), 'crt' => '1']]);
});

it('cria o emitente a partir da configuração e pode rodar de novo', function () {
    $this->seed(DatabaseSeeder::class);
    Emitente::sole()->numeracoes()->update(['proximo_numero' => 37]);
    $this->seed(DatabaseSeeder::class);

    expect(Emitente::sole()->razao_social)->toBe('LOJA EXEMPLO LTDA')
        ->and(Emitente::sole()->numeracoes()->sole()->proximo_numero)->toBe(37) // não voltou para 1
        ->and(Produto::count())->toBe(2);
});

it('não cria emitente com CNPJ inválido', function () {
    config(['nfe.emitente.cnpj' => '11222333000199']);

    $this->seed(EmitenteSeeder::class);
})->throws(ValidationException::class);

it('usa a vigência do dia da venda', function () {
    $regra = RegraTributaria::factory()
        ->comVigencia('2026-01-01', ['icms_csosn' => '102'])
        ->comVigencia('2027-01-01', ['icms_csosn' => '500'])
        ->create();

    expect($regra->vigenteEm(Carbon::parse('2025-12-31')))->toBeNull()
        ->and($regra->vigenteEm(Carbon::parse('2026-12-31'))?->icms_csosn)->toBe('102')
        ->and($regra->vigenteEm(Carbon::parse('2027-01-01'))?->icms_csosn)->toBe('500');
});

it('o banco recusa regra com CST e CSOSN juntos', function () {
    RegraTributaria::factory()->comVigencia(dados: ['icms_cst' => '41', 'icms_csosn' => '102'])->create();
})->throws(QueryException::class, 'cst_ou_csosn');

it('o banco recusa IBS e CBS pela metade', function () {
    RegraTributaria::factory()->comVigencia(dados: ['ibscbs_cst' => '000'])->create();
})->throws(QueryException::class, 'ibscbs_completo');

it('recusa série reservada pela SEFAZ', function (int $serie) {
    config(['nfe.serie' => $serie]);

    $this->seed(EmitenteSeeder::class);
})->with([0, 890, 900])->throws(InvalidArgumentException::class);
