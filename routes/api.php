<?php

declare(strict_types=1);

use App\Http\Controllers\NotaArquivoController;
use App\Http\Controllers\NotaController;
use App\Http\Controllers\ProdutoController;
use App\Http\Controllers\RegraTributariaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('regras-tributarias', [RegraTributariaController::class, 'index']);

    // whereNumber: um id com letras vira 404, e não um erro de tipo no Postgres.
    Route::get('produtos', [ProdutoController::class, 'index']);
    Route::post('produtos', [ProdutoController::class, 'store']);
    Route::get('produtos/{produto}', [ProdutoController::class, 'show'])->name('produtos.show')->where('produto', '[0-9]{1,18}');
    Route::put('produtos/{produto}', [ProdutoController::class, 'update'])->where('produto', '[0-9]{1,18}');

    Route::post('notas', [NotaController::class, 'store']);
    Route::get('notas/{nota}', [NotaController::class, 'show'])->name('notas.show')->whereUuid('nota');
    Route::get('notas/{nota}/xml', [NotaArquivoController::class, 'xml'])->whereUuid('nota');
    Route::get('notas/{nota}/danfe', [NotaArquivoController::class, 'danfe'])->whereUuid('nota');
    Route::put('notas/{nota}', [NotaController::class, 'update'])->whereUuid('nota');
});
