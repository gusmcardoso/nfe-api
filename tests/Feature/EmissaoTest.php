<?php

declare(strict_types=1);

use App\Actions\ProcessarNota;
use App\Enums\EstadoNota;
use App\Jobs\ProcessarNotaJob;
use App\Models\ClienteApi;
use App\Models\Emitente;
use App\Models\Nota;
use App\Models\Produto;
use App\Models\RegraTributaria;
use App\Nfe\NfeXmlBuilder;
use App\Sefaz\LeitorDeRetorno;
use App\Sefaz\RespostaSefaz;
use App\Sefaz\SefazGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => Queue::fake());

it('emite do pedido à autorização e guarda o XML com o protocolo', function () {
    $nota = notaPendente();

    passo($nota);
    passo($nota);

    expect($nota)
        ->estado->toBe(EstadoNota::Autorizada)
        ->numero->toBe(1)
        ->cstat->toBe('100')
        ->and($nota->xml_autorizado)->toContain('<nfeProc')->toContain($nota->protocolo)
        ->and(substr($nota->chave, 0, 2).substr($nota->chave, 6, 14))->toBe('1711222333000181')
        ->and($nota->eventos->map->para->all())->toBe([EstadoNota::Pendente, EstadoNota::Assinada, EstadoNota::Autorizada]);
});

it('agenda o próximo passo enquanto a nota está em andamento, e para quando termina', function () {
    $nota = notaPendente();
    Queue::assertPushed(ProcessarNotaJob::class, 1);

    passo($nota); // assinou: agenda o envio
    Queue::assertPushed(ProcessarNotaJob::class, 2);

    passo($nota); // autorizou: nada mais a fazer
    Queue::assertPushed(ProcessarNotaJob::class, 2);
});

it('grava número, chave e XML antes de falar com a SEFAZ', function () {
    $nota = passo(notaPendente());

    expect($nota)->estado->toBe(EstadoNota::Assinada)->numero->toBe(1)
        ->and(strlen($nota->chave))->toBe(44)
        ->and($nota->xml_assinado)->toContain($nota->chave)->toContain('<SignatureValue>')
        ->and(sefaz()->enviados)->toBe([]);
});

it('monta o XML com o desconto rateado e os valores certos', function () {
    $nota = passo(notaPendente(Produto::factory()->create(['preco_centavos' => 1990]), [
        'desconto_centavos' => 100,
        'pagamentos' => [['forma' => 'pix', 'valor_centavos' => 2000], ['forma' => 'fiado', 'valor_centavos' => 1880]],
    ]));

    expect($nota->xml_assinado)
        ->and(tag($nota->xml_assinado, 'tpAmb'))->toBe('2')
        ->and(tag($nota->xml_assinado, 'vProd'))->toBe('39.80')
        ->and(tag($nota->xml_assinado, 'vDesc'))->toBe('1.00')
        ->and(tag($nota->xml_assinado, 'vNF'))->toBe('38.80')
        ->and(tag($nota->xml_assinado, 'CSOSN'))->toBe('102')
        ->and($nota->xml_assinado)->toContain('SEM VALOR FISCAL')->not->toContain('CLIENTE DE EXEMPLO')
        ->toContain('<tPag>17</tPag>')->toContain('<tPag>05</tPag>');
});

