<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\RegraTributariaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nome'])]
class RegraTributaria extends Model
{
    /** @use HasFactory<RegraTributariaFactory> */
    use HasFactory;

    protected $table = 'regras_tributarias';

    /** @return HasMany<RegraVigencia, $this> */
    public function vigencias(): HasMany
    {
        return $this->hasMany(RegraVigencia::class);
    }

    /** A vigência mais recente que já começou no dia informado; null se não houver. */
    public function vigenteEm(CarbonInterface $data): ?RegraVigencia
    {
        return $this->vigencias()
            ->where('valida_desde', '<=', $data->toDateString())
            ->orderByDesc('valida_desde')
            ->first();
    }
}
