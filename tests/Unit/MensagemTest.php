<?php

declare(strict_types=1);

use App\Webhooks\Mensagem;

const ID_DE_ENTREGA = '01a29ec6-daf9-7cd0-bd87-3a03d3527574';

it('tem o formato combinado entre os dois serviços', function () {
    expect(Mensagem::criar(ID_DE_ENTREGA))->toBe('{"versao":1,"entrega_id":"'.ID_DE_ENTREGA.'"}')
        ->and(Mensagem::ler(Mensagem::criar(ID_DE_ENTREGA)))->toBe(ID_DE_ENTREGA);
});

it('recusa mensagem que não entende', function (string $mensagem) {
    expect(fn () => Mensagem::ler($mensagem))->toThrow(InvalidArgumentException::class);
})->with([
    'não é JSON' => ['oi'],
    'outra versão' => ['{"versao":2,"entrega_id":"'.ID_DE_ENTREGA.'"}'],
    'sem versão' => ['{"entrega_id":"'.ID_DE_ENTREGA.'"}'],
    'sem id' => ['{"versao":1}'],
    'id que não é UUID' => ['{"versao":1,"entrega_id":"1 or 1=1"}'],
]);
