<?php

declare(strict_types=1);

namespace App\Certificado;

use NFePHP\Common\Certificate;
use NFePHP\Common\Exception\CertificateException;

/** Lê o .p12 e a senha de arquivos fora do repositório, montados só no worker. */
final readonly class LocalCertificateStore implements CertificateStore
{
    public function __construct(
        private string $arquivo,
        private string $arquivoDaSenha,
    ) {}

    public function abrir(): Certificate
    {
        $conteudo = $this->ler($this->arquivo, 'do certificado');
        $senha = rtrim($this->ler($this->arquivoDaSenha, 'da senha do certificado'), "\r\n");

        try {
            $certificado = Certificate::readPfx($conteudo, $senha);
        } catch (CertificateException) {
            // Sem encadear a exceção original: o rastro dela carrega a senha como argumento.
            throw new CertificadoIndisponivel('O certificado não abriu: senha errada ou arquivo corrompido.');
        }

        if ($certificado->isExpired()) {
            throw new CertificadoIndisponivel("O certificado venceu em {$certificado->getValidTo()->format('d/m/Y')}.");
        }

        return $certificado;
    }

    private function ler(string $caminho, string $oQue): string
    {
        $conteudo = is_file($caminho) && is_readable($caminho) ? file_get_contents($caminho) : false;

        if ($conteudo === false || $conteudo === '') {
            throw new CertificadoIndisponivel("O arquivo {$oQue} não existe, está vazio ou não pode ser lido: {$caminho}");
        }

        return $conteudo;
    }
}
