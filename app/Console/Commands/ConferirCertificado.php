<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Certificado\CertificadoIndisponivel;
use App\Certificado\LocalCertificateStore;
use App\Models\Emitente;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('certificado:conferir')]
#[Description('Confere se o certificado abre, a validade e se é do emitente cadastrado')]
class ConferirCertificado extends Command
{
    public function handle(LocalCertificateStore $store): int
    {
        try {
            $certificado = $store->abrir();
        } catch (CertificadoIndisponivel $erro) {
            $this->error($erro->getMessage());

            return self::FAILURE;
        }

        $this->info("O certificado abre e vale até {$certificado->getValidTo()->format('d/m/Y')}.");

        $emitente = Emitente::query()->first();

        // O certificado pode ser da matriz: a SEFAZ compara só a raiz (8 primeiros) do CNPJ.
        if ($emitente === null || substr($emitente->cnpj, 0, 8) !== substr((string) $certificado->getCnpj(), 0, 8)) {
            $this->error('O certificado não é do emitente cadastrado. Confira os EMITENTE_* no .env e veja "Usar a SEFAZ de homologação" no README.');

            return self::FAILURE;
        }

        $this->info('O certificado é do emitente cadastrado.');

        return self::SUCCESS;
    }
}
