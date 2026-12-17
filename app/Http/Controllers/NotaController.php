<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ChaveIdempotenciaReutilizada;
use App\Actions\CorrigirNota;
use App\Actions\CriarNota;
use App\Actions\NotaNaoPodeSerCorrigida;
use App\Http\ProblemDetails;
use App\Http\Requests\NotaRequest;
use App\Http\Resources\NotaResource;
use App\Models\ClienteApi;
use App\Models\Nota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotaController extends Controller
{
    /** 202, e não 201: o pedido foi aceito, mas a nota ainda vai passar pela SEFAZ. */
    public function store(NotaRequest $request, CriarNota $criar): JsonResponse
    {
        $chave = $request->header('Idempotency-Key', '');

        if (! preg_match('/^[\x21-\x7E]{8,100}$/D', $chave)) {
            return ProblemDetails::resposta($request, 400, 'Envie o header Idempotency-Key, de 8 a 100 caracteres, único para cada venda.');
        }

        try {
            $nota = $criar->executar($this->cliente($request), $chave, $request->validated());
        } catch (ChaveIdempotenciaReutilizada) {
            return ProblemDetails::resposta($request, 422, 'Esta Idempotency-Key já foi usada em um pedido diferente.');
        }

        $resposta = NotaResource::make($nota)->response();

        // Pedido repetido vai sem Location: com 200, o PHP troca a resposta por um 302.
        return $nota->wasRecentlyCreated
            ? $resposta->setStatusCode(202)->header('Location', route('notas.show', $nota->id, absolute: false))
            : $resposta->setStatusCode(200);
    }

    public function show(Request $request, string $nota): NotaResource
    {
        return NotaResource::make($this->daConta($request, $nota));
    }

    /** Corrige uma nota rejeitada. As outras não podem mudar. */
    public function update(NotaRequest $request, CorrigirNota $corrigir, string $nota): JsonResponse
    {
        try {
            $corrigida = $corrigir->executar($this->daConta($request, $nota), $request->validated());
        } catch (NotaNaoPodeSerCorrigida) {
            return ProblemDetails::resposta($request, 409, 'Só uma nota rejeitada pode ser corrigida.');
        }

        return NotaResource::make($corrigida)->response()->setStatusCode(202);
    }

    /** Nota de outro cliente responde 404, e não 403: quem pergunta não descobre que ela existe. */
    private function daConta(Request $request, string $id): Nota
    {
        return Nota::query()->where('cliente_api_id', $this->cliente($request)->id)->findOrFail($id);
    }

    private function cliente(Request $request): ClienteApi
    {
        return $request->user('sanctum') ?? abort(401);
    }
}
