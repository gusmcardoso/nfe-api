<?php

declare(strict_types=1);

namespace App\Sefaz;

/** O que a resposta significa para nós, sem depender do código numérico. */
enum SituacaoSefaz
{
    case Autorizada;
    case Rejeitada;

    /** 217: a SEFAZ nunca recebeu esta nota. */
    case NaoConsta;

    /** 204: a SEFAZ já tem esta nota. Provavelmente a primeira resposta se perdeu. */
    case Duplicada;

    case EmProcessamento;
    case Indisponivel;

    /** 656: consultas ou envios demais. Insistir aumenta o bloqueio. */
    case ConsumoIndevido;

    /** Código que não sabemos interpretar: não muda o estado da nota. */
    case Desconhecida;
}
