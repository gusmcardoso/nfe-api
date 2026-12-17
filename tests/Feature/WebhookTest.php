<?php

declare(strict_types=1);

use App\Enums\EstadoEntrega;
use App\Jobs\EntregarWebhookJob;
use App\Models\Nota;
use App\Models\WebhookEntrega;
use App\Webhooks\Assinatura;
use App\Webhooks\DestinoSeguro;
use App\Webhooks\EntregarWebhook;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    app()->bind(DestinoSeguro::class, fn () => new DestinoSeguro(resolver: fn () => ['93.184.215.14']));
    $this->nota = notaPendente();
    $this->nota->clienteApi->forceFill(['webhook_url' => 'https://loja.exemplo/aviso', 'webhook_segredo' => 'segredo-do-teste'])->save();
});

function autorizar(Nota $nota): WebhookEntrega
{
    passo(passo($nota));

    return WebhookEntrega::sole();
}

function entregar(WebhookEntrega $entrega): WebhookEntrega
{
    if ($entrega->refresh()->proxima_tentativa_em?->isFuture()) {
        test()->travelTo($entrega->proxima_tentativa_em->addSecond());
    }

    app(EntregarWebhook::class)->executar($entrega->id);

    return $entrega->refresh();
}

it('avisa a autorização com assinatura que o outro lado consegue conferir', function () {
    Http::fake(['*' => Http::response(status: 204)]);

    $entrega = entregar(autorizar($this->nota));

    expect($entrega)->estado->toBe(EstadoEntrega::Entregue)->tentativas->toBe(1);
    Http::assertSent(function (Request $pedido) {
        $esperada = 'v1='.hash_hmac('sha256', "{$pedido->header('X-Nfe-Data')[0]}.{$pedido->body()}", 'segredo-do-teste');

        return $pedido->header('X-Nfe-Assinatura')[0] === $esperada
            && $pedido['tipo'] === 'nota.autorizada'
            && $pedido['nota']['id'] === $this->nota->id
            && $pedido['id'] === $pedido->header('X-Nfe-Evento')[0];
    });
});

it('não avisa os estados intermediários', function () {
    passo($this->nota);

    expect(WebhookEntrega::count())->toBe(0);
});

it('avisa também a rejeição', function () {
    sefaz()->responderEnvio('778', 'Rejeição: NCM inexistente');

    expect(json_decode(autorizar($this->nota)->corpo, true))->toMatchArray(['tipo' => 'nota.rejeitada']);
});

it('tenta 5 vezes, com o mesmo id e o mesmo corpo, e registra todas', function () {
    Http::fake(['*' => Http::response(status: 500)]);
    $entrega = autorizar($this->nota);

    foreach (range(1, 7) as $_) { // as duas últimas não devem enviar nada
        entregar($entrega);
    }

    $pedidos = Http::recorded()->map(fn (array $par) => $par[0]);
    expect($entrega->refresh())->estado->toBe(EstadoEntrega::Falhou)->tentativas->toBe(5)
        ->and($entrega->registros->pluck('status_http')->all())->toBe([500, 500, 500, 500, 500])
        ->and($pedidos)->toHaveCount(5)
        ->and($pedidos->map->body()->unique())->toHaveCount(1)
        ->and($pedidos->map(fn (Request $p) => $p->header('X-Nfe-Data')[0])->unique())->toHaveCount(5);
});

it('entrega quando o destino volta', function () {
    Http::fakeSequence()->pushFailedConnection()->push(status: 200);
    $entrega = autorizar($this->nota);

    expect(entregar($entrega)->estado)->toBe(EstadoEntrega::Pendente)
        ->and(entregar($entrega)->estado)->toBe(EstadoEntrega::Entregue)
        ->and($entrega->registros->pluck('erro')->all())->toBe(['Sem resposta do destino.', null]);
});

it('trata redirecionamento como falha, sem seguir', function () {
    Http::fake(['*' => Http::response(status: 302, headers: ['Location' => 'http://169.254.169.254/'])]);

    expect(entregar(autorizar($this->nota))->estado)->toBe(EstadoEntrega::Pendente);
    Http::assertSentCount(1);
});

it('não liga se o nome passou a apontar para a rede interna', function () {
    app()->bind(DestinoSeguro::class, fn () => new DestinoSeguro(resolver: fn () => ['93.184.215.14', '10.0.0.5']));
    Http::fake();

    $entrega = entregar(autorizar($this->nota));

    Http::assertNothingSent();
    expect($entrega->registros->sole()->erro)->toContain('rede interna');
});

it('guarda o segredo cifrado e mostra só na criação', function () {
    $cliente = $this->nota->clienteApi;
    $this->artisan('cliente-api:webhook', ['nome' => $cliente->nome, 'url' => 'https://loja.exemplo/novo'])->assertSuccessful();

    $cliente->refresh();
    expect($cliente->webhook_segredo)->toStartWith('whsec_')
        ->and(DB::table('clientes_api')->where('id', $cliente->id)->value('webhook_segredo'))->not->toContain('whsec_')
        ->and($cliente->toJson())->not->toContain('whsec_');
});

it('recoloca na fila a entrega parada e dá nova chance à que falhou', function () {
    $entrega = autorizar($this->nota);
    $entrega->update(['estado' => EstadoEntrega::Falhou, 'tentativas' => 5]);
    $this->travel(5)->minutes();
    Queue::fake();

    $this->artisan('webhooks:reenviar');
    Queue::assertNothingPushed();

    $this->artisan('webhooks:reenviar', ['--falhos' => true]);
    Queue::assertPushed(EntregarWebhookJob::class, 1);
});

it('a assinatura muda com a data, o corpo ou o segredo', function () {
    $base = Assinatura::gerar('{}', 1, 'a');

    expect(Assinatura::gerar('{}', 2, 'a'))->not->toBe($base)
        ->and(Assinatura::gerar('{ }', 1, 'a'))->not->toBe($base)
        ->and(Assinatura::gerar('{}', 1, 'b'))->not->toBe($base);
});
