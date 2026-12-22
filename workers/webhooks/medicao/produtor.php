<?php

declare(strict_types=1);

// Cria as entregas e as põe na fila com o mesmo código da API, seja qual for o motor.
//   preparar <quantidade> <ms>    apaga as entregas e cria outras, sem enfileirar
//   encher                        enfileira todas, o mais rápido possível
//   ritmo <por segundo>           enfileira aos poucos e anota a hora de cada uma
//   pendentes | resumo            consulta o banco

use App\Models\ClienteApi;
use App\Models\WebhookEntrega;
use App\Webhooks\EnfileirarWebhook;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require '/var/www/html/vendor/autoload.php';
(require '/var/www/html/bootstrap/app.php')->make(Kernel::class)->bootstrap();

// Este script apaga as entregas: nunca pode rodar no banco de desenvolvimento.
if (getenv('MEDICAO') !== '1') {
    fwrite(STDERR, "Use medir.sh.\n");
    exit(1);
}

$acao = $argv[1] ?? '';

if ($acao === 'preparar') {
    DB::transaction(function () use ($argv): void {
        DB::statement('truncate webhook_tentativas, webhook_entregas, clientes_api cascade');
        $cliente = new ClienteApi(['nome' => 'medicao']);
        $cliente->forceFill(['webhook_url' => "http://destino:9000/aviso?ms={$argv[3]}", 'webhook_segredo' => 'segredo-da-medicao'])->save();

        // Dispensa as chaves estrangeiras: a entrega não lê a nota, e criar milhares delas só atrasaria.
        DB::statement('set local session_replication_role = replica');
        DB::insert(<<<'SQL'
            insert into webhook_entregas (id, cliente_api_id, nota_evento_id, corpo, estado, created_at, updated_at)
            select gen_random_uuid(), ?, e.id, json_build_object('id', e.id, 'tipo', 'nota.autorizada', 'nota', json_build_object('estado', 'autorizada', 'texto', repeat('x', 600)))::text, 'pendente', now(), now()
            from (select gen_random_uuid() as id from generate_series(1, ?::int)) e
            SQL, [$cliente->id, (int) $argv[2]]);
    });
    DB::statement('analyze webhook_entregas');
} elseif ($acao === 'encher') {
    foreach (WebhookEntrega::query()->toBase()->pluck('id') as $id) {
        EnfileirarWebhook::para($id);
    }
    echo microtime(true);
} elseif ($acao === 'ritmo') {
    $inicio = microtime(true);
    $horas = [];

    foreach (WebhookEntrega::query()->toBase()->get(['id', 'nota_evento_id']) as $i => $entrega) {
        $falta = $inicio + $i / (int) $argv[2] - microtime(true);
        $falta <= 0 || usleep((int) ($falta * 1_000_000));
        $horas[$entrega->nota_evento_id] = microtime(true);
        EnfileirarWebhook::para($entrega->id);
    }
    file_put_contents('/dados/enfileirados.json', json_encode($horas));
} elseif ($acao === 'pendentes') {
    echo WebhookEntrega::where('estado', 'pendente')->count();
} elseif ($acao === 'envelhecer') {
    // Para o teste de queda: o webhooks:reenviar só mexe no que está parado há 3 minutos.
    WebhookEntrega::query()->toBase()->where('estado', 'pendente')->update(['updated_at' => now()->subMinutes(5)]);
}
