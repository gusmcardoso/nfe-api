<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Nota;
use App\Models\Numeracao;
use Illuminate\Support\Facades\DB;

/** Dá à nota o próximo número da série, sem repetir mesmo com vários workers ao mesmo tempo. */
class ReservarNumero
{
    public function executar(Nota $nota): void
    {
        if ($nota->numero !== null) {
            return; // rejeitada e corrigida, ou job que parou no meio: usa o mesmo número
        }

        DB::transaction(function () use ($nota): void {
            // SELECT ... FOR UPDATE: quem chega depois espera aqui até esta transação terminar.
            $numeracao = Numeracao::query()
                ->where('emitente_id', $nota->emitente_id)
                ->where('modelo', $nota->modelo)
                ->where('serie', config()->integer('nfe.serie'))
                ->lockForUpdate()
                ->sole();

            $nota->update(['serie' => $numeracao->serie, 'numero' => $numeracao->proximo_numero]);
            $numeracao->update(['proximo_numero' => $numeracao->proximo_numero + 1]);
        });
    }
}
