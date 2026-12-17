<?php

declare(strict_types=1);

namespace App\Nfe;

use App\Certificado\CertificateStore;
use App\Models\Emitente;
use DOMDocument;
use NFePHP\Common\Exception\ValidatorException;

/** Assina com o certificado A1 e confere o resultado com o schema oficial, antes de qualquer envio. */
class AssinadorNfe
{
    public function __construct(private readonly CertificateStore $certificados) {}

    /** @return array{chave: string, xml: string} */
    public function assinar(Emitente $emitente, string $xml): array
    {
        Homologacao::exigirNoXml($xml);

        try {
            $assinado = FerramentasNfe::criar($emitente, $this->certificados->abrir())->signNFe($xml);
        } catch (ValidatorException $erro) {
            throw new NotaInvalida('Fora do schema da NF-e: '.$erro->getMessage());
        }

        $dom = new DOMDocument;
        $dom->loadXML($assinado);
        $id = $dom->getElementsByTagName('infNFe')->item(0)?->getAttribute('Id') ?? '';

        return ['chave' => substr($id, 3), 'xml' => $assinado];
    }
}
