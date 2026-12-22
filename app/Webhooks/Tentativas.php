<?php

declare(strict_types=1);

namespace App\Webhooks;

/** Quantas vezes tentar e quanto esperar. Vale para o worker do Laravel e para o do HyperF. */
final class Tentativas
{
    public const MAXIMO = 5;

    /** Espera depois de cada falha, em segundos: 10 s, 1 min, 5 min e 30 min. */
    private const ESPERAS = [10, 60, 300, 1800];

    /** @param int $feitas quantas já falharam; null quando não há mais nenhuma */
    public static function espera(int $feitas): ?int
    {
        return $feitas >= self::MAXIMO ? null : self::ESPERAS[$feitas - 1];
    }
}
