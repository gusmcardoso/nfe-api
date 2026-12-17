<?php

declare(strict_types=1);

namespace App\Sefaz;

use Carbon\CarbonImmutable;

final readonly class RespostaSefaz
{
    public function __construct(
        public SituacaoSefaz $situacao,
        public string $cstat,
        public string $motivo,
        public string $xml,
        public ?string $protocolo = null,
        public ?CarbonImmutable $recebidaEm = null,
    ) {}
}
