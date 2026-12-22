<?php

declare(strict_types=1);

namespace Entrega;

use App\Webhooks\Mensagem;
use Hyperf\Command\Command;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Coroutine\Concurrent;
use Hyperf\Coroutine\Coroutine;
use Swoole\Process;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

use function Hyperf\Support\env;

/** Lê a fila e entrega várias ao mesmo tempo: cada uma é uma corrotina do mesmo processo. */
class ConsumirCommand extends Command
{
    private bool $parar = false;

    public function __construct(
        private readonly Fila $fila,
        private readonly EntregarWebhook $entregar,
        private readonly StdoutLoggerInterface $log,
    ) {
        parent::__construct('webhooks:consumir');
    }

    protected function configure(): void
    {
        $this->setDescription('Entrega os webhooks da fila');
        $this->addOption('simultaneas', null, InputOption::VALUE_REQUIRED, 'Entregas ao mesmo tempo', (string) env('WEBHOOK_SIMULTANEAS', 50));
    }

    public function handle(): int
    {
        // docker stop manda SIGTERM: para de ler a fila e termina o que já começou.
        foreach ([SIGTERM, SIGINT] as $sinal) {
            Process::signal($sinal, fn () => $this->parar = true);
        }

        Coroutine::create(function (): void {
            while (! $this->parar) {
                $this->semDerrubar(fn () => $this->fila->moverVencidas());
                Coroutine::sleep(1);
            }
        });

        // Cheio, o create() espera uma vaga: o worker não tira da fila mais do que consegue entregar.
        $simultaneas = max(1, (int) $this->input->getOption('simultaneas'));
        $vagas = new Concurrent($simultaneas);
        $this->log->info("Pronto para até {$simultaneas} entregas ao mesmo tempo.");

        while (! $this->parar) {
            $mensagem = $this->semDerrubar(fn () => $this->fila->proxima());

            if (is_string($mensagem)) {
                $vagas->create(fn () => $this->semDerrubar(fn () => $this->entregarUma($mensagem), esperar: false));
            }
        }

        // Não precisa esperar aqui: o processo só termina quando a última corrotina acaba.
        $this->log->info("Parando. Entregas em andamento: {$vagas->getRunningCoroutineCount()}.");

        return self::SUCCESS;
    }

    private function entregarUma(string $mensagem): void
    {
        $id = Mensagem::ler($mensagem);
        $estado = $this->entregar->executar($id);

        if ($estado !== null) {
            $this->log->info("Entrega {$id}: {$estado}.");
        }
    }

    /** Um erro inesperado não derruba o worker. A entrega continua pendente no banco e volta depois. */
    private function semDerrubar(callable $tarefa, bool $esperar = true): mixed
    {
        try {
            return $tarefa();
        } catch (Throwable $erro) {
            // Só a mensagem: o rastro poderia levar o segredo para o log.
            $this->log->error($erro::class.': '.$erro->getMessage());

            if ($esperar) {
                Coroutine::sleep(1); // Redis fora do ar: não insiste sem parar
            }

            return null;
        }
    }
}
