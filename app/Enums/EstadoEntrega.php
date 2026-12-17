<?php

declare(strict_types=1);

namespace App\Enums;

enum EstadoEntrega: string
{
    case Pendente = 'pendente';
    case Entregue = 'entregue';

    /** Esgotou as tentativas. Pode ser reenviada com webhooks:reenviar. */
    case Falhou = 'falhou';
}
