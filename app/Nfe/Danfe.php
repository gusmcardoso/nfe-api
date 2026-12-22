<?php

declare(strict_types=1);

namespace App\Nfe;

use App\Models\Nota;
use Illuminate\Support\Facades\Storage;
use NFePHP\DA\NFe\Danfe as DanfeDaBiblioteca;
use RuntimeException;

/** O PDF da nota. Fica no Storage do Laravel: na máquina é uma pasta; na AWS será o S3. */
class Danfe
{
    public function gerar(Nota $nota): void
    {
        $xml = $nota->xml_autorizado ?? throw new RuntimeException('A nota não está autorizada.');
        $fuso = date_default_timezone_get();

        try {
            // O "Impresso em" usa o fuso do PHP, que aqui é UTC. Troca só durante a geração:
            // o worker não reinicia a cada job, e o resto do sistema grava datas em UTC.
            date_default_timezone_set(config()->string('nfe.fuso'));
            $pdf = (new DanfeDaBiblioteca($xml))->render();
        } finally {
            date_default_timezone_set($fuso);
        }

        if (! str_starts_with($pdf, '%PDF')) {
            throw new RuntimeException('O DANFE gerado não é um PDF.');
        }

        Storage::put(self::caminho($nota), $pdf);
    }

    public function ler(Nota $nota): ?string
    {
        return Storage::exists(self::caminho($nota)) ? Storage::get(self::caminho($nota)) : null;
    }

    private static function caminho(Nota $nota): string
    {
        return "danfes/{$nota->chave}.pdf";
    }
}