it('monta nota de regime normal com ICMS, PIS, COFINS, IBS e CBS', function () {
    Emitente::factory()->regimeNormal()->create()->numeracoes()->create(['modelo' => 55, 'serie' => 880, 'proximo_numero' => 7]);
    $regra = RegraTributaria::factory()->comVigencia(dados: [
        'icms_csosn' => null, 'icms_cst' => '00', 'icms_aliquota' => '20', 'pis_cst' => '01', 'pis_aliquota' => '1.65',
        'cofins_cst' => '01', 'cofins_aliquota' => '7.6', 'ibscbs_cst' => '000', 'ibscbs_cclasstrib' => '000001',
        'ibs_uf_aliquota' => '0.1', 'ibs_municipio_aliquota' => '0', 'cbs_aliquota' => '0.9',
    ])->create();

    $nota = passo(notaPendente(Produto::factory()->create(['preco_centavos' => 10_000, 'regra_tributaria_id' => $regra->id])));

    // Passou no schema oficial, então a estrutura está certa. Faltam as contas, sobre R$ 200,00.
    expect($nota->estado)->toBe(EstadoNota::Assinada, (string) $nota->motivo)
        ->and(tag($nota->xml_assinado, 'vICMS'))->toBe('40.00')
        ->and(tag($nota->xml_assinado, 'vPIS'))->toBe('3.30')
        ->and(tag($nota->xml_assinado, 'vCOFINS'))->toBe('15.20')
        ->and(tag($nota->xml_assinado, 'vIBSUF'))->toBe('0.14') // base 141,50
        ->and(tag($nota->xml_assinado, 'vCBS'))->toBe('1.27');
});

it('informa o responsável técnico quando configurado', function (?string $cnpj, ?string $contato) {
    config(['nfe.responsavel_tecnico' => ['cnpj' => $cnpj, 'contato' => 'FULANO DE TAL', 'email' => 'a@exemplo.com.br', 'telefone' => '6300000000']]);
    $nota = passo(notaPendente());

    expect($nota->estado)->toBe(EstadoNota::Assinada, (string) $nota->motivo)
        ->and(tag($nota->xml_assinado, 'xContato'))->toBe($contato);
})->with(['com' => ['11222333000181', 'FULANO DE TAL'], 'sem' => [null, null]]);

it('rejeita sem enviar quando a nota não vira um XML válido', function (Closure $estragar, string $motivo) {
    $nota = notaPendente();
    $estragar($nota);

    passo($nota);

    expect($nota)->estado->toBe(EstadoNota::Rejeitada)->motivo->toContain($motivo)
        ->and(sefaz()->enviados)->toBe([]);
})->with([
    'imposto que ainda não tratamos' => [fn (Nota $n) => $n->itens[0]->regra->update(['icms_csosn' => '101']), 'CSOSN 101'],
    'fora do schema oficial' => [fn (Nota $n) => $n->itens()->update(['ncm' => '123']), 'NCM'],
]);

it('não repete uma nota rejeitada, e a corrigida usa o mesmo número com outra chave', function () {
    sefaz()->responderEnvio('778', 'Rejeição: NCM inexistente');
    $nota = notaPendente();
    passo($nota);
    $chave = $nota->chave;
    passo($nota);
    passo($nota); // não deve fazer nada

    expect($nota)->estado->toBe(EstadoNota::Rejeitada)->cstat->toBe('778')
        ->and(sefaz()->enviados)->toHaveCount(1);

    Sanctum::actingAs($nota->clienteApi);
    $this->putJson("/api/v1/notas/{$nota->id}", pedido(Produto::factory()->create(['ncm' => '39249000'])))
        ->assertAccepted()->assertJsonPath('data.estado', 'pendente');
    passo($nota);
    passo($nota);

    expect($nota)->estado->toBe(EstadoNota::Autorizada)->numero->toBe(1)->chave->not->toBe($chave);
});

it('dá outro número à corrigida quando o primeiro já foi gasto na SEFAZ', function () {
    sefaz()->responderEnvio('539', 'Duplicidade de NF-e com diferença na Chave de Acesso');
    $nota = notaPendente();
    passo($nota);
    passo($nota);

    Sanctum::actingAs($nota->clienteApi);
    $this->putJson("/api/v1/notas/{$nota->id}", pedido(Produto::factory()->create()))->assertAccepted();

    expect(passo($nota)->numero)->toBe(2);
});

