<?php

declare(strict_types=1);

namespace App\Webhooks;

use SensitiveParameter;

/** A data entra na assinatura: quem capturar um aviso não consegue reenviá-lo mais tarde com outra data. */
final class Assinatura
{
    public static function gerar(string $corpo, int $instante, #[SensitiveParameter] string $segredo): string
    {
        return 'v1='.hash_hmac('sha256', "{$instante}.{$corpo}", $segredo);
    }
}
