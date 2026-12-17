<?php

declare(strict_types=1);

use App\Models\ClienteApi;
use Illuminate\Support\Facades\Artisan;

function tokenDe(string $nome, int $dias = 365): string
{
    Artisan::call('cliente-api:criar', ['nome' => $nome, '--dias' => $dias]);

    return strtok(Artisan::output(), "\n") ?: '';
}

it('recusa quem não tem token válido', function (array $headers) {
    $this->get('/api/v1/produtos', $headers)
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertHeader('Content-Type', 'application/problem+json');
})->with([
    'sem token' => [[]],
    'token inventado' => [['Authorization' => 'Bearer 1|nfeapi_inventado']],
]);

it('aceita o token criado pelo comando, e o banco só guarda o hash', function () {
    $token = tokenDe('Loja');

    $this->withToken($token)->get('/api/v1/produtos')->assertOk();

    $segredo = explode('|', $token)[1];
    expect($segredo)->toStartWith('nfeapi_')
        ->and(ClienteApi::sole()->tokens()->sole()->getAttribute('token'))->toBe(hash('sha256', $segredo));
});

it('recusa token vencido', function () {
    $token = tokenDe('Loja', dias: 1);
    $this->travel(25)->hours();

    $this->withToken($token)->get('/api/v1/produtos')->assertUnauthorized();
});

it('recusa token revogado', function () {
    $token = tokenDe('Loja');
    $this->artisan('cliente-api:revogar', ['nome' => 'Loja'])->assertSuccessful();

    $this->withToken($token)->get('/api/v1/produtos')->assertUnauthorized();
});

it('limita a 120 requisições por minuto por cliente', function () {
    $token = tokenDe('Loja');

    foreach (range(1, 120) as $_) {
        $this->withToken($token)->get('/api/v1/regras-tributarias')->assertOk();
    }

    $this->withToken($token)->get('/api/v1/regras-tributarias')->assertTooManyRequests()->assertHeader('Retry-After');
});
