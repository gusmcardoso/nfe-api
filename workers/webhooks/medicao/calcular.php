<?php

declare(strict_types=1);

// Transforma as anotações de uma rodada em uma linha do CSV. Sem o Laravel: só contas.
//   calcular.php <motor> <simultaneas> <ms> <rodada> <inicio> <fim> <cpu em µs> <memória em bytes>

[, $motor, $simultaneas, $ms, $rodada, $inicio, $fim, $cpu, $memoria] = $argv;
$ler = fn (string $arquivo): array => json_decode((string) file_get_contents("/dados/{$arquivo}"), true, flags: JSON_THROW_ON_ERROR);

// Vazão: só o que terminou dentro da janela, com a fila sempre cheia.
$cheia = $ler('avisos-cheia.json');
$naJanela = count(array_filter($cheia, fn (array $a) => $a[2] >= (float) $inicio && $a[2] <= (float) $fim));

// Espera: da entrada na fila até chegar ao destino. Quem não chegou conta como infinito.
$chegadas = [];
foreach ($avisos = $ler('avisos-ritmo.json') as [$evento, $chegou]) {
    $chegadas[$evento] = min($chegadas[$evento] ?? INF, $chegou);
}
$esperas = array_map(fn (string $evento, float $hora) => ($chegadas[$evento] ?? INF) - $hora, array_keys($horas = $ler('enfileirados.json')), $horas);
sort($esperas);
$percentil = function (float $p) use ($esperas): string {
    $valor = $esperas[(int) ceil($p * count($esperas)) - 1];

    return is_infinite($valor) ? 'nao_chegou' : (string) round($valor * 1000);
};

echo implode(',', [
    $motor, $simultaneas, $ms, $rodada,
    round($naJanela / ((float) $fim - (float) $inicio), 1),
    $percentil(0.5), $percentil(0.95), $percentil(0.99),
    count(array_filter($esperas, is_infinite(...))),
    round((int) $memoria / 1_048_576),
    $naJanela > 0 ? round((int) $cpu / $naJanela / 1000, 2) : '',
    count(array_filter([...$cheia, ...$avisos], fn (array $a) => ! $a[3])),
]), "\n";
