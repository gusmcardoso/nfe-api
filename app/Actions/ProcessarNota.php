<?php

declare(strict_types=1);

namespace App\Actions;

use App\Certificado\CertificadoIndisponivel;
use App\Enums\EstadoNota;
use App\Jobs\ProcessarNotaJob;
use App\Models\Nota;
use App\Nfe\AssinadorNfe;
use App\Nfe\NfeXmlBuilder;
use App\Nfe\NotaInvalida;
use App\Sefaz\RespostaSefaz;
use App\Sefaz\SefazGateway;
use App\Sefaz\SefazSemResposta;
use App\Sefaz\SituacaoSefaz;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use NFePHP\NFe\Complements;
use NFePHP\NFe\Exception\DocumentsException;

/**
 * Leva a nota um passo adiante e agenda o próximo, se houver.
 * Um passo por job: cada um faz no máximo uma chamada à SEFAZ e cabe no tempo limite do worker.
 */
class ProcessarNota
{
    /** Espera entre tentativas, em segundos. Depois da última, repete a cada 30 minutos. */
    private const ESPERAS = [15, 30, 60, 120, 300, 600, 1800];

    private const ESPERA_CONSUMO_INDEVIDO = 3600;

    /** Maior que o tempo limite do job (60 s): o lock não vence com o trabalho no meio. */
    private const SEGUNDOS_DO_LOCK = 120;

    public function __construct(
        private readonly ReservarNumero $reservarNumero,
        private readonly NfeXmlBuilder $builder,
        private readonly AssinadorNfe $assinador,
        private readonly SefazGateway $sefaz,
    ) {}

    public function executar(string $id): void
    {
        $lock = Cache::lock("nota:{$id}", self::SEGUNDOS_DO_LOCK);

        if (! $lock->get()) {
            return; // outro worker está com esta nota e agenda o próximo passo
        }

        try {
            $nota = Nota::with('emitente')->findOrFail($id);

            if (! $nota->estado->emAndamento() || $nota->proxima_tentativa_em?->isFuture()) {
                return;
            }

            match ($nota->estado) {
                EstadoNota::Pendente => $this->assinar($nota),
                EstadoNota::Assinada => $this->enviar($nota),
                EstadoNota::Incerta => $this->consultar($nota),
                default => null, // autorizada ou rejeitada: já saiu acima
            };
        } finally {
            $lock->release();
        }

        if ($nota->estado->emAndamento()) {
            ProcessarNotaJob::dispatch($nota->id)->delay($nota->proxima_tentativa_em);
        }
    }

    private function assinar(Nota $nota): void
    {
        $this->reservarNumero->executar($nota);

        try {
            $assinada = $this->assinador->assinar($nota->emitente, $this->builder->montar($nota, CarbonImmutable::now()));
        } catch (NotaInvalida $erro) {
            $nota->mudarEstado(EstadoNota::Rejeitada, ['motivo' => $erro->getMessage()]);

            return;
        } catch (CertificadoIndisponivel $erro) {
            Log::error('Nota parada: certificado indisponível.', ['nota' => $nota->id, 'motivo' => $erro->getMessage()]);
            $this->esperar($nota);

            return;
        }

        // Gravado ANTES do envio. A chave tem uma parte sorteada: se o XML fosse montado de novo
        // depois de uma resposta perdida, a chave mudaria e a nota original nunca seria achada.
        $nota->mudarEstado(EstadoNota::Assinada, [
            'chave' => $assinada['chave'],
            'xml_assinado' => $assinada['xml'],
            ...$this->semEspera(),
        ]);
    }

    private function enviar(Nota $nota): void
    {
        // Se o worker morrer bem aqui, a nota continua "assinada" e o mesmo XML é reenviado.
        // Caso a SEFAZ já a tenha, responde 204 (duplicada) e nós consultamos.
        try {
            $resposta = $this->sefaz->enviar($nota->emitente, (string) $nota->xml_assinado);
        } catch (SefazSemResposta $erro) {
            $nota->mudarEstado(EstadoNota::Incerta, ['motivo' => $erro->getMessage()]);
            $this->esperar($nota);

            return;
        }

        $this->aplicar($nota, $resposta);
    }

