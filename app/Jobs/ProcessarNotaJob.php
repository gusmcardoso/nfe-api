<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ProcessarNota;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Leva só o id: os dados são lidos do banco na hora, e nada sensível fica no Redis. */
class ProcessarNotaJob implements ShouldQueue
{
    use Queueable;

    /** Para erros inesperados, como o banco fora. Falhas da SEFAZ têm a própria espera. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public int $timeout = 60;

    public function __construct(public readonly string $notaId)
    {
        $this->afterCommit(); // nunca antes de a nota existir no banco
    }

    public function handle(ProcessarNota $processar): void
    {
        $processar->executar($this->notaId);
    }
}
