<?php

declare(strict_types=1);

namespace Entrega\Testes;

use App\Webhooks\Mensagem;
use Hyperf\Coroutine\Coroutine;
use PHPUnit\Framework\Attributes\TestDox;

/** Sobe o worker de verdade, em outro processo. */
final class ConsumirCommandTest extends TestCase
{
    #[TestDox('entrega várias ao mesmo tempo, ignora mensagem estragada e termina o que começou ao receber SIGTERM')]
    public function test_do_inicio_ao_fim(): void
    {
        $this->destino->demora = 1.0;
        $ids = array_map(fn () => $this->entrega(), range(1, 20));
        $this->redis->lPush(Mensagem::FILA, 'mensagem estragada', ...array_map(Mensagem::criar(...), $ids));

        $saida = fopen('/tmp/worker.log', 'w') ?: self::fail('Sem acesso a /tmp.');
        $processo = proc_open(
            [PHP_BINARY, dirname(__DIR__).'/bin/hyperf.php', 'webhooks:consumir', '--simultaneas=15'],
            [1 => $saida, 2 => $saida],
            $canos,
            env_vars: ['APP_KEY' => self::APP_KEY, 'WEBHOOK_REDE_INTERNA' => 'true'] + getenv(),
        );
        self::assertIsResource($processo);

        for ($i = 0; $i < 100 && count($this->destino->pedidos) < 15; $i++) {
            Coroutine::sleep(0.1);
        }

        proc_terminate($processo, SIGTERM); // com 15 entregas no meio

        for ($i = 0; $i < 100 && ($fim = proc_get_status($processo))['running']; $i++) {
            Coroutine::sleep(0.1);
        }

        $log = (string) file_get_contents('/tmp/worker.log');
        self::assertFalse($fim['running'], $log);
        self::assertSame(0, $fim['exitcode'], $log);
        self::assertSame(15, $this->destino->aoMesmoTempo);
        self::assertStringContainsString('formato ou versão desconhecida', $log);
        self::assertStringNotContainsString(self::SEGREDO, $log);

        // O que foi enviado está registrado, e o que não foi continua na fila: nada se perde nem se repete.
        $entregues = count(array_filter($ids, fn (string $id) => $this->linha($id)->estado === 'entregue'));
        self::assertCount($entregues, $this->destino->pedidos);
        self::assertSame(20 - $entregues, $this->redis->lLen(Mensagem::FILA));
        self::assertLessThan(20, $entregues);
    }
}
