<?php

declare(strict_types=1);

use App\Webhooks\DestinoProibido;
use App\Webhooks\DestinoSeguro;

it('aceita https em endereço público', function () {
    $destino = (new DestinoSeguro(resolver: fn () => ['93.184.215.14']))->conferir('https://loja.exemplo:8443/aviso');

    expect($destino)->toBe(['host' => 'loja.exemplo', 'porta' => 8443, 'ip' => '93.184.215.14']);
});

it('recusa destino perigoso', function (string $url, array $ips = ['93.184.215.14']) {
    (new DestinoSeguro(resolver: fn () => $ips))->conferir($url);
})->with([
    'sem https' => ['http://loja.exemplo'],
    'outro protocolo' => ['file:///etc/passwd'],
    'com senha na URL' => ['https://a:b@loja.exemplo'],
    'credenciais da AWS' => ['https://169.254.169.254/latest/meta-data'],
    'a própria máquina' => ['https://127.0.0.1'],
    'IPv6 local' => ['https://[::1]/'],
    'nome que aponta para a rede interna' => ['https://loja.exemplo', ['10.0.0.5']],
    'um público e um interno' => ['https://loja.exemplo', ['93.184.215.14', '192.168.0.1']],
    'rede compartilhada' => ['https://loja.exemplo', ['100.64.0.1']],
    'nome que não existe' => ['https://loja.exemplo', []],
])->throws(DestinoProibido::class);
