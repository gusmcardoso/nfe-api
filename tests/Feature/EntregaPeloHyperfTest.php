<?php

declare(strict_types=1);

use App\Enums\EstadoEntrega;
use App\Jobs\EntregarWebhookJob;
use App\Models\WebhookEntrega;
use App\Webhooks\Mensagem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

/** @return ArrayObject<int, string> as mensagens que o Laravel mandou para o HyperF */
function filaDoHyperf(): ArrayObject
{
    $mensagens = new ArrayObject;
    $redis = Mockery::mock();
    $redis->allows('command')->andReturnUsing(function (string $comando, array $dados) use ($mensagens) {
        expect($comando)->toBe('lpush')->and($dados[0])->toBe(Mensagem::FILA);
        $mensagens[] = $dados[1];
    });
    Redis::shouldReceive('connection')->with('webhooks')->andReturn($redis);

    return $mensagens;
}

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    config(['nfe.webhook_entrega' => 'hyperf']);
    $this->nota = notaPendente();
    $this->nota->clienteApi->forceFill(['webhook_url' => 'https://loja.exemplo/aviso', 'webhook_segredo' => 'segredo-do-teste'])->save();
    $this->fila = filaDoHyperf();
});

it('manda a entrega para o HyperF, e não para o worker do Laravel', function () {
    passo(passo($this->nota));

    expect((array) $this->fila)->toBe([Mensagem::criar(WebhookEntrega::sole()->id)]);
    Queue::assertNotPushed(EntregarWebhookJob::class);
});

it('só enfileira depois do commit', function () {
    DB::transaction(function () {
        passo(passo($this->nota));
        expect($this->fila)->toHaveCount(0);
    });

    expect($this->fila)->toHaveCount(1);
});

it('refaz a mensagem que se perdeu', function () {
    passo(passo($this->nota));
    $this->travel(5)->minutes();

    $this->artisan('webhooks:reenviar')->assertSuccessful();

    expect($this->fila)->toHaveCount(2)->and($this->fila[1])->toBe($this->fila[0]);
});

it('um job que já estava na fila do Laravel é repassado, e não entregue', function () {
    passo(passo($this->nota));
    $entrega = WebhookEntrega::sole();

    app()->call([new EntregarWebhookJob($entrega->id), 'handle']);

    Http::assertNothingSent();
    expect($this->fila)->toHaveCount(2)->and($entrega->refresh()->estado)->toBe(EstadoEntrega::Pendente);
});

it('recusa uma opção desconhecida', function () {
    config(['nfe.webhook_entrega' => 'outra']);

    expect(fn () => passo(passo($this->nota)))->toThrow(LogicException::class);
});
