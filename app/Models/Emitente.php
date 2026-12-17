<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RegimeTributario;
use Database\Factories\EmitenteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property RegimeTributario $crt */
#[Fillable([
    'cnpj', 'inscricao_estadual', 'razao_social', 'nome_fantasia', 'crt', 'logradouro', 'numero',
    'complemento', 'bairro', 'municipio', 'codigo_municipio', 'uf', 'cep', 'telefone',
])]
class Emitente extends Model
{
    /** @use HasFactory<EmitenteFactory> */
    use HasFactory;

    /** @return HasMany<Numeracao, $this> */
    public function numeracoes(): HasMany
    {
        return $this->hasMany(Numeracao::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['crt' => RegimeTributario::class];
    }
}
