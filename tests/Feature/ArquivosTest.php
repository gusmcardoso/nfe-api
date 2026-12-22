<?php

declare(strict_types=1);

use App\Enums\EstadoNota;
use App\Jobs\GerarDanfeJob;
use App\Models\ClienteApi;
use App\Nfe\Danfe;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Queue::fake();
    Storage::fake();
    $this->nota = notaPendente();
    Sanctum::actingAs($this->nota->clienteApi);
});

it('entrega o XML autorizado e o PDF', function () {
    passo(passo($this->nota));
    Queue::assertPushed(GerarDanfeJob::class, 1);
    app(Danfe::class)->gerar($this->nota);

    $xml = $this->get("/api/v1/notas/{$this->nota->id}/xml")->assertOk()->assertHeader('Content-Type', 'application/xml');
    $pdf = $this->get("/api/v1/notas/{$this->nota->id}/danfe")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect($xml->getContent())->toContain($this->nota->protocolo)
        ->and($pdf->getContent())->toStartWith('%PDF');
});

it('imprime no PDF a hora do emitente, sem trocar o fuso do PHP', function () {
    passo(passo($this->nota));
    $this->travelBack(); // a biblioteca usa o relógio de verdade
    app(Danfe::class)->gerar($this->nota);

    preg_match('/Impresso em (\S+) as ([\d:]+)/', textoDoPdf((string) app(Danfe::class)->ler($this->nota)), $achado);
    $impresso = CarbonImmutable::createFromFormat('d/m/Y H:i:s', "{$achado[1]} {$achado[2]}", 'America/Araguaina');

    expect(abs($impresso->diffInSeconds(now())))->toBeLessThan(60)
        ->and(date_default_timezone_get())->toBe('UTC');
});

it('responde 409 antes da autorização', function (string $arquivo) {
    $this->get("/api/v1/notas/{$this->nota->id}/{$arquivo}")->assertConflict();
})->with(['xml', 'danfe']);

it('refaz só o PDF quando ele falta, sem mexer na nota', function () {
    passo(passo($this->nota));

    $this->get("/api/v1/notas/{$this->nota->id}/danfe")->assertConflict()->assertHeader('Retry-After');

    Queue::assertPushed(GerarDanfeJob::class, 2); // o da autorização e o do pedido
    expect($this->nota->refresh()->estado)->toBe(EstadoNota::Autorizada);
});

it('não entrega arquivo de nota de outro cliente', function (string $arquivo) {
    passo(passo($this->nota));
    Sanctum::actingAs(ClienteApi::factory()->create());

    $this->get("/api/v1/notas/{$this->nota->id}/{$arquivo}")->assertNotFound();
})->with(['xml', 'danfe']);

/** O texto das páginas, que o PDF guarda comprimido. */
function textoDoPdf(string $pdf): string
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $partes);

    return implode("\n", array_map(fn (string $parte) => (string) @gzuncompress($parte), $partes[1]));
}