it('a nota corrigida passa para a série nova, se ela mudou', function () {
    sefaz()->responderEnvio('244', 'Rejeição: Processo de emissão incompatível com a série');
    $nota = notaPendente();
    passo(passo($nota));
    config(['nfe.serie' => 500]);
    $nota->emitente->numeracoes()->create(['modelo' => 55, 'serie' => 500, 'proximo_numero' => 12]);

    Sanctum::actingAs($nota->clienteApi);
    $this->putJson("/api/v1/notas/{$nota->id}", pedido(Produto::factory()->create()))->assertAccepted();

    expect(passo($nota))->serie->toBe(500)->numero->toBe(12);
});

it('só corrige nota rejeitada, e só a própria', function () {
    $nota = notaPendente();
    $pedido = pedido(Produto::factory()->create());

    Sanctum::actingAs($nota->clienteApi);
    $this->putJson("/api/v1/notas/{$nota->id}", $pedido)->assertConflict();

    Sanctum::actingAs(ClienteApi::factory()->create());
    $this->putJson("/api/v1/notas/{$nota->id}", $pedido)->assertNotFound();
});

// ---- Falhas de comunicação ---------------------------------------------------------------

// TODO (Gustavo): este é o teste mais importante do projeto, e é seu.
//
// Cenário: a SEFAZ autoriza a nota, mas a resposta se perde no caminho.
// 1. sefaz()->autorizarEPerderResposta() programa o próximo envio.
// 2. Crie a nota com notaPendente() e chame passo($nota): ela é assinada.
// 3. passo($nota) de novo: envia e perde a resposta. Em que estado ela deve ficar?
// 4. passo($nota) mais uma vez: consulta pela chave. E agora?
// 5. No fim, confira: autorizada, um envio só (sefaz()->enviados) e uma consulta (sefaz()->consultas).
//
// Pergunta de entrevista: o que aconteceria se, no passo 4, o serviço reenviasse em vez de consultar?
it('recupera a nota autorizada cuja resposta se perdeu, sem enviar de novo')->todo();

it('reenvia exatamente o mesmo XML quando a SEFAZ nunca recebeu a nota', function () {
    sefaz()->cairAntesDeChegar();
    $nota = notaPendente();
    passo($nota);

    expect(passo($nota)->estado)->toBe(EstadoNota::Incerta)
        ->and(passo($nota))->estado->toBe(EstadoNota::Assinada)->cstat->toBe('217')
        ->and(passo($nota)->estado)->toBe(EstadoNota::Autorizada)
        ->and(sefaz()->enviados)->toHaveCount(2)
        ->and(sefaz()->enviados[1])->toBe(sefaz()->enviados[0]);
});

it('consulta quando a SEFAZ diz que a nota é duplicada', function () {
    // O worker morreu depois do envio: a SEFAZ autorizou, mas aqui a nota ainda está "assinada".
    $nota = passo(notaPendente());
    sefaz()->enviar($nota->emitente, $nota->xml_assinado);

    expect(passo($nota))->estado->toBe(EstadoNota::Incerta)->cstat->toBe('204')
        ->and(passo($nota)->estado)->toBe(EstadoNota::Autorizada);
});

it('aceita os três códigos de autorização', function (string $cstat) {
    $nota = passo(notaPendente());
    sefaz()->enviar($nota->emitente, $nota->xml_assinado);
    $protocolo = sefaz()->consultar($nota->emitente, $nota->chave)->xml;

    expect(LeitorDeRetorno::doEnvio(str_replace('<cStat>100<', "<cStat>{$cstat}<", $protocolo))->situacao->name)->toBe('Autorizada');
})->with(['100', '120', '150']);

it('espera sem mudar de estado quando o serviço está parado', function () {
    sefaz()->responderEnvio('108', 'Serviço Paralisado Momentaneamente');
    $nota = passo(notaPendente());

    expect(passo($nota))->estado->toBe(EstadoNota::Assinada)->tentativas->toBe(1)
        ->and($nota->proxima_tentativa_em->isFuture())->toBeTrue()
        ->and(passo($nota)->estado)->toBe(EstadoNota::Autorizada);
});

