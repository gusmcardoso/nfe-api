<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Webhooks\EnfileirarWebhook;
use App\Webhooks\EntregarWebhook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EntregarWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public int $timeout = 30;

    public function __construct(public readonly string $entregaId)
    {
        // Fila própria, com menos prioridade: um destino lento não pode atrasar a emissão.
        $this->onQueue('webhooks');
        $this->afterCommit();
    }

    public function handle(EntregarWebhook $entregar): void
    {
        // Ficou na fila de antes da troca para o HyperF: repassa, para só um deles entregar.
        if (config('nfe.webhook_entrega') === 'hyperf') {
            EnfileirarWebhook::para($this->entregaId);

            return;
        }

        $entregar->executar($this->entregaId);
    }
}
