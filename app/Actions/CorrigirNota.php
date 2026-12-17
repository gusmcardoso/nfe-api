<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\EstadoNota;
use App\Jobs\ProcessarNotaJob;
use App\Models\Nota;
use Illuminate\Support\Facades\DB;

/** Troca os dados de uma nota rejeitada e a coloca de volta no começo, com o mesmo número. */
class CorrigirNota
{
    /** Nestes casos o número já foi gasto na SEFAZ: denegada, inutilizada ou usado por outra chave. */
    private const NUMERO_GASTO = ['110', '205', '206', '301', '302', '303', '539', '613'];

    public function __construct(private readonly MontarNota $montar) {}

    /**
     * @param  array<string, mixed>  $pedido
     *
     * @throws NotaNaoPodeSerCorrigida
     */
    public function executar(Nota $nota, array $pedido): Nota
    {
        $montada = $this->montar->executar($nota->emitente, $pedido);

        return DB::transaction(function () use ($nota, $montada): Nota {
            $nota = Nota::query()->lockForUpdate()->findOrFail($nota->id);

            if ($nota->estado !== EstadoNota::Rejeitada) {
                throw new NotaNaoPodeSerCorrigida;
            }

            // Série trocada na configuração: a nota recomeça nela, com outro número.
            $outroNumero = in_array($nota->cstat, self::NUMERO_GASTO, true) || $nota->serie !== config()->integer('nfe.serie');
            $numero = $outroNumero ? ['serie' => null, 'numero' => null] : [];

            $nota->itens()->delete();
            $nota->itens()->createMany($montada['itens']);
            $nota->mudarEstado(EstadoNota::Pendente, [
                ...$montada['nota'],
                ...$numero,
                'chave' => null,
                'xml_assinado' => null,
                'cstat' => null,
                'motivo' => null,
                'tentativas' => 0,
                'proxima_tentativa_em' => null,
            ]);

            ProcessarNotaJob::dispatch($nota->id);

            return $nota;
        });
    }
}
