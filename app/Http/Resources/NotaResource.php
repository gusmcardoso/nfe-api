<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Nota;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Nota */
class NotaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'estado' => $this->estado->value,
            'serie' => $this->serie,
            'numero' => $this->numero,
            'chave' => $this->chave,
            'protocolo' => $this->protocolo,
            'codigo_sefaz' => $this->cstat,
            'motivo' => $this->motivo,
            'total_produtos_centavos' => $this->total_produtos_centavos,
            'desconto_centavos' => $this->desconto_centavos,
            'total_centavos' => $this->total_centavos,
            'criada_em' => $this->created_at?->toIso8601ZuluString(),
            'autorizada_em' => $this->autorizada_em?->toIso8601ZuluString(),
        ];
    }
}
