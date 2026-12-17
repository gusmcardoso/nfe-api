<?php

declare(strict_types=1);

use App\Nfe\AssinadorNfe;
use App\Nfe\Homologacao;
use App\Nfe\NfeXmlBuilder;
use App\Sefaz\NfephpSefazGateway;
use App\Sefaz\SoapComTls;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use NFePHP\Common\Certificate;
use Tests\Support\CertificadoDeTeste;

/** O projeto nunca emite com valor fiscal. Estes testes existem para essa frase continuar verdadeira. */
beforeEach(function () {
    Queue::fake();
    $this->nota = notaPendente();
    passo($this->nota);
    $this->emProducao = str_replace('<tpAmb>2<', '<tpAmb>1<', $this->nota->xml_assinado);
});

it('bloqueia XML de produção em todos os caminhos', function (Closure $caminho) {
    $caminho($this->nota, $this->emProducao);
})->with([
    'na assinatura' => [fn ($nota, $xml) => app(AssinadorNfe::class)->assinar($nota->emitente, $xml)],
    'no envio real' => [fn ($nota, $xml) => app(NfephpSefazGateway::class)->enviar($nota->emitente, $xml)],
    'no envio simulado' => [fn ($nota, $xml) => sefaz()->enviar($nota->emitente, $xml)],
])->throws(LogicException::class, 'Envio bloqueado');

it('bloqueia XML estranho', function (string $xml) {
    Homologacao::exigirNoXml($xml);
})->with([
    'vazio' => '',
    'sem tpAmb' => '<NFe/>',
    'com dois ambientes' => '<NFe><tpAmb>2</tpAmb><tpAmb>1</tpAmb></NFe>',
    'não é XML' => 'tpAmb 2',
])->throws(LogicException::class);

it('bloqueia os endereços de produção antes de abrir conexão', function (string $url) {
    $certificado = Certificate::readPfx(CertificadoDeTeste::p12(), CertificadoDeTeste::SENHA);

    (new SoapComTls($certificado, resource_path('certificados/icp-brasil-raiz-v10.crt')))->send($url);
})->with([
    'https://nfe.svrs.rs.gov.br/ws/NfeAutorizacao/NFeAutorizacao4.asmx',
    'http://nfe-homologacao.svrs.rs.gov.br/ws/NfeAutorizacao/NFeAutorizacao4.asmx',
    'https://nfe.svrs.rs.gov.br/homologacao',
])->throws(LogicException::class, 'Envio bloqueado');

it('ignora quem tentar ligar produção pela configuração', function () {
    config(['nfe.tp_amb' => 1, 'nfe.ambiente' => 'producao']);
    $xml = app(NfeXmlBuilder::class)->montar($this->nota, CarbonImmutable::now());

    expect(tag($xml, 'tpAmb'))->toBe('2');
});

it('a raiz da ICP-Brasil que vai no projeto é a oficial', function () {
    $raiz = openssl_x509_fingerprint((string) file_get_contents(resource_path('certificados/icp-brasil-raiz-v10.crt')), 'sha256');

    expect($raiz)->toBe('6e0bff069a26994c15de2c4888cc54af84882e5495b7fbf66be9ccffec7489f6');
});
