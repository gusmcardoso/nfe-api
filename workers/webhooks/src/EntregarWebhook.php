<?php

declare(strict_types=1);

namespace Entrega;

use App\Webhooks\Assinatura;
use App\Webhooks\DestinoSeguro;
use Hyperf\DbConnection\Db;
use Hyperf\Guzzle\ClientFactory;
use RuntimeException;

/**
 * Prova de conceito: uma tentativa, que só registra o sucesso. Se falhar, a entrega continua
 * pendente no banco. Lock, novas tentativas e registro das falhas ainda são só do Laravel.
 */
class EntregarWebhook
{
    public function __construct(
        private readonly DestinoSeguro $destino,
        private readonly Segredo $segredo,
        private readonly ClientFactory $clientes,
    ) {}

    public function executar(string $id): void
    {
        $entrega = Db::table('webhook_entregas as e')
            ->join('clientes_api as c', 'c.id', '=', 'e.cliente_api_id')
            ->where('e.id', $id)
            ->where('e.estado', 'pendente')
            ->first(['e.nota_evento_id', 'e.corpo', 'c.webhook_url', 'c.webhook_segredo']);

        if ($entrega === null) {
            return; // não existe ou já foi entregue
        }

        $inicio = hrtime(true);
        $status = $this->enviar($entrega);
        $duracao = (int) ((hrtime(true) - $inicio) / 1_000_000);

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException("Resposta HTTP {$status}.");
        }

        Db::transaction(function () use ($id, $status, $duracao): void {
            $agora = gmdate('Y-m-d H:i:sP');
            Db::table('webhook_tentativas')->insert(['webhook_entrega_id' => $id, 'status_http' => $status, 'duracao_ms' => $duracao, 'criada_em' => $agora]);
            Db::table('webhook_entregas')->where('id', $id)->update([
                'estado' => 'entregue', 'tentativas' => Db::raw('tentativas + 1'), 'proxima_tentativa_em' => null, 'updated_at' => $agora,
            ]);
        });
    }

    private function enviar(object $entrega): int
    {
        $destino = $this->destino->conferir((string) $entrega->webhook_url);
        $instante = time();

        return $this->clientes->create()->post($entrega->webhook_url, [
            'body' => $entrega->corpo,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Nfe-Evento' => $entrega->nota_evento_id,
                'X-Nfe-Data' => (string) $instante,
                'X-Nfe-Assinatura' => Assinatura::gerar($entrega->corpo, $instante, $this->segredo->abrir((string) $entrega->webhook_segredo)),
            ],
            'connect_timeout' => 5,
            'timeout' => 10,
            'allow_redirects' => false, // um redirecionamento fugiria da conferência do destino
            'http_errors' => false,
            'proxy' => '',
            'curl' => [CURLOPT_RESOLVE => ["{$destino['host']}:{$destino['porta']}:{$destino['ip']}"]],
        ])->getStatusCode();
    }
}
