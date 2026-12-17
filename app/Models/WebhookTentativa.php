<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookTentativa extends Model
{
    public $timestamps = false;

    protected $table = 'webhook_tentativas';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status_http' => 'integer', 'duracao_ms' => 'integer', 'criada_em' => 'immutable_datetime'];
    }
}
