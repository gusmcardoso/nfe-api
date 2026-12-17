<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotaItem extends Model
{
    public $timestamps = false;

    protected $table = 'nota_itens';

    protected $guarded = [];

    /** @return BelongsTo<RegraVigencia, $this> */
    public function regra(): BelongsTo
    {
        return $this->belongsTo(RegraVigencia::class, 'regra_vigencia_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'origem' => 'integer',
            'quantidade' => 'decimal:4',
            'preco_centavos' => 'integer',
            'total_centavos' => 'integer',
            'desconto_centavos' => 'integer',
        ];
    }
}