    private function consultar(Nota $nota): void
    {
        try {
            $resposta = $this->sefaz->consultar($nota->emitente, (string) $nota->chave);
        } catch (SefazSemResposta) {
            $this->esperar($nota);

            return;
        }

        $this->aplicar($nota, $resposta);
    }

    private function aplicar(Nota $nota, RespostaSefaz $resposta): void
    {
        $retorno = ['cstat' => $resposta->cstat, 'motivo' => $resposta->motivo];
        $estava = $nota->estado;

        switch ($resposta->situacao) {
            case SituacaoSefaz::Autorizada:
                $this->autorizar($nota, $resposta);
                break;

            case SituacaoSefaz::Rejeitada:
                $nota->mudarEstado(EstadoNota::Rejeitada, [...$retorno, ...$this->semEspera()]);
                break;

            case SituacaoSefaz::NaoConsta:
                // A SEFAZ não tem a nota: pode reenviar, e é o mesmo XML, com a mesma chave.
                if ($estava === EstadoNota::Incerta) {
                    $nota->mudarEstado(EstadoNota::Assinada, $retorno);
                }
                $this->esperar($nota);
                break;

            case SituacaoSefaz::Duplicada:
                if ($estava === EstadoNota::Assinada) {
                    $nota->mudarEstado(EstadoNota::Incerta, [...$retorno, ...$this->semEspera()]);
                } else {
                    $this->esperar($nota);
                }
                break;

            case SituacaoSefaz::EmProcessamento:
                if ($estava === EstadoNota::Assinada) {
                    $nota->mudarEstado(EstadoNota::Incerta, $retorno);
                }
                $this->esperar($nota);
                break;

            case SituacaoSefaz::Indisponivel:
                $this->esperar($nota);
                break;

            case SituacaoSefaz::ConsumoIndevido:
                $this->esperar($nota, self::ESPERA_CONSUMO_INDEVIDO);
                break;

            case SituacaoSefaz::Desconhecida:
                Log::warning('Resposta da SEFAZ não reconhecida.', ['nota' => $nota->id, ...$retorno]);
                $this->esperar($nota);
                break;
        }
    }

    private function autorizar(Nota $nota, RespostaSefaz $resposta): void
    {
        try {
            // Junta o protocolo ao XML. Aqui a biblioteca confere se a SEFAZ autorizou exatamente
            // o que assinamos, comparando a chave e o resumo criptográfico.
            $autorizado = Complements::toAuthorize((string) $nota->xml_assinado, $resposta->xml);
        } catch (DocumentsException $erro) {
            Log::critical('O protocolo não corresponde ao XML guardado.', ['nota' => $nota->id, 'motivo' => $erro->getMessage()]);
            $this->esperar($nota, self::ESPERA_CONSUMO_INDEVIDO);

            return;
        }

        $nota->mudarEstado(EstadoNota::Autorizada, [
            'cstat' => $resposta->cstat,
            'motivo' => $resposta->motivo,
            'protocolo' => $resposta->protocolo,
            'autorizada_em' => $resposta->recebidaEm,
            'xml_autorizado' => $autorizado,
            ...$this->semEspera(),
        ]);
    }

    private function esperar(Nota $nota, ?int $segundos = null): void
    {
        $segundos ??= self::ESPERAS[min($nota->tentativas, count(self::ESPERAS) - 1)];

        $nota->update([
            'tentativas' => $nota->tentativas + 1,
            'proxima_tentativa_em' => now()->addSeconds($segundos),
        ]);
    }

    /** @return array{tentativas: int, proxima_tentativa_em: null} */
    private function semEspera(): array
    {
        return ['tentativas' => 0, 'proxima_tentativa_em' => null];
    }
}
