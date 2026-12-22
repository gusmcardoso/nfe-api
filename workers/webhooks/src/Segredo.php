<?php

declare(strict_types=1);

namespace Entrega;

use RuntimeException;
use SensitiveParameter;

/** Abre o que o cast "encrypted" do Laravel gravou: AES-256-CBC, com um HMAC que acusa alteração. */
final class Segredo
{
    private readonly string $chave;

    public function __construct(#[SensitiveParameter] string $appKey)
    {
        $chave = base64_decode(str_replace('base64:', '', $appKey), true);

        if ($chave === false || strlen($chave) !== 32) {
            throw new RuntimeException('APP_KEY ausente ou em formato inválido.');
        }

        $this->chave = $chave;
    }

    public function abrir(string $cifrado): string
    {
        $partes = json_decode((string) base64_decode($cifrado, true), true);

        if (! is_array($partes) || ! is_string($partes['iv'] ?? null) || ! is_string($partes['value'] ?? null) || ! is_string($partes['mac'] ?? null)) {
            throw new RuntimeException('Segredo do webhook em formato desconhecido.');
        }

        // Confere o HMAC antes de decifrar.
        if (! hash_equals(hash_hmac('sha256', $partes['iv'].$partes['value'], $this->chave), $partes['mac'])) {
            throw new RuntimeException('Segredo do webhook alterado, ou cifrado com outra APP_KEY.');
        }

        $aberto = openssl_decrypt($partes['value'], 'aes-256-cbc', $this->chave, 0, (string) base64_decode($partes['iv'], true));

        return $aberto === false ? throw new RuntimeException('Não foi possível abrir o segredo do webhook.') : $aberto;
    }
}
