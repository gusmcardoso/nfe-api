<?php

declare(strict_types=1);

namespace App\Nfe;

use InvalidArgumentException;

/** Divide o desconto da venda entre os itens, na proporção do valor de cada um. */
final class RateioDesconto
{
    /**
     * @param  list<int>  $totais  valor de cada item, em centavos
     * @return list<int> desconto de cada item; a soma é sempre igual ao desconto pedido
     */
    public static function ratear(int $desconto, array $totais): array
    {
        $soma = array_sum($totais);

        if ($desconto < 0 || $desconto > $soma) {
            throw new InvalidArgumentException('O desconto deve ficar entre zero e o total dos itens.');
        }

        if ($desconto === 0) {
            return array_map(fn () => 0, $totais);
        }

        $partes = array_map(fn (int $total) => intdiv($desconto * $total, $soma), $totais);
        $restos = array_map(fn (int $total) => ($desconto * $total) % $soma, $totais);

        // Os centavos que sobram vão, um a um, para quem mais perdeu no arredondamento.
        // Jogar tudo no último item poderia deixá-lo com desconto maior que o preço.
        arsort($restos);
        $sobra = $desconto - array_sum($partes);

        foreach (array_slice(array_keys($restos), 0, $sobra) as $indice) {
            $partes[$indice]++;
        }

        return array_values($partes);
    }
}
