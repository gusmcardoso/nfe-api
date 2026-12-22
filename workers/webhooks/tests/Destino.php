<?php

declare(strict_types=1);

namespace Entrega\Testes;

use Hyperf\Coroutine\Coroutine;
use Swoole\Coroutine\Http\Server;
use Swoole\Http\Request;
use Swoole\Http\Response;

/** O servidor do cliente, de verdade e na própria máquina: guarda o que recebeu e responde o combinado. */
final class Destino
{
    /** @var list<array{corpo: string, cabecalhos: array<string, string>, metodo: string}> */
    public array $pedidos = [];

    /** @var list<int> status das próximas respostas; depois delas, 204 */
    public array $respostas = [];

    public float $demora = 0;

    public int $aoMesmoTempo = 0;

    private int $agora = 0;

    private readonly Server $servidor;

    public function __construct()
    {
        $this->servidor = new Server('127.0.0.1', 0);
        $this->servidor->handle('/', function (Request $pedido, Response $resposta): void {
            $this->pedidos[] = [
                'corpo' => (string) $pedido->getContent(),
                'cabecalhos' => $pedido->header,
                'metodo' => $pedido->server['request_method'],
            ];
            $status = array_shift($this->respostas) ?? 204;
            $this->aoMesmoTempo = max($this->aoMesmoTempo, ++$this->agora);
            Coroutine::sleep($this->demora);
            $this->agora--;

            if ($status === 302) {
                $resposta->header('Location', $this->url());
            }

            $resposta->status($status);
            $resposta->end();
        });
        Coroutine::create(fn () => $this->servidor->start());
    }

    public function url(): string
    {
        return "http://127.0.0.1:{$this->servidor->port}/aviso";
    }

    public function desligar(): void
    {
        $this->servidor->shutdown();
    }
}
