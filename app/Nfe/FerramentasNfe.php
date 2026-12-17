<?php

declare(strict_types=1);

namespace App\Nfe;

use App\Models\Emitente;
use NFePHP\Common\Certificate;
use NFePHP\NFe\Tools;

/** Cria o objeto principal da sped-nfe, sempre em homologação. */
final class FerramentasNfe
{
    public static function criar(Emitente $emitente, Certificate $certificado): Tools
    {
        $fuso = date_default_timezone_get();

        try {
            $tools = new Tools(json_encode([
                'atualizacao' => '2026-01-01 00:00:00',
                'tpAmb' => Homologacao::TP_AMB,
                'razaosocial' => $emitente->razao_social,
                'siglaUF' => $emitente->uf,
                'cnpj' => $emitente->cnpj,
                'schemes' => NfeXmlBuilder::SCHEMA,
                'versao' => '4.00',
            ], JSON_THROW_ON_ERROR), $certificado);
        } finally {
            // A biblioteca troca o fuso do PHP inteiro. No worker, que não reinicia a cada job,
            // todas as datas seguintes seriam gravadas com 3 horas de diferença.
            date_default_timezone_set($fuso);
        }

        $tools->model(55);

        return $tools;
    }
}
