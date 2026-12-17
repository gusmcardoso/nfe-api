<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Diz se a API consegue trabalhar agora. É diferente do /up, que só diz que o PHP está no ar:
 * com o banco fora, reiniciar o PHP não ajuda, mas também não adianta mandar requisições.
 */
class ProntoController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $servicos = [
            'banco' => $this->responde(fn () => DB::select('select 1')),
            'fila' => $this->responde(fn () => Redis::connection()->command('ping')),
        ];

        $pronto = ! in_array(false, $servicos, true);

        return response()->json([
            'pronto' => $pronto,
            'servicos' => array_map(fn (bool $ok) => $ok ? 'ok' : 'indisponível', $servicos),
        ], $pronto ? 200 : 503, options: JSON_UNESCAPED_UNICODE);
    }

    private function responde(callable $teste): bool
    {
        try {
            $teste();

            return true;
        } catch (Throwable $erro) {
            report($erro); // o motivo vai para o log, não para quem chamou

            return false;
        }
    }
}
