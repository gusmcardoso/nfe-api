<?php

declare(strict_types=1);

namespace App\Certificado;

use App\Models\Emitente;
use NFePHP\Common\Certificate;
use RuntimeException;

/**
 * Cria um certificado falso na hora, com o CNPJ no mesmo campo da ICP-Brasil.
 * Serve para rodar com a SEFAZ simulada e nos testes: assim nenhum .p12 precisa ir para o repositório.
 */
final class CertificadoFicticioStore implements CertificateStore
{
    private ?Certificate $certificado = null;

    public function abrir(): Certificate
    {
        if ($this->certificado === null) {
            $senha = bin2hex(random_bytes(16));
            $this->certificado = Certificate::readPfx(self::p12(Emitente::query()->sole()->cnpj, $senha), $senha);
        }

        return $this->certificado;
    }

    public static function p12(string $cnpj, string $senha, int $dias = 30): string
    {
        $arquivo = tmpfile() ?: throw new RuntimeException('Sem pasta temporária.'); // some sozinho no fim
        fwrite($arquivo, <<<CNF
            [req]
            distinguished_name = dn
            [dn]
            [v3]
            subjectAltName = otherName:2.16.76.1.3.3;PRINTABLESTRING:{$cnpj}
            CNF);

        $opcoes = ['config' => stream_get_meta_data($arquivo)['uri'] ?? '', 'x509_extensions' => 'v3', 'digest_alg' => 'sha256', 'private_key_bits' => 2048];
        $chave = openssl_pkey_new($opcoes) ?: throw new RuntimeException('Chave não gerada.');
        $pedido = openssl_csr_new(['commonName' => "CERTIFICADO FICTICIO:{$cnpj}"], $chave, $opcoes);
        $certificado = is_bool($pedido) ? false : openssl_csr_sign($pedido, null, $chave, $dias, $opcoes);

        if ($certificado === false || ! openssl_pkcs12_export($certificado, $p12, $chave, $senha)) {
            throw new RuntimeException('Certificado fictício não gerado.');
        }

        return $p12;
    }
}
