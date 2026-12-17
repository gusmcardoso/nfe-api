<?php

declare(strict_types=1);

namespace App\Nfe;

use RuntimeException;

/** A nota não pode virar um XML válido. Tentar de novo não resolve: os dados precisam mudar. */
class NotaInvalida extends RuntimeException {}
