<?php

declare(strict_types=1);

namespace App\Enums;

enum EstadoNota: string
{
    /** Pedido aceito. Ainda não foi nada para a SEFAZ. */
    case Pendente = 'pendente';

    /** Número, chave e XML gravados: pode enviar, ou reenviar o mesmo XML. */
    case Assinada = 'assinada';

    /** Enviada sem resposta: a SEFAZ pode ou não ter autorizado. Consultar antes de qualquer reenvio. */
    case Incerta = 'incerta';

    case Autorizada = 'autorizada';

    /** Recusada. Não se repete sozinha: os dados precisam ser corrigidos. */
    case Rejeitada = 'rejeitada';

    /** @return list<self> */
    public function proximos(): array
    {
        return match ($this) {
            self::Pendente => [self::Assinada, self::Rejeitada],
            self::Assinada => [self::Autorizada, self::Rejeitada, self::Incerta],
            // Volta a "assinada" quando a SEFAZ diz que a nota não consta (217).
            self::Incerta => [self::Autorizada, self::Rejeitada, self::Assinada],
            self::Rejeitada => [self::Pendente],
            self::Autorizada => [],
        };
    }

    public function podeIrPara(self $destino): bool
    {
        return in_array($destino, $this->proximos(), true);
    }

    /** Estados em que o serviço ainda tem trabalho a fazer. */
    public function emAndamento(): bool
    {
        return in_array($this, [self::Pendente, self::Assinada, self::Incerta], true);
    }
}
