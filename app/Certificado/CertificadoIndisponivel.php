<?php

declare(strict_types=1);

namespace App\Certificado;

use RuntimeException;

/** As mensagens são seguras para log: nunca têm senha, chave nem o erro original. */
class CertificadoIndisponivel extends RuntimeException {}
