<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/** Contas em centavos inteiros. Com float, 0.1 + 0.2 não dá 0.3, e a SEFAZ recusa a nota por 1 centavo. */
final class Dinheiro
{
    /** Quantidade ("2.5") vezes preço, arredondado para o centavo mais próximo. */
    public static function totalDoItem(string $quantidade, int $precoCentavos): int
    {
        return self::dividirArredondando(self::decimosDeMilesimo($quantidade) * $precoCentavos, 10_000);
    }

    /** Percentual ("18.0000") de um valor. */
    public static function percentual(int $centavos, string $aliquota): int
    {
        return self::dividirArredondando($centavos * self::decimosDeMilesimo($aliquota), 1_000_000);
    }

    /** 1990 vira "19.90", o formato do XML. */
    public static function paraXml(int $centavos): string
    {
        return sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    }

    /** "2.5" vira 25000: um inteiro com 4 casas decimais. */
    private static function decimosDeMilesimo(string $numero): int
    {
        if (! preg_match('/^(\d{1,11})(?:\.(\d{1,4}))?$/D', $numero, $partes)) {
            throw new InvalidArgumentException("Número fora do formato: {$numero}");
        }

        return (int) $partes[1] * 10_000 + (int) str_pad($partes[2] ?? '', 4, '0');
    }

    private static function dividirArredondando(int $valor, int $divisor): int
    {
        return intdiv($valor + intdiv($divisor, 2), $divisor);
    }
}
