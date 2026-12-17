<?php

declare(strict_types=1);

namespace App\Sefaz;

use RuntimeException;

/** Não sabemos o que aconteceu do outro lado: pode ter chegado e sido autorizada, ou não. */
class SefazSemResposta extends RuntimeException {}
