<?php

declare(strict_types=1);

use App\Enums\EstadoNota;
use App\Jobs\ProcessarNotaJob;
use App\Models\ClienteApi;
use App\Models\Nota;
use App\Models\Produto;
use App\Models\RegraTributaria;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Queue::fake(); // aqui só interessa o pedido; a emissão tem os próprios testes
    emitente();
    $this->produto = Produto::factory()->create(['preco_centavos' => 1990]);
    $this->cliente = ClienteApi::factory()->create();
    Sanctum::actingAs($this->cliente);
    $this->enviar = fn (array $pedido, string $chave = 'venda-0001') => $this->postJson('/api/v1/notas', $pedido, ['Idempotency-Key' => $chave]);
});

it('aceita o pedido com 202 e diz onde acompanhar', function () {
    $resposta = ($this->enviar)(pedido($this->produto))->assertAccepted();
    $nota = Nota::sole();

    $resposta->assertHeader('Location', "/api/v1/notas/{$nota->id}")->assertJsonPath('data.total_centavos', 3980);
    $this->getJson($resposta->headers->get('Location'))->assertOk()->assertJsonPath('data.id', $nota->id);
    expect($nota->itens()->sole()->descricao)->toBe('PRODUTO DE TESTE');
    Queue::assertPushed(ProcessarNotaJob::class, fn (ProcessarNotaJob $job) => $job->notaId === $nota->id && $job->afterCommit === true);
});

it('devolve a mesma nota quando o pedido se repete, mesmo com os campos em outra ordem', function () {
    $pedido = pedido($this->produto);
    $primeira = ($this->enviar)($pedido)->assertAccepted()->json('data.id');

    ($this->enviar)(array_reverse($pedido, preserve_keys: true))->assertOk()->assertHeaderMissing('Location')->assertJsonPath('data.id', $primeira);

    expect(Nota::count())->toBe(1);
});

it('recusa a mesma chave com outro pedido', function () {
    ($this->enviar)(pedido($this->produto))->assertAccepted();

    ($this->enviar)(pedido($this->produto, ['desconto_centavos' => 0]))->assertUnprocessable();

    expect(Nota::count())->toBe(1);
});

it('a chave de um cliente não interfere na de outro, nem mostra a nota dele', function () {
    $id = ($this->enviar)(pedido($this->produto))->json('data.id');
    Sanctum::actingAs(ClienteApi::factory()->create());

    ($this->enviar)(pedido($this->produto))->assertAccepted();
    $this->getJson("/api/v1/notas/{$id}")->assertNotFound();

    expect(Nota::count())->toBe(2);
});

it('exige a Idempotency-Key', function () {
    $this->postJson('/api/v1/notas', pedido($this->produto))->assertBadRequest();
});

it('recusa pedido inválido', function (array $mudancas, string $campo) {
    ($this->enviar)(array_replace_recursive(pedido($this->produto), $mudancas))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(Nota::count())->toBe(0);
})->with([
    'CPF errado' => [['destinatario' => ['documento' => '52998224724']], 'destinatario.documento'],
    'município de outro estado' => [['destinatario' => ['endereco' => ['codigo_municipio' => '3550308']]], 'destinatario.endereco.codigo_municipio'],
    'emoji no nome' => [['destinatario' => ['nome' => 'JOAO 🚜']], 'destinatario.nome'],
    'quantidade zero' => [['itens' => [['quantidade' => '0.000']]], 'itens.0.quantidade'],
    'quantidade como número' => [['itens' => [['quantidade' => 2.5]]], 'itens.0.quantidade'],
    'produto que não existe' => [['itens' => [['produto_id' => 999999]]], 'itens.0.produto_id'],
    'pagamento não fecha' => [['pagamentos' => [['valor_centavos' => 3979]]], 'pagamentos'],
    'desconto igual ao total' => [['desconto_centavos' => 3980], 'desconto_centavos'],
    'forma de pagamento desconhecida' => [['pagamentos' => [['forma' => 'cheque']]], 'pagamentos.0.forma'],
]);

it('recusa produto sem regra vigente ou de outro regime', function (RegraTributaria $regra) {
    $this->produto->update(['regra_tributaria_id' => $regra->id]);

    ($this->enviar)(pedido($this->produto))->assertUnprocessable()->assertJsonValidationErrors('itens.0.produto_id');
})->with([
    'só começa no futuro' => fn () => RegraTributaria::factory()->comVigencia('2099-01-01')->create(),
    'regra de regime normal' => fn () => RegraTributaria::factory()->comVigencia(dados: ['icms_csosn' => null, 'icms_cst' => '41'])->create(),
]);

it('guarda o produto como estava na hora da venda', function () {
    ($this->enviar)(pedido($this->produto))->assertAccepted();
    $this->produto->update(['descricao' => 'OUTRO NOME', 'preco_centavos' => 1]);

    expect(Nota::sole()->itens()->sole())->descricao->toBe('PRODUTO DE TESTE')->preco_centavos->toBe(1990);
});

it('não pula etapas: a transição inválida é recusada no código e no banco', function () {
    ($this->enviar)(pedido($this->produto))->assertAccepted();
    $nota = Nota::sole();

    expect(fn () => $nota->mudarEstado(EstadoNota::Autorizada))->toThrow(LogicException::class)
        ->and(fn () => Nota::query()->update(['estado' => 'assinada']))->toThrow(QueryException::class, 'notas_xml_antes_do_envio');
});
