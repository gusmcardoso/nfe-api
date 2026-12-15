<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Trava de segurança: o RefreshDatabase apaga todas as tabelas do banco em uso.
     * Com a configuração em cache, o Laravel ignora o phpunit.xml e usaria o banco
     * de desenvolvimento. Aqui o teste para antes de isso acontecer.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $conexao = $app->make('config')->string('database.default');
        $banco = $app->make('config')->string("database.connections.{$conexao}.database");

        if (! str_ends_with($banco, '_testes')) {
            throw new RuntimeException(
                "Os testes iam rodar no banco \"{$banco}\". Rode \"php artisan config:clear\" e tente de novo."
            );
        }

        return $app;
    }
}
