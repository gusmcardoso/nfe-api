<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ProdutoRequest;
use App\Http\Resources\ProdutoResource;
use App\Models\Produto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProdutoController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ProdutoResource::collection(Produto::query()->orderBy('codigo')->paginate(50));
    }

    public function store(ProdutoRequest $request): JsonResponse
    {
        $produto = Produto::create($request->validated());

        return ProdutoResource::make($produto)
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('produtos.show', $produto, absolute: false));
    }

    public function show(Produto $produto): ProdutoResource
    {
        return ProdutoResource::make($produto);
    }

    public function update(ProdutoRequest $request, Produto $produto): ProdutoResource
    {
        $produto->update($request->validated());

        return ProdutoResource::make($produto);
    }
}
