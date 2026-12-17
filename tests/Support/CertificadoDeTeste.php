<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Certificado\CertificadoFicticioStore;

final class CertificadoDeTeste
{
    public const SENHA = 'Senha#Secreta-9173';

    public static function p12(string $cnpj = '11222333000181', int $dias = 30): string
    {
        return CertificadoFicticioStore::p12($cnpj, self::SENHA, $dias);
    }
}
