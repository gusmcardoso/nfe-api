<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Certificado\CertificadoIndisponivel;
use App\Models\Emitente;
use App\Sefaz\NfephpSefazGateway;
use App\Sefaz\SefazSemResposta;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sefaz:status')]
#[Description('Pergunta à SEFAZ de homologação se o serviço está no ar, sem enviar nota')]
class StatusSefaz extends Command
{
    public function handle(NfephpSefazGateway $sefaz): int
    {
        try {
            $resposta = $sefaz->status(Emitente::query()->sole());
        } catch (CertificadoIndisponivel|SefazSemResposta $erro) {
            $this->error($erro->getMessage());

            return self::FAILURE;
        }

        $this->info("{$resposta->cstat} {$resposta->motivo}"); // 107 = em operação

        return $resposta->cstat === '107' ? self::SUCCESS : self::FAILURE;
    }
}
