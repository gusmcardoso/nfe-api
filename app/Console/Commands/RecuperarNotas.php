<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EstadoNota;
use App\Jobs\ProcessarNotaJob;
use App\Models\Nota;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('notas:recuperar')]
#[Description('Recoloca na fila as notas paradas, por exemplo se o Redis perdeu o job')]
class RecuperarNotas extends Command
{
    private const MINUTOS_PARADA = 3;

    public function handle(): int
    {
        $limite = now()->subMinutes(self::MINUTOS_PARADA);
        $andamento = array_filter(EstadoNota::cases(), fn (EstadoNota $estado) => $estado->emAndamento());

        // Repetir um job não faz mal: o lock por nota e o estado garantem um passo de cada vez.
        $ids = Nota::query()
            ->whereIn('estado', $andamento)
            ->where('updated_at', '<', $limite)
            ->where(fn (Builder $q) => $q->whereNull('proxima_tentativa_em')->orWhere('proxima_tentativa_em', '<', $limite))
            ->orderBy('updated_at')
            ->limit(200)
            ->pluck('id');

        $ids->each(fn (string $id) => ProcessarNotaJob::dispatch($id));
        $this->info("Notas recolocadas na fila: {$ids->count()}.");

        return self::SUCCESS;
    }
}
