<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ClienteApi;
use App\Webhooks\DestinoProibido;
use App\Webhooks\DestinoSeguro;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** O endereço é configurado aqui, e nunca vem em um pedido: quem tem um token não escolhe para onde o servidor liga. */
#[Signature('cliente-api:webhook {nome : Nome do cliente} {url : Endereço que recebe os avisos}')]
#[Description('Define o webhook de um cliente da API e mostra um segredo novo')]
class ConfigurarWebhook extends Command
{
    public function handle(DestinoSeguro $destino): int
    {
        $cliente = ClienteApi::where('nome', $this->argument('nome'))->first();

        if ($cliente === null) {
            $this->error('Cliente não encontrado. Crie com cliente-api:criar.');

            return self::FAILURE;
        }

        try {
            $destino->conferir((string) $this->argument('url'));
        } catch (DestinoProibido $erro) {
            $this->error($erro->getMessage());

            return self::FAILURE;
        }

        $segredo = 'whsec_'.Str::random(40);
        $cliente->forceFill(['webhook_url' => $this->argument('url'), 'webhook_segredo' => $segredo])->save();

        $this->line($segredo);
        $this->info('Guarde agora: é com este segredo que o outro lado confere a assinatura.');

        return self::SUCCESS;
    }
}
