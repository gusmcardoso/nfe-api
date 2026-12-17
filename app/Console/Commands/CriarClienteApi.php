<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ClienteApi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cliente-api:criar {nome : Nome do sistema que vai chamar a API} {--dias=365 : Validade do token}')]
#[Description('Cria um cliente da API, se ainda não existir, e mostra um token novo')]
class CriarClienteApi extends Command
{
    public function handle(): int
    {
        $dias = filter_var($this->option('dias'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);

        if ($dias === false) {
            $this->error('--dias deve ser um número de 1 a 3650.');

            return self::FAILURE;
        }

        $cliente = ClienteApi::firstOrCreate(['nome' => $this->argument('nome')]);
        $token = $cliente->createToken('api', expiresAt: now()->addDays($dias));

        $this->line($token->plainTextToken);
        $this->info("Guarde agora: o banco só tem o hash. Vale por {$dias} dias.");

        return self::SUCCESS;
    }
}
