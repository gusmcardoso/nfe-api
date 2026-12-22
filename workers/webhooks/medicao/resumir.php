<?php

declare(strict_types=1);

// Lê o CSV e mostra a mediana de cada cenário em Markdown.

$linhas = array_map(fn (string $l) => str_getcsv($l, escape: ''), file($argv[1], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
$colunas = array_shift($linhas) ?? [];
$grupos = [];

foreach ($linhas as $linha) {
    $dados = array_combine($colunas, $linha);
    $grupos[$dados['ms']]["{$dados['motor']} {$dados['simultaneas']}"][] = $dados;
}

$mediana = function (array $rodadas, string $coluna): string {
    $valores = array_map(fn (array $r) => is_numeric($r[$coluna]) ? (float) $r[$coluna] : INF, $rodadas);
    sort($valores);
    $meio = $valores[intdiv(count($valores), 2)];

    return is_infinite($meio) ? 'não chegou' : (string) $meio;
};

ksort($grupos);
foreach ($grupos as $ms => $concorrentes) {
    echo "\n### Destino responde em {$ms} ms\n\n";
    echo "| Concorrente | Entregas/s | Espera p50 (ms) | p95 | p99 | Memória (MB) | CPU por entrega (ms) | Rodadas |\n|---|---|---|---|---|---|---|---|\n";
    foreach ($concorrentes as $nome => $rodadas) {
        echo "| {$nome} | ".implode(' | ', array_map(fn (string $c) => $mediana($rodadas, $c), ['entregas_s', 'p50_ms', 'p95_ms', 'p99_ms', 'memoria_mb', 'cpu_ms'])).' | '.count($rodadas)." |\n";
    }
}
