<?php

declare(strict_types=1);

namespace App\Sefaz;

use App\Models\Emitente;
use App\Nfe\Homologacao;
use DOMDocument;
use Illuminate\Support\Facades\Cache;

/**
 * SEFAZ de mentira: roda o projeto inteiro sem certificado nem internet, e provoca nos testes
 * as falhas que a de verdade só dá de vez em quando. Ela lembra o que autorizou, como a real.
 */
class FakeSefazGateway implements SefazGateway
{
    /** @var list<string> XML de cada envio que chegou */
    public array $enviados = [];

    public int $consultas = 0;

    /** @var list<callable(string): RespostaSefaz> */
    private array $proximosEnvios = [];

    /** @var list<callable(string): RespostaSefaz> */
    private array $proximasConsultas = [];

    /** O próximo envio é autorizado, mas a resposta não volta. */
    public function autorizarEPerderResposta(): self
    {
        $this->proximosEnvios[] = function (string $xml): never {
            $this->autorizar($xml);

            throw new SefazSemResposta('Tempo esgotado (simulado).');
        };

        return $this;
    }

    /** O próximo envio cai antes de chegar: a SEFAZ nunca soube da nota. */
    public function cairAntesDeChegar(): self
    {
        $this->proximosEnvios[] = fn (string $xml): never => throw new SefazSemResposta('Conexão recusada (simulada).');

        return $this;
    }

    public function responderEnvio(string $cstat, string $motivo): self
    {
        $this->proximosEnvios[] = fn (string $xml) => LeitorDeRetorno::doEnvio($this->retorno($cstat, $motivo));

        return $this;
    }

    public function responderConsulta(string $cstat, string $motivo): self
    {
        $this->proximasConsultas[] = fn (string $chave) => LeitorDeRetorno::daConsulta($this->retorno($cstat, $motivo));

        return $this;
    }

    public function enviar(Emitente $emitente, string $xmlAssinado): RespostaSefaz
    {
        Homologacao::exigirNoXml($xmlAssinado);
        $this->enviados[] = $xmlAssinado;

        if ($programada = array_shift($this->proximosEnvios)) {
            return $programada($xmlAssinado);
        }

        if (Cache::has($this->registro(self::chaveEDigest($xmlAssinado)[0]))) {
            return LeitorDeRetorno::doEnvio($this->retorno('204', 'Duplicidade de NF-e (simulada)'));
        }

        return LeitorDeRetorno::doEnvio($this->retorno('104', 'Lote processado', $this->autorizar($xmlAssinado)));
    }

    public function consultar(Emitente $emitente, string $chave): RespostaSefaz
    {
        $this->consultas++;

        if ($programada = array_shift($this->proximasConsultas)) {
            return $programada($chave);
        }

        $protocolo = Cache::get($this->registro($chave));

        return LeitorDeRetorno::daConsulta(is_string($protocolo)
            ? $this->retorno('100', 'Autorizado o uso da NF-e', $protocolo)
            : $this->retorno('217', 'NF-e não consta na base de dados da SEFAZ (simulada)'));
    }

    private function autorizar(string $xml): string
    {
        [$chave, $digest] = self::chaveEDigest($xml);
        $numero = '9'.str_pad((string) random_int(0, 99_999_999_999_999), 14, '0', STR_PAD_LEFT);
        $quando = now(config()->string('nfe.fuso'))->toIso8601String();

        $protocolo = <<<XML
            <protNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><infProt><tpAmb>2</tpAmb><verAplic>SIMULADOR</verAplic><chNFe>{$chave}</chNFe><dhRecbto>{$quando}</dhRecbto><nProt>{$numero}</nProt><digVal>{$digest}</digVal><cStat>100</cStat><xMotivo>Autorizado o uso da NF-e (SIMULADO)</xMotivo></infProt></protNFe>
            XML;

        Cache::put($this->registro($chave), $protocolo, now()->addDays(30));

        return $protocolo;
    }

    private function retorno(string $cstat, string $motivo, string $protocolo = ''): string
    {
        return "<retorno xmlns=\"http://www.portalfiscal.inf.br/nfe\"><tpAmb>2</tpAmb><cStat>{$cstat}</cStat><xMotivo>{$motivo}</xMotivo>{$protocolo}</retorno>";
    }

    private function registro(string $chave): string
    {
        return "sefaz-simulada:{$chave}";
    }

    /** @return array{string, string} */
    private static function chaveEDigest(string $xml): array
    {
        $dom = new DOMDocument;
        $dom->loadXML($xml);

        return [
            substr((string) $dom->getElementsByTagName('infNFe')->item(0)?->getAttribute('Id'), 3),
            (string) $dom->getElementsByTagName('DigestValue')->item(0)?->textContent,
        ];
    }
}
