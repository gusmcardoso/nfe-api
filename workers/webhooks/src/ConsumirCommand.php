<?php

declare(strict_types=1);

namespace Entrega;

use Hyperf\Command\Command;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Coroutine\Concurrent;
use Hyperf\Redis\Redis;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

/** Lê a fila e entrega várias ao mesmo tempo: cada uma é uma corrotina do mesmo processo. */
class ConsumirCommand extends Command
{
    /** Provisório: o formato da mensagem entre o Laravel e este worker é a próxima etapa. */
    private const FILA = 'nfe:webhooks';

    public function __construct(
        private readonly Redis $redis,
        private readonly EntregarWebhook $entregar,
        private readonly StdoutLoggerInterface $log,
    ) {
        parent::__construct('webhooks:consumir');
    }

    protected function configure(): void
    {
        $this->setDescription('Entrega os webhooks da fila');
        $this->addOption('simultaneas', null, InputOption::VALUE_REQUIRED, 'Entregas ao mesmo tempo', '10');
        $this->addOption('ate-esvaziar', null, InputOption::VALUE_NONE, 'Termina quando a fila ficar vazia');
    }

    public function handle(): int
    {
        // Cheio, o create() espera uma vaga: o worker não tira da fila mais do que consegue entregar.
        $vagas = new Concurrent(max(1, (int) $this->input->getOption('simultaneas')));

        while (true) {
            $mensagem = $this->redis->brPop([self::FILA], 1);

            if (is_array($mensagem) && isset($mensagem[1])) {
                $vagas->create(fn () => $this->entregarUma((string) $mensagem[1]));
            } elseif ($this->input->getOption('ate-esvaziar')) {
                break;
            }
        }

        while (! $vagas->isEmpty()) {
            usleep(10_000);
        }

        return self::SUCCESS;
    }

    private function entregarUma(string $id): void
    {
        try {
            $this->entregar->executar($id);
            $this->log->info("Entrega {$id}: concluída.");
        } catch (Throwable $erro) {
            // Só a mensagem: o rastro poderia levar o segredo para o log.
            $this->log->error("Entrega {$id}: ".$erro->getMessage());
        }
    }
}
