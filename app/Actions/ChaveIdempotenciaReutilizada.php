<?php

declare(strict_types=1);

namespace App\Actions;

use RuntimeException;

/** A mesma Idempotency-Key chegou com outro pedido. */
class ChaveIdempotenciaReutilizada extends RuntimeException {}
