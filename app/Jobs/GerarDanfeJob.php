<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Nota;
use App\Nfe\Danfe;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Separado da emissão: se o PDF falhar, a nota continua autorizada e só ele é refeito. */
class GerarDanfeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 30;

    public function __construct(public readonly string $notaId)
    {
        $this->afterCommit();
    }

    public function handle(Danfe $danfe): void
    {
        $danfe->gerar(Nota::findOrFail($this->notaId));
    }
}
