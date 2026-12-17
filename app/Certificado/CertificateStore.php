<?php

declare(strict_types=1);

namespace App\Certificado;

use NFePHP\Common\Certificate;

/**
 * De onde vem o certificado A1. Na máquina local é um arquivo; na AWS será o Secrets Manager.
 * Quem usa não sabe a diferença, e o certificado nunca passa pelo banco.
 */
interface CertificateStore
{
    /** @throws CertificadoIndisponivel */
    public function abrir(): Certificate;
}
