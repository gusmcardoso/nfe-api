<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\EstadoNota;
use App\Http\ProblemDetails;
use App\Jobs\GerarDanfeJob;
use App\Models\ClienteApi;
use App\Models\Nota;
use App\Nfe\Danfe;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as RespostaHttp;

class NotaArquivoController extends Controller
{
    public function xml(Request $request, string $nota): RespostaHttp
    {
        $nota = $this->daConta($request, $nota);

        return $nota->estado === EstadoNota::Autorizada
            ? $this->arquivo((string) $nota->xml_autorizado, 'application/xml', "{$nota->chave}-procNFe.xml")
            : $this->aindaNao($request);
    }

    public function danfe(Request $request, string $nota, Danfe $danfe): RespostaHttp
    {
        $nota = $this->daConta($request, $nota);

        if ($nota->estado !== EstadoNota::Autorizada) {
            return $this->aindaNao($request);
        }

        $pdf = $danfe->ler($nota);

        if ($pdf === null) {
            GerarDanfeJob::dispatch($nota->id); // ainda na fila, ou o arquivo se perdeu: gera de novo

            return ProblemDetails::resposta($request, 409, 'O DANFE está sendo gerado. Tente de novo em instantes.', headers: ['Retry-After' => '5']);
        }

        return $this->arquivo($pdf, 'application/pdf', "{$nota->chave}.pdf");
    }

    private function arquivo(string $conteudo, string $tipo, string $nome): Response
    {
        return response($conteudo, 200, [
            'Content-Type' => $tipo,
            'Content-Disposition' => "attachment; filename=\"{$nome}\"",
            'Cache-Control' => 'private, no-store', // tem dados do cliente
        ]);
    }

    private function aindaNao(Request $request): RespostaHttp
    {
        return ProblemDetails::resposta($request, 409, 'O arquivo só existe depois que a nota é autorizada.');
    }

    private function daConta(Request $request, string $id): Nota
    {
        $cliente = $request->user('sanctum');

        return Nota::query()->where('cliente_api_id', $cliente instanceof ClienteApi ? $cliente->id : abort(401))->findOrFail($id);
    }
}
