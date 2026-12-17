<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Roda a mesma tarefa em vários processos, largando todos juntos. */
final class EmParalelo
{
    /**
     * @param  Closure(int): mixed  $tarefa  recebe o número do processo
     * @return list<mixed> o que cada processo devolveu
     */
    public static function rodar(int $processos, Closure $tarefa): array
    {
        DB::disconnect(); // cada processo abre a própria conexão
        $largada = microtime(true) + 0.3;
        $filhos = [];

        foreach (range(1, $processos) as $i) {
            $arquivo = tempnam(sys_get_temp_dir(), 'paralelo') ?: throw new RuntimeException('Sem pasta temporária.');
            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Não foi possível criar o processo.');
            }

            if ($pid === 0) {
                // Tudo dentro do try: um erro que escapasse faria o filho rodar o resto da suíte.
                try {
                    usleep((int) max(0, ($largada - microtime(true)) * 1_000_000));
                    $resultado = ['ok' => $tarefa($i)];
                } catch (Throwable $erro) {
                    $resultado = ['erro' => $erro->getMessage()];
                }

                file_put_contents($arquivo, serialize($resultado));
                posix_kill(posix_getpid(), SIGKILL); // sem rodar o encerramento do Pest no filho
            }

            $filhos[$pid] = $arquivo;
        }

        $respostas = [];

        foreach ($filhos as $pid => $arquivo) {
            pcntl_waitpid($pid, $status);
            $resultado = unserialize((string) file_get_contents($arquivo));
            unlink($arquivo);

            if (! is_array($resultado) || ! array_key_exists('ok', $resultado)) {
                throw new RuntimeException('Um processo falhou: '.($resultado['erro'] ?? 'sem resposta'));
            }

            $respostas[] = $resultado['ok'];
        }

        return $respostas;
    }
}
