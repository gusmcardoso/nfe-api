<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ClienteApiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/** Sistema que chama a API. É o dono do token e das notas que pede. */
#[Fillable(['nome'])]
class ClienteApi extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<ClienteApiFactory> */
    use HasFactory;

    protected $table = 'clientes_api';
}
