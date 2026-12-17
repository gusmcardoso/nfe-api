<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ClienteApi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cliente-api:revogar {nome : Nome do cliente}')]
#[Description('Revoga todos os tokens de um cliente da API, por exemplo depois de um vazamento')]
class RevogarClienteApi extends Command
{
    public function handle(): int
    {
        $cliente = ClienteApi::where('nome', $this->argument('nome'))->first();

        if ($cliente === null) {
            $this->error('Cliente não encontrado.');

            return self::FAILURE;
        }

        $quantos = $cliente->tokens()->delete();
        $this->info("Tokens revogados: {$quantos}.");

        return self::SUCCESS;
    }
}
