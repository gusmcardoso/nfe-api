<?php

declare(strict_types=1);

namespace App\Enums;

/** CRT: Código de Regime Tributário do emitente. */
enum RegimeTributario: int
{
    case SimplesNacional = 1;
    case SimplesExcessoSublimite = 2;
    case RegimeNormal = 3;
    case Mei = 4;

    /** Estes regimes informam CSOSN no ICMS; os demais informam CST. */
    public function usaCsosn(): bool
    {
        return $this === self::SimplesNacional || $this === self::Mei;
    }
}
