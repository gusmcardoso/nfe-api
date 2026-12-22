<?php

declare(strict_types=1);

namespace Entrega;

use App\Webhooks\Assinatura;
use App\Webhooks\DestinoProibido;
use App\Webhooks\DestinoSeguro;
use App\Webhooks\Tentativas;
use Closure;
use GuzzleHttp\Exception\TransferException;
use Hyperf\DbConnection\Db;
use Hyperf\Guzzle\ClientFactory;
use SensitiveParameter;

use function Hyperf\Coroutine\wait;

/** O mesmo trabalho da classe de mesmo nome no Laravel: uma tentativa, o registro e a próxima, se precisar. */
class EntregarWebhook
{
    public function __construct(
        private readonly DestinoSeguro $destino,
        private readonly Segredo $segredo,
        private readonly ClientFactory $clientes,
        private readonly Fila $fila,
    ) {}

    /** @return string|null o novo estado, ou null se não havia nada a fazer */
    public function executar(string $id): ?string
    {
        $senha = $this->fila->trancar($id);

        if ($senha === null) {
            return null; // outra corrotina está com esta entrega e agenda a próxima tentativa
        }

        try {
            // Lida depois do lock: a mensagem pode ser repetida, e a entrega já ter sido feita.
            $entrega = $this->noBanco(fn () => Db::table('webhook_entregas as e')
                ->join('clientes_api as c', 'c.id', '=', 'e.cliente_api_id')
                ->where('e.id', $id)
                ->first(['e.nota_evento_id', 'e.corpo', 'e.estado', 'e.tentativas', 'e.proxima_tentativa_em', 'c.webhook_url', 'c.webhook_segredo']));

            if ($entrega === null || $entrega->estado !== 'pendente' || $this->aindaNaoEHora($entrega->proxima_tentativa_em)) {
                return null;
            }

            return $this->registrar($id, (int) $entrega->tentativas + 1, ...$this->tentar($entrega));
        } finally {
            $this->fila->soltar($id, $senha);
        }
    }

    /**
     * O HyperF só devolve a conexão ao pool quando a corrotina termina. Sem esta corrotina curta,
     * cada entrega seguraria uma conexão enquanto espera o destino, e o pool acabaria.
     *
     * @param  Closure(): mixed  $consulta
     */
    private function noBanco(Closure $consulta): mixed
    {
        return wait($consulta, 15.0);
    }

    private function aindaNaoEHora(?string $quando): bool
    {
        return $quando !== null && strtotime($quando) > time();
    }

    /** @return array{status: int|null, erro: string|null, duracao: int} */
    private function tentar(object $entrega): array
    {
        $segredo = $this->segredo->abrir((string) $entrega->webhook_segredo);
        $inicio = hrtime(true);
        $status = $erro = null;

        try {
            $status = $this->enviar($entrega, $segredo);
            $erro = $status >= 200 && $status < 300 ? null : "Resposta HTTP {$status}.";
        } catch (DestinoProibido $falha) {
            $erro = $falha->getMessage();
        } catch (TransferException) {
            $erro = 'Sem resposta do destino.';
        }

        return ['status' => $status, 'erro' => $erro, 'duracao' => (int) ((hrtime(true) - $inicio) / 1_000_000)];
    }

    private function enviar(object $entrega, #[SensitiveParameter] string $segredo): int
    {
        $destino = $this->destino->conferir((string) $entrega->webhook_url);
        $instante = time();

        return $this->clientes->create()->post($entrega->webhook_url, [
            'body' => $entrega->corpo,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Nfe-Evento' => $entrega->nota_evento_id,
                'X-Nfe-Data' => (string) $instante,
                'X-Nfe-Assinatura' => Assinatura::gerar($entrega->corpo, $instante, $segredo),
            ],
            'connect_timeout' => 5,
            'timeout' => 10,
            'allow_redirects' => false, // um redirecionamento fugiria da conferência do destino
            'http_errors' => false,
            'proxy' => '',
            'curl' => [CURLOPT_RESOLVE => ["{$destino['host']}:{$destino['porta']}:{$destino['ip']}"]],
        ])->getStatusCode();
    }

    private function registrar(string $id, int $tentativas, ?int $status, ?string $erro, int $duracao): string
    {
        $espera = $erro === null ? null : Tentativas::espera($tentativas);
        $proxima = $espera === null ? null : time() + $espera;
        $estado = match (true) {
            $erro === null => 'entregue',
            $proxima === null => 'falhou',
            default => 'pendente',
        };

        $this->noBanco(fn () => Db::transaction(function () use ($id, $tentativas, $status, $erro, $duracao, $estado, $proxima): void {
            $agora = gmdate('Y-m-d H:i:sP');
            Db::table('webhook_tentativas')->insert([
                'webhook_entrega_id' => $id,
                'status_http' => $status,
                'erro' => $erro === null ? null : mb_substr($erro, 0, 190),
                'duracao_ms' => $duracao,
                'criada_em' => $agora,
            ]);
            Db::table('webhook_entregas')->where('id', $id)->update([
                'tentativas' => $tentativas,
                'estado' => $estado,
                'proxima_tentativa_em' => $proxima === null ? null : gmdate('Y-m-d H:i:sP', $proxima),
                'updated_at' => $agora,
            ]);
        }));

        if ($proxima !== null) {
            $this->fila->agendar($id, $proxima);
        }

        return $estado;
    }
}
