<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EstadoEntrega;
use App\Jobs\EntregarWebhookJob;
use App\Models\WebhookEntrega;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('webhooks:reenviar {--falhos : Dá mais 5 tentativas às entregas que falharam de vez}')]
#[Description('Recoloca na fila as entregas paradas')]
class ReenviarWebhooks extends Command
{
    public function handle(): int
    {
        if ($this->option('falhos')) {
            WebhookEntrega::where('estado', EstadoEntrega::Falhou)
                ->update(['estado' => EstadoEntrega::Pendente, 'tentativas' => 0, 'proxima_tentativa_em' => null]);
        }

        $limite = now()->subMinutes($this->option('falhos') ? 0 : 3);
        $ids = WebhookEntrega::query()
            ->where('estado', EstadoEntrega::Pendente)
            ->where('updated_at', '<=', $limite)
            ->where(fn ($q) => $q->whereNull('proxima_tentativa_em')->orWhere('proxima_tentativa_em', '<=', $limite))
            ->limit(200)
            ->pluck('id');

        $ids->each(fn (string $id) => EntregarWebhookJob::dispatch($id));
        $this->info("Entregas recolocadas na fila: {$ids->count()}.");

        return self::SUCCESS;
    }
}
