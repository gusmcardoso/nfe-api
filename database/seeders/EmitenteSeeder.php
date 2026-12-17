<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\RegimeTributario;
use App\Models\Emitente;
use App\Support\Documento;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** Cria ou atualiza o emitente com os dados do .env. Pode rodar mais de uma vez. */
class EmitenteSeeder extends Seeder
{
    public function run(): void
    {
        $dados = Validator::make(config()->array('nfe.emitente'), [
            'cnpj' => ['required', 'string', function (string $campo, string $valor, Closure $falha): void {
                if (! Documento::cnpjValido($valor)) {
                    $falha('EMITENTE_CNPJ inválido: use 14 caracteres, sem pontuação.');
                }
            }],
            'inscricao_estadual' => ['required', 'regex:/^\d{2,14}$/D'],
            'razao_social' => ['required', 'string', 'max:60'],
            'nome_fantasia' => ['nullable', 'string', 'max:60'],
            'crt' => ['required', Rule::enum(RegimeTributario::class)],
            'logradouro' => ['required', 'string', 'max:60'],
            'numero' => ['required', 'string', 'max:60'],
            'complemento' => ['nullable', 'string', 'max:60'],
            'bairro' => ['required', 'string', 'max:60'],
            'municipio' => ['required', 'string', 'max:60'],
            'codigo_municipio' => ['required', 'digits:7'],
            'uf' => ['required', 'regex:/^[A-Z]{2}$/D'],
            'cep' => ['required', 'digits:8'],
            'telefone' => ['nullable', 'digits_between:6,14'],
        ])->validate();

        $serie = config()->integer('nfe.serie');

        if ($serie < 1 || $serie > 889) {
            throw new InvalidArgumentException('NFE_SERIE deve ficar entre 1 e 889: a SEFAZ reserva as demais.');
        }

        $emitente = Emitente::updateOrCreate(['cnpj' => $dados['cnpj']], $dados);

        // firstOrCreate, e não update: rodar o seeder de novo não pode voltar a numeração.
        $emitente->numeracoes()->firstOrCreate(
            ['modelo' => 55, 'serie' => $serie], // 55 = NF-e
            ['proximo_numero' => 1],
        );
    }
}
