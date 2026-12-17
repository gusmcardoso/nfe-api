<?php

declare(strict_types=1);

use App\Enums\EstadoNota;

it('só permite as transições previstas', function () {
    $permitidas = [];

    foreach (EstadoNota::cases() as $de) {
        foreach (EstadoNota::cases() as $para) {
            if ($de->podeIrPara($para)) {
                $permitidas[] = "{$de->value} > {$para->value}";
            }
        }
    }

    expect($permitidas)->toBe([
        'pendente > assinada',
        'pendente > rejeitada',
        'assinada > incerta',
        'assinada > autorizada',
        'assinada > rejeitada',
        'incerta > assinada',
        'incerta > autorizada',
        'incerta > rejeitada',
        'rejeitada > pendente',
    ]);
});
