<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\EstadoNota;
use App\Jobs\ProcessarNotaJob;
use App\Models\ClienteApi;
use App\Models\Emitente;
use App\Models\Nota;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Aceita o pedido uma vez só, mesmo que ele chegue repetido ou ao mesmo tempo. */
class CriarNota
{
    public function __construct(private readonly MontarNota $montar) {}

    /**
     * @param  array<string, mixed>  $pedido
     *
     * @throws ChaveIdempotenciaReutilizada
     */
    public function executar(ClienteApi $cliente, string $chave, array $pedido): Nota
    {
        $hash = self::hash($pedido);

        if ($existente = $this->buscar($cliente, $chave, $hash)) {
            return $existente;
        }

        $emitente = Emitente::query()->sole();
        $montada = $this->montar->executar($emitente, $pedido);

        try {
            return DB::transaction(function () use ($cliente, $emitente, $chave, $hash, $montada): Nota {
                $nota = Nota::create([
                    ...$montada['nota'],
                    'cliente_api_id' => $cliente->id,
                    'emitente_id' => $emitente->id,
                    'chave_idempotencia' => $chave,
                    'hash_pedido' => $hash,
                    'estado' => EstadoNota::Pendente,
                ]);
                $nota->itens()->createMany($montada['itens']);
                $nota->eventos()->create(['para' => EstadoNota::Pendente, 'criado_em' => now()]);
                ProcessarNotaJob::dispatch($nota->id); // só vai para a fila depois do commit

                return $nota;
            });
        } catch (UniqueConstraintViolationException $erro) {
            // Outro pedido igual entrou entre a busca e a gravação. Quem decide é o índice único.
            return $this->buscar($cliente, $chave, $hash) ?? throw $erro;
        }
    }

    /**
     * Impressão digital do pedido. A ordem dos campos não importa; a dos itens, sim.
     *
     * @param  array<string, mixed>  $pedido
     */
    public static function hash(array $pedido): string
    {
        $ordenar = function (array $valor) use (&$ordenar): array {
            if (! array_is_list($valor)) {
                ksort($valor);
            }

            return array_map(fn ($v) => is_array($v) ? $ordenar($v) : $v, $valor);
        };

        return hash('sha256', json_encode($ordenar($pedido), JSON_THROW_ON_ERROR));
    }

    private function buscar(ClienteApi $cliente, string $chave, string $hash): ?Nota
    {
        $nota = Nota::query()->where('cliente_api_id', $cliente->id)->where('chave_idempotencia', $chave)->first();

        if ($nota !== null && ! hash_equals($nota->hash_pedido, $hash)) {
            throw new ChaveIdempotenciaReutilizada;
        }

        return $nota;
    }
}
