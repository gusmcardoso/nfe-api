<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Jobs\EntregarWebhookJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use LogicException;

/** Manda a entrega para quem estiver configurado: o worker do Laravel ou o do HyperF. */
class EnfileirarWebhook
{
    public static function para(string $entregaId): void
    {
        match (config('nfe.webhook_entrega')) {
            'laravel' => EntregarWebhookJob::dispatch($entregaId),
            // Depois do commit, como no job: antes, o worker procuraria uma entrega que ainda não existe.
            'hyperf' => DB::afterCommit(fn () => Redis::connection('webhooks')->command('lpush', [Mensagem::FILA, Mensagem::criar($entregaId)])),
            default => throw new LogicException('WEBHOOK_ENTREGA deve ser "laravel" ou "hyperf".'),
        };
    }
}
