<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Todo erro da API no mesmo formato, o "problem details" da RFC 9457. */
final class ProblemDetails
{
    private const DETALHES = [
        400 => 'A requisição está malformada.',
        401 => 'Envie um token válido no header Authorization: Bearer <token>.',
        403 => 'O token não tem permissão para esta ação.',
        404 => 'O recurso não existe.',
        405 => 'Este endereço não aceita este método HTTP.',
        409 => 'Conflito com um registro que já existe.',
        413 => 'O corpo da requisição é grande demais.',
        422 => 'Há campos inválidos. Veja "errors".',
        429 => 'Muitas requisições. Espere o tempo do header Retry-After.',
        500 => 'Erro interno. O motivo foi registrado no log.',
        503 => 'Serviço temporariamente indisponível.',
    ];

    public static function deExcecao(Throwable $erro, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') || $erro instanceof HttpResponseException) {
            return null; // o Laravel cuida
        }

        return match (true) {
            $erro instanceof ValidationException => self::resposta($request, 422, extras: ['errors' => $erro->errors()]),
            $erro instanceof AuthenticationException => self::resposta($request, 401, headers: ['WWW-Authenticate' => 'Bearer']),
            $erro instanceof AuthorizationException => self::resposta($request, 403),
            // Dois cadastros iguais ao mesmo tempo: os dois passam na validação, o banco recusa um.
            $erro instanceof UniqueConstraintViolationException => self::resposta($request, 409),
            $erro instanceof HttpExceptionInterface => self::resposta($request, $erro->getStatusCode(), headers: $erro->getHeaders()),
            // Nunca a mensagem da exceção: ela pode ter SQL, caminho de arquivo ou segredo.
            default => self::resposta($request, 500),
        };
    }

    /**
     * @param  array<string, mixed>  $extras
     * @param  array<string, mixed>  $headers
     */
    public static function resposta(
        Request $request,
        int $status,
        ?string $detalhe = null,
        array $extras = [],
        array $headers = [],
    ): JsonResponse {
        return response()->json([
            'type' => 'about:blank',
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'detail' => $detalhe ?? self::DETALHES[$status] ?? 'A requisição não pôde ser atendida.',
            'instance' => '/'.$request->path(),
            ...$extras,
        ], $status, [...$headers, 'Content-Type' => 'application/problem+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