it('no consumo indevido, fica uma hora sem chamar a SEFAZ', function () {
    sefaz()->responderEnvio('656', 'Rejeição: Consumo Indevido');
    $nota = passo(notaPendente());
    passo($nota);

    $this->travel(59)->minutes();
    app(ProcessarNota::class)->executar($nota->id);
    expect(sefaz()->enviados)->toHaveCount(1);

    $this->travel(2)->minutes();
    app(ProcessarNota::class)->executar($nota->id);
    expect($nota->refresh()->estado)->toBe(EstadoNota::Autorizada);
});

it('na consulta, um código desconhecido não rejeita a nota', function () {
    sefaz()->autorizarEPerderResposta()->responderConsulta('252', 'Rejeição: Ambiente informado diverge');
    $nota = passo(notaPendente());
    passo($nota);

    expect(passo($nota)->estado)->toBe(EstadoNota::Incerta);
});

it('não aceita protocolo de um XML diferente do que assinamos', function () {
    $nota = passo(notaPendente());
    $original = sefaz();
    app()->instance(SefazGateway::class, new class($original) implements SefazGateway
    {
        public function __construct(private SefazGateway $original) {}

        public function enviar(Emitente $emitente, string $xmlAssinado): RespostaSefaz
        {
            $xml = $this->original->enviar($emitente, $xmlAssinado)->xml;

            return LeitorDeRetorno::doEnvio(preg_replace('/<digVal>.*?</', '<digVal>b3V0cm8=<', $xml) ?? '');
        }

        public function consultar(Emitente $emitente, string $chave): RespostaSefaz
        {
            return $this->original->consultar($emitente, $chave);
        }
    });

    expect(passo($nota))->estado->toBe(EstadoNota::Assinada)->protocolo->toBeNull();
});

// ---- Jobs perdidos e repetidos -----------------------------------------------------------

it('não faz nada se outro worker já está com a nota', function () {
    $nota = notaPendente();
    Cache::lock("nota:{$nota->id}", 60)->get();

    expect(passo($nota)->estado)->toBe(EstadoNota::Pendente);
});

it('recoloca na fila só as notas paradas', function () {
    $parada = notaPendente();
    $esperando = passo(tap(notaPendente(), fn () => sefaz()->responderEnvio('656', 'Consumo Indevido')));
    passo($esperando);
    $terminada = passo(passo(notaPendente()));
    $this->travel(5)->minutes();
    $recente = notaPendente();
    Queue::fake();

    $this->artisan('notas:recuperar')->assertSuccessful();

    expect($terminada->estado)->toBe(EstadoNota::Autorizada);
    Queue::assertPushed(ProcessarNotaJob::class, 1);
    Queue::assertPushed(ProcessarNotaJob::class, fn (ProcessarNotaJob $job) => $job->notaId === $parada->id);
});

it('não troca o fuso do PHP, que a biblioteca altera por conta própria', function () {
    $antes = date_default_timezone_get();
    passo(notaPendente());

    expect(date_default_timezone_get())->toBe($antes)->toBe('UTC');
});

it('grava a data da autorização em UTC', function () {
    $this->travelTo('2026-12-31 23:30:00'); // ainda 20h30 em Palmas
    $nota = passo(passo(notaPendente()));

    expect($nota->autorizada_em->format('Y-m-d H:i:s'))->toBe('2026-12-31 23:30:00')
        ->and(tag($nota->xml_assinado, 'dhEmi'))->toBe('2026-12-31T20:30:00-03:00');
});

it('usa um schema que existe na biblioteca', function () {
    expect(base_path('vendor/nfephp-org/sped-nfe/schemes/'.NfeXmlBuilder::SCHEMA.'/nfe_v4.00.xsd'))->toBeFile();
});
