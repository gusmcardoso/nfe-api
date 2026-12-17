<?php

declare(strict_types=1);

use App\Models\Nota;
use Illuminate\Routing\Route as Rota;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Yaml\Yaml;

beforeEach(fn () => $this->docs = Yaml::parseFile(base_path('docs/openapi.yaml')));

it('documenta todas as rotas, e só as que existem', function () {
    $rotas = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn (Rota $rota) => array_map(fn (string $m) => "{$m} /".ltrim($rota->uri(), '/'), array_diff($rota->methods(), ['HEAD'])));

    $documentadas = collect($this->docs['paths'])->flatMap(fn (array $caminho, string $uri) => array_map(
        fn (string $metodo) => strtoupper($metodo)." {$uri}",
        array_diff(array_keys($caminho), ['parameters']),
    ));

    expect($documentadas->sort()->values()->all())->toBe($rotas->sort()->values()->all());
});

it('documenta exatamente os campos que a nota devolve', function () {
    Queue::fake();
    $nota = notaPendente();
    Sanctum::actingAs($nota->clienteApi);

    $campos = array_keys($this->getJson('/api/v1/notas/'.Nota::sole()->id)->json('data'));

    expect($campos)->toBe(array_keys($this->docs['components']['schemas']['Nota']['properties']));
});
