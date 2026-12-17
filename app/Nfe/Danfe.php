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
        $pdf = (new DanfeDaBiblioteca($nota->xml_autorizado ?? throw new RuntimeException('A nota não está autorizada.')))->render();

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
