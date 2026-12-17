<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Produto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Produto */
class ProdutoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'descricao' => $this->descricao,
            'ncm' => $this->ncm,
            'unidade' => $this->unidade,
            'origem' => $this->origem,
            'preco_centavos' => $this->preco_centavos,
            'regra_tributaria_id' => $this->regra_tributaria_id,
        ];
    }
}
