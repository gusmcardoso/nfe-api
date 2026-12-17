<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/** Cria um certificado falso na hora, com o CNPJ no mesmo campo da ICP-Brasil. Nada é versionado. */
final class CertificadoDeTeste
{
    public const SENHA = 'Senha#Secreta-9173';

    public static function p12(string $cnpj = '11222333000181', int $dias = 30): string
    {
        $config = tempnam(sys_get_temp_dir(), 'cnf') ?: throw new RuntimeException('Sem pasta temporária.');
        file_put_contents($config, <<<CNF
            [req]
            distinguished_name = dn
            [dn]
            [v3]
            subjectAltName = otherName:2.16.76.1.3.3;PRINTABLESTRING:{$cnpj}
            CNF);

        $opcoes = ['config' => $config, 'x509_extensions' => 'v3', 'digest_alg' => 'sha256', 'private_key_bits' => 2048];
        $chave = openssl_pkey_new($opcoes) ?: throw new RuntimeException('Chave não gerada.');
        $pedido = openssl_csr_new(['commonName' => "LOJA EXEMPLO LTDA:{$cnpj}"], $chave, $opcoes);
        $certificado = is_bool($pedido) ? false : openssl_csr_sign($pedido, null, $chave, $dias, $opcoes);
        unlink($config);

        if ($certificado === false || ! openssl_pkcs12_export($certificado, $p12, $chave, self::SENHA)) {
            throw new RuntimeException('Certificado de teste não gerado: '.openssl_error_string());
        }

        return $p12;
    }
}
