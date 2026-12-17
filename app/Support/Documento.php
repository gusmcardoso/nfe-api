<?php

declare(strict_types=1);

namespace App\Support;

/** Validação de CPF e CNPJ, inclusive o CNPJ com letras. */
final class Documento
{
    public static function cpfValido(string $cpf): bool
    {
        if (! preg_match('/^\d{11}$/D', $cpf) || preg_match('/^(\d)\1{10}$/D', $cpf)) {
            return false;
        }

        return self::digito($cpf, 9, 11) === $cpf[9] && self::digito($cpf, 10, 11) === $cpf[10];
    }

    public static function cnpjValido(string $cnpj): bool
    {
        // As 12 primeiras posições aceitam letras; os dois dígitos verificadores, não.
        if (! preg_match('/^[0-9A-Z]{12}\d{2}$/D', $cnpj) || preg_match('/^(.)\1{13}$/D', $cnpj)) {
            return false;
        }

        return self::digito($cnpj, 12, 9) === $cnpj[12] && self::digito($cnpj, 13, 9) === $cnpj[13];
    }

    /** Módulo 11 da direita para a esquerda, com pesos de 2 até o limite, e recomeça no 2. */
    private static function digito(string $documento, int $tamanho, int $pesoMaximo): string
    {
        $soma = 0;
        $peso = 2;

        for ($i = $tamanho - 1; $i >= 0; $i--) {
            // Código ASCII menos 48: '0' vale 0, '9' vale 9, 'A' vale 17.
            $soma += (ord($documento[$i]) - 48) * $peso;
            $peso = $peso === $pesoMaximo ? 2 : $peso + 1;
        }

        $resto = $soma % 11;

        return (string) ($resto < 2 ? 0 : 11 - $resto);
    }
}
