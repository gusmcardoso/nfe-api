<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Enums\EstadoEntrega;
use App\Jobs\EntregarWebhookJob;
use App\Models\WebhookEntrega;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Faz uma tentativa de entrega, registra o resultado e agenda a próxima, se precisar. */
class EntregarWebhook
{
    public const MAXIMO = 5;

    /** Espera depois de cada falha, em segundos: 10 s, 1 min, 5 min e 30 min. */
    private const ESPERAS = [10, 60, 300, 1800];

    public function __construct(private readonly DestinoSeguro $destino) {}

    public function executar(string $id): void
    {
        $lock = Cache::lock("webhook:{$id}", 60);

        if (! $lock->get()) {
            return;
        }

        try {
            $entrega = WebhookEntrega::with('clienteApi')->findOrFail($id);

            if ($entrega->estado !== EstadoEntrega::Pendente || $entrega->proxima_tentativa_em?->isFuture()) {
                return;
            }

            $this->registrar($entrega, ...$this->tentar($entrega));
        } finally {
            $lock->release();
        }

        if ($entrega->estado === EstadoEntrega::Pendente) {
            EntregarWebhookJob::dispatch($entrega->id)->delay($entrega->proxima_tentativa_em);
        }
    }

    /** @return array{status: int|null, erro: string|null, duracao: int} */
    private function tentar(WebhookEntrega $entrega): array
    {
        $inicio = hrtime(true);
        $status = $erro = null;

        try {
            $url = (string) $entrega->clienteApi?->webhook_url;
            $destino = $this->destino->conferir($url);
            $instante = now()->getTimestamp();

            $status = Http::withBody($entrega->corpo)
                ->withHeaders([
                    'X-Nfe-Evento' => $entrega->nota_evento_id,
                    'X-Nfe-Data' => (string) $instante,
                    'X-Nfe-Assinatura' => Assinatura::gerar($entrega->corpo, $instante, (string) $entrega->clienteApi?->webhook_segredo),
                ])
                ->connectTimeout(5)
                ->timeout(10)
                ->withoutRedirecting() // um redirecionamento fugiria da conferência do destino
                ->withOptions(['proxy' => '', 'curl' => [CURLOPT_RESOLVE => ["{$destino['host']}:{$destino['porta']}:{$destino['ip']}"]]])
                ->post($url)
                ->status();

            $erro = $status >= 200 && $status < 300 ? null : "Resposta HTTP {$status}.";
        } catch (DestinoProibido $falha) {
            $erro = $falha->getMessage();
        } catch (ConnectionException) {
            $erro = 'Sem resposta do destino.';
        }

        return ['status' => $status, 'erro' => $erro, 'duracao' => (int) ((hrtime(true) - $inicio) / 1_000_000)];
    }

    private function registrar(WebhookEntrega $entrega, ?int $status, ?string $erro, int $duracao): void
    {
        DB::transaction(function () use ($entrega, $status, $erro, $duracao): void {
            $entrega->registros()->create([
                'status_http' => $status,
                'erro' => $erro === null ? null : Str::limit($erro, 190),
                'duracao_ms' => $duracao,
                'criada_em' => now(),
            ]);

            $tentativas = $entrega->tentativas + 1;
            $estado = match (true) {
                $erro === null => EstadoEntrega::Entregue,
                $tentativas >= self::MAXIMO => EstadoEntrega::Falhou,
                default => EstadoEntrega::Pendente,
            };

            $entrega->update([
                'tentativas' => $tentativas,
                'estado' => $estado,
                'proxima_tentativa_em' => $estado === EstadoEntrega::Pendente ? now()->addSeconds(self::ESPERAS[$tentativas - 1]) : null,
            ]);
        });
    }
}
