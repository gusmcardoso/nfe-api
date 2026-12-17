<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoEntrega;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property EstadoEntrega $estado
 * @property CarbonImmutable|null $proxima_tentativa_em
 */
class WebhookEntrega extends Model
{
    use HasUuids;

    protected $table = 'webhook_entregas';

    protected $guarded = [];

    /** @return BelongsTo<ClienteApi, $this> */
    public function clienteApi(): BelongsTo
    {
        return $this->belongsTo(ClienteApi::class);
    }

    /** @return HasMany<WebhookTentativa, $this> */
    public function registros(): HasMany
    {
        return $this->hasMany(WebhookTentativa::class)->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['estado' => EstadoEntrega::class, 'tentativas' => 'integer', 'proxima_tentativa_em' => 'immutable_datetime'];
    }
}
