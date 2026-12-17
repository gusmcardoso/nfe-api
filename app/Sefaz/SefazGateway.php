<?php

declare(strict_types=1);

namespace App\Sefaz;

use App\Models\Emitente;

interface SefazGateway
{
    /** @throws SefazSemResposta */
    public function enviar(Emitente $emitente, string $xmlAssinado): RespostaSefaz;

    /** @throws SefazSemResposta */
    public function consultar(Emitente $emitente, string $chave): RespostaSefaz;
}
