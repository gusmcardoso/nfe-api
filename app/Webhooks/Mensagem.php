<?php

declare(strict_types=1);

namespace App\Webhooks;

use InvalidArgumentException;

/**
 * O contrato entre o Laravel, que enfileira, e o worker em HyperF, que entrega. Os dois usam este arquivo.
 * Vai só o id: o corpo, o endereço e o segredo ficam no banco, e a mensagem perdida pode ser refeita.
 */
final class Mensagem
{
    public const FILA = 'nfe:webhooks';

    private const VERSAO = 1;

    public static function criar(string $entregaId): string
    {
        return json_encode(['versao' => self::VERSAO, 'entrega_id' => $entregaId], JSON_THROW_ON_ERROR);
    }

    /** @return string o id da entrega */
    public static function ler(string $mensagem): string
    {
        $dados = json_decode($mensagem, true);

        if (! is_array($dados) || ($dados['versao'] ?? null) !== self::VERSAO) {
            throw new InvalidArgumentException('Mensagem em formato ou versão desconhecida.');
        }

        $id = $dados['entrega_id'] ?? null;

        // Conferido aqui porque um id que não é UUID faria o Postgres recusar a consulta.
        if (! is_string($id) || ! preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $id)) {
            throw new InvalidArgumentException('Mensagem sem um id de entrega válido.');
        }

        return $id;
    }
}
