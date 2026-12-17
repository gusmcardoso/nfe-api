<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['emitente_id', 'modelo', 'serie', 'proximo_numero'])]
class Numeracao extends Model
{
    protected $table = 'numeracoes';

    /** @return BelongsTo<Emitente, $this> */
    public function emitente(): BelongsTo
    {
        return $this->belongsTo(Emitente::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['modelo' => 'integer', 'serie' => 'integer', 'proximo_numero' => 'integer'];
    }
}
