<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ClienteApiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sistema que chama a API. É o dono do token e das notas que pede.
 *
 * @property string|null $webhook_url
 * @property string|null $webhook_segredo
 */
#[Fillable(['nome'])]
#[Hidden(['webhook_segredo'])]
class ClienteApi extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<ClienteApiFactory> */
    use HasFactory;

    protected $table = 'clientes_api';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['webhook_segredo' => 'encrypted'];
    }
}
