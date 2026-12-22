<?php

declare(strict_types=1);

namespace Entrega;

use App\Webhooks\Mensagem;
use Hyperf\Redis\Redis;

/** Tudo o que o worker guarda no Redis. Pode ser perdido: o banco sabe o que falta entregar. */
class Fila
{
    private const AGENDADAS = Mensagem::FILA.':agendadas';

    /** Maior que uma entrega inteira (DNS 5 s e envio 10 s): o lock não vence com o trabalho no meio. */
    private const SEGUNDOS_DO_LOCK = 60;

    /** Os dois comandos em um script só: se o worker cair no meio, a mensagem não some. */
    private const MOVER = <<<'LUA'
        local vencidas = redis.call('zrangebyscore', KEYS[1], '-inf', ARGV[1], 'LIMIT', 0, 500)
        for _, mensagem in ipairs(vencidas) do
            redis.call('lpush', KEYS[2], mensagem)
            redis.call('zrem', KEYS[1], mensagem)
        end
        return #vencidas
        LUA;

    /** Só apaga o lock se ainda for nosso: ele pode ter vencido e estar com outro. */
    private const SOLTAR = <<<'LUA'
        if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) end
        return 0
        LUA;

    public function __construct(private readonly Redis $redis) {}

    /** Espera até 1 segundo por uma mensagem. */
    public function proxima(): ?string
    {
        $achado = $this->redis->brPop([Mensagem::FILA], 1);

        return is_array($achado) && isset($achado[1]) ? (string) $achado[1] : null;
    }

    public function agendar(string $entregaId, int $quando): void
    {
        $this->redis->zAdd(self::AGENDADAS, $quando, Mensagem::criar($entregaId));
    }

    /** Devolve à fila as novas tentativas cuja hora chegou. */
    public function moverVencidas(): int
    {
        return (int) $this->redis->eval(self::MOVER, [self::AGENDADAS, Mensagem::FILA, (string) time()], 2);
    }

    /** @return string|null a senha para soltar o lock, ou null se outro já está com a entrega */
    public function trancar(string $entregaId): ?string
    {
        $senha = bin2hex(random_bytes(16));

        return $this->redis->set($this->lock($entregaId), $senha, ['nx', 'ex' => self::SEGUNDOS_DO_LOCK]) ? $senha : null;
    }

    public function soltar(string $entregaId, string $senha): void
    {
        $this->redis->eval(self::SOLTAR, [$this->lock($entregaId), $senha], 1);
    }

    private function lock(string $entregaId): string
    {
        return Mensagem::FILA.":lock:{$entregaId}";
    }
}
