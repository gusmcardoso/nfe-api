<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProdutoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['codigo', 'descricao', 'ncm', 'unidade', 'origem', 'preco_centavos', 'regra_tributaria_id'])]
class Produto extends Model
{
    /** @use HasFactory<ProdutoFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['origem' => 0];

    /** @return BelongsTo<RegraTributaria, $this> */
    public function regraTributaria(): BelongsTo
    {
        return $this->belongsTo(RegraTributaria::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['origem' => 'integer', 'preco_centavos' => 'integer', 'regra_tributaria_id' => 'integer'];
    }
}
