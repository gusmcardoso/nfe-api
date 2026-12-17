<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\RegraTributariaResource;
use App\Models\RegraTributaria;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Só leitura: imposto é cadastrado por quem cuida do serviço, não por quem tem um token. */
class RegraTributariaController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return RegraTributariaResource::collection(RegraTributaria::query()->orderBy('nome')->get());
    }
}
