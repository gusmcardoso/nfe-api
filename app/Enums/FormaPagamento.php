<?php

declare(strict_types=1);

namespace App\Enums;

enum FormaPagamento: string
{
    case Dinheiro = 'dinheiro';
    case Credito = 'credito';
    case Debito = 'debito';
    case Fiado = 'fiado';
    case Boleto = 'boleto';
    case Pix = 'pix';

    /** Código da forma de pagamento na NF-e (tPag). */
    public function codigo(): string
    {
        return match ($this) {
            self::Dinheiro => '01',
            self::Credito => '03',
            self::Debito => '04',
            self::Fiado => '05', // crédito da própria loja
            self::Boleto => '15',
            self::Pix => '17',
        };
    }

    /** Estas formas exigem dizer se a maquininha é integrada ao sistema. */
    public function exigeIntegracao(): bool
    {
        return in_array($this, [self::Credito, self::Debito, self::Pix], true);
    }

    public function aPrazo(): bool
    {
        return in_array($this, [self::Fiado, self::Boleto], true);
    }
}
