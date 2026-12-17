<?php

declare(strict_types=1);

namespace App\Nfe;

use DOMDocument;
use LogicException;

/**
 * A trava do projeto: nada sai daqui com valor fiscal.
 * É uma constante, e não uma opção do .env, para que um erro de configuração não emita de verdade.
 */
final class Homologacao
{
    public const TP_AMB = 2;

    /** Nome do destinatário exigido pela SEFAZ neste ambiente. */
    public const DESTINATARIO = 'NF-E EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';

    /** Confere o XML pronto, venha de onde vier, antes de assinar e antes de enviar. */
    public static function exigirNoXml(string $xml): void
    {
        $dom = new DOMDocument;
        $ambientes = $xml !== '' && @$dom->loadXML($xml) ? $dom->getElementsByTagName('tpAmb') : null;

        if ($ambientes?->length !== 1 || $ambientes->item(0)?->textContent !== (string) self::TP_AMB) {
            throw new LogicException('Envio bloqueado: o XML não é de homologação (tpAmb = 2).');
        }
    }

    public static function exigirNoEndereco(string $url): void
    {
        if (! str_starts_with($url, 'https://') || ! str_contains((string) parse_url($url, PHP_URL_HOST), 'homologacao')) {
            throw new LogicException('Envio bloqueado: o endereço não é de homologação.');
        }
    }
}
