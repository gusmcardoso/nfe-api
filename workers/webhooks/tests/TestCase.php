<?php

declare(strict_types=1);

namespace Entrega\Testes;

use App\Webhooks\DestinoSeguro;
use Entrega\EntregarWebhook;
use Entrega\Fila;
use Entrega\Segredo;
use Hyperf\Context\ApplicationContext;
use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;
use Hyperf\Guzzle\ClientFactory;
use Hyperf\Redis\Redis;
use PHPUnit\Framework\TestCase as Base;

abstract class TestCase extends Base
{
    /** Chave pública, só dos testes. */
    protected const APP_KEY = 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=';

    protected const SEGREDO = 'segredo-do-teste';

    protected Destino $destino;

    protected Fila $fila;

    protected Redis $redis;

    protected function setUp(): void
    {
        $container = ApplicationContext::getContainer();
        $this->redis = $container->get(Redis::class);
        $this->redis->flushDB();
        Db::statement('truncate webhook_tentativas, webhook_entregas, clientes_api cascade');
        $container->get(ConfigInterface::class)->set('app_key', self::APP_KEY);
        $this->fila = $container->get(Fila::class);
        $this->destino = new Destino;
    }

    protected function tearDown(): void
    {
        $this->destino->desligar();
    }

    protected function servico(?DestinoSeguro $seguro = null, string $chave = self::APP_KEY): EntregarWebhook
    {
        return new EntregarWebhook(
            $seguro ?? new DestinoSeguro(permitirRedeInterna: true),
            new Segredo($chave),
            ApplicationContext::getContainer()->get(ClientFactory::class),
            $this->fila,
        );
    }

    /** Grava uma entrega pendente, como o Laravel faria. */
    protected function entrega(?string $url = null): string
    {
        $id = self::uuid();
        $evento = self::uuid();
        $agora = gmdate('Y-m-d H:i:sP');

        Db::transaction(function () use ($id, $evento, $agora, $url): void {
            // Dispensa as chaves estrangeiras: não é preciso criar a nota inteira para testar a entrega.
            Db::statement('set local session_replication_role = replica');
            $cliente = Db::table('clientes_api')->insertGetId([
                'nome' => $id, 'webhook_url' => $url ?? $this->destino->url(), 'webhook_segredo' => self::cifrar(self::SEGREDO),
                'created_at' => $agora, 'updated_at' => $agora,
            ]);
            Db::table('webhook_entregas')->insert([
                'id' => $id, 'cliente_api_id' => $cliente, 'nota_evento_id' => $evento, 'estado' => 'pendente',
                'corpo' => json_encode(['id' => $evento, 'tipo' => 'nota.autorizada', 'texto' => 'ação/ç'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => $agora, 'updated_at' => $agora,
            ]);
        });

        return $id;
    }

    protected function linha(string $id): object
    {
        return Db::table('webhook_entregas')->where('id', $id)->first();
    }

    /** @return list<object> */
    protected function tentativas(string $id): array
    {
        return Db::table('webhook_tentativas')->where('webhook_entrega_id', $id)->orderBy('id')->get()->all();
    }

    /** Faz de conta que a hora da próxima tentativa chegou. */
    protected function adiantar(string $id): void
    {
        Db::table('webhook_entregas')->where('id', $id)->update(['proxima_tentativa_em' => gmdate('Y-m-d H:i:sP', time() - 1)]);
    }

    /** O formato do Crypt::encryptString() do Laravel. */
    protected static function cifrar(string $texto): string
    {
        $chave = (string) base64_decode(substr(self::APP_KEY, 7), true);
        $iv = random_bytes(16);
        $valor = (string) openssl_encrypt($texto, 'aes-256-cbc', $chave, 0, $iv);
        $iv = base64_encode($iv);

        return base64_encode(json_encode(['iv' => $iv, 'value' => $valor, 'mac' => hash_hmac('sha256', $iv.$valor, $chave), 'tag' => ''], JSON_THROW_ON_ERROR));
    }

    private static function uuid(): string
    {
        return implode('-', array_map(fn (int $n) => bin2hex(random_bytes(max(1, $n))), [4, 2, 2, 2, 6]));
    }
}
