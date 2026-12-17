<?php

declare(strict_types=1);

namespace App\Sefaz;

use App\Certificado\CertificateStore;
use App\Models\Emitente;
use App\Nfe\FerramentasNfe;
use App\Nfe\Homologacao;
use NFePHP\NFe\Tools;

/** Fala com a SEFAZ de verdade, no ambiente de homologação. */
class NfephpSefazGateway implements SefazGateway
{
    public function __construct(private readonly CertificateStore $certificados) {}

    public function enviar(Emitente $emitente, string $xmlAssinado): RespostaSefaz
    {
        Homologacao::exigirNoXml($xmlAssinado);
        $lote = now()->format('ymdHisv'); // só identifica o envio

        return LeitorDeRetorno::doEnvio($this->tools($emitente)->sefazEnviaLote([$xmlAssinado], $lote, indSinc: 1));
    }

    public function consultar(Emitente $emitente, string $chave): RespostaSefaz
    {
        return LeitorDeRetorno::daConsulta($this->tools($emitente)->sefazConsultaChave($chave, Homologacao::TP_AMB));
    }

    /** Pergunta se o serviço está no ar. Não envia nota nenhuma. */
    public function status(Emitente $emitente): RespostaSefaz
    {
        return LeitorDeRetorno::daConsulta($this->tools($emitente)->sefazStatus($emitente->uf, Homologacao::TP_AMB));
    }

    private function tools(Emitente $emitente): Tools
    {
        $certificado = $this->certificados->abrir();
        $tools = FerramentasNfe::criar($emitente, $certificado);
        $tools->loadSoapClass(new SoapComTls($certificado, resource_path('certificados/icp-brasil-raiz-v10.crt')));

        return $tools;
    }
}
