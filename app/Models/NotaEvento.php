<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoNota;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property EstadoNota|null $de
 * @property EstadoNota $para
 * @property CarbonImmutable $criado_em
 */
class NotaEvento extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.vO';

    /** @return BelongsTo<Nota, $this> */
    public function nota(): BelongsTo
    {
        return $this->belongsTo(Nota::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['de' => EstadoNota::class, 'para' => EstadoNota::class, 'criado_em' => 'immutable_datetime'];
    }
}
