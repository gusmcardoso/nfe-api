<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\RegraTributaria;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RegraTributaria */
class RegraTributariaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'nome' => $this->nome];
    }
}
