<?php

declare(strict_types=1);

namespace App\Sefaz;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;

/** Traduz o XML da SEFAZ. Os códigos estão no Manual de Orientação do Contribuinte. */
final class LeitorDeRetorno
{
    /** 100 autorizada, 150 fora do prazo, 120 com alerta (NT 2026.002). Todas valem. */
    private const AUTORIZADA = ['100', '120', '150'];

    /** Na consulta: uso denegado (110, 205, 301 a 303) ou número já usado por outra chave (539, 613). */
    private const RECUSA_DEFINITIVA = ['110', '205', '301', '302', '303', '539', '613'];

    public static function doEnvio(string $xml): RespostaSefaz
    {
        return self::ler($xml, SituacaoSefaz::Rejeitada);
    }

    public static function daConsulta(string $xml): RespostaSefaz
    {
        // Aqui um código estranho fala da consulta, não da nota. Rejeitar seria perigoso:
        // a nota pode estar autorizada.
        return self::ler($xml, SituacaoSefaz::Desconhecida);
    }

    private static function ler(string $xml, SituacaoSefaz $padrao): RespostaSefaz
    {
        $dom = new DOMDocument;

        if ($xml === '' || ! @$dom->loadXML($xml, LIBXML_NONET) || $dom->getElementsByTagName('cStat')->length === 0) {
            throw new SefazSemResposta('A SEFAZ respondeu algo que não é um retorno de NF-e.');
        }

        // O protocolo da nota, se veio, vale mais que o código do lote (104 = "lote processado").
        $protocolo = $dom->getElementsByTagName('protNFe')->item(0);
        $origem = $protocolo ?? $dom->documentElement;
        $cstat = self::texto($origem, 'cStat') ?? '';
        $recebidaEm = self::texto($origem, 'dhRecbto');

        $situacao = match (true) {
            in_array($cstat, self::AUTORIZADA, true) && $protocolo !== null => SituacaoSefaz::Autorizada,
            $cstat === '204' => SituacaoSefaz::Duplicada,
            $cstat === '217' => SituacaoSefaz::NaoConsta,
            in_array($cstat, ['103', '104', '105'], true) => SituacaoSefaz::EmProcessamento,
            in_array($cstat, ['108', '109', '999'], true) => SituacaoSefaz::Indisponivel,
            $cstat === '656' => SituacaoSefaz::ConsumoIndevido,
            in_array($cstat, self::RECUSA_DEFINITIVA, true) => SituacaoSefaz::Rejeitada,
            in_array($cstat, self::AUTORIZADA, true) => SituacaoSefaz::Desconhecida, // autorizada sem protocolo
            default => $padrao,
        };

        return new RespostaSefaz(
            $situacao,
            $cstat,
            self::texto($origem, 'xMotivo') ?? '',
            $xml,
            self::texto($origem, 'nProt'),
            $recebidaEm === null ? null : CarbonImmutable::parse($recebidaEm)->utc(),
        );
    }

    private static function texto(?DOMElement $elemento, string $tag): ?string
    {
        return $elemento?->getElementsByTagName($tag)->item(0)?->textContent;
    }
}
