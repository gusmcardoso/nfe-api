<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Enums\EstadoEntrega;
use App\Enums\EstadoNota;
use App\Http\Resources\NotaResource;
use App\Jobs\EntregarWebhookJob;
use App\Models\Nota;
use App\Models\NotaEvento;
use App\Models\WebhookEntrega;

/**
 * Registra o aviso na mesma transação que muda o estado da nota: ou os dois existem, ou nenhum.
 * Se o job se perder, a entrega continua no banco e é recuperada.
 */
class AgendarWebhook
{
    public static function para(Nota $nota, NotaEvento $evento): void
    {
        $cliente = $nota->clienteApi;

        if ($cliente?->webhook_url === null || ! in_array($evento->para, [EstadoNota::Autorizada, EstadoNota::Rejeitada], true)) {
            return;
        }

        $entrega = WebhookEntrega::create([
            'cliente_api_id' => $cliente->id,
            'nota_evento_id' => $evento->id,
            'estado' => EstadoEntrega::Pendente,
            'corpo' => json_encode([
                'id' => $evento->id, // não muda entre tentativas: quem recebe usa para ignorar repetidos
                'tipo' => "nota.{$evento->para->value}",
                'criado_em' => $evento->criado_em->toIso8601ZuluString('millisecond'),
                'nota' => NotaResource::make($nota)->resolve(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        EntregarWebhookJob::dispatch($entrega->id);
    }
}
