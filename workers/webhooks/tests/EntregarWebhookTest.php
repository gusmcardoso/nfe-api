<?php

declare(strict_types=1);

namespace Entrega\Testes;

use App\Webhooks\DestinoSeguro;
use App\Webhooks\Mensagem;
use Hyperf\DbConnection\Db;
use PHPUnit\Framework\Attributes\TestDox;
use RuntimeException;

use function Hyperf\Coroutine\parallel;

/** Os mesmos cenários do WebhookTest do Laravel, contra um servidor HTTP de verdade. */
final class EntregarWebhookTest extends TestCase
{
    #[TestDox('entrega com a assinatura que o outro lado confere')]
    public function test_entrega_assinada(): void
    {
        $id = $this->entrega();

        self::assertSame('entregue', $this->servico()->executar($id));

        self::assertCount(1, $this->destino->pedidos);
        ['corpo' => $corpo, 'cabecalhos' => $cabecalhos, 'metodo' => $metodo] = $this->destino->pedidos[0];
        self::assertSame('POST', $metodo);
        self::assertSame($this->linha($id)->corpo, $corpo);
        self::assertSame('application/json', $cabecalhos['content-type']);
        self::assertSame(json_decode($corpo, true)['id'], $cabecalhos['x-nfe-evento']);
        self::assertSame('v1='.hash_hmac('sha256', "{$cabecalhos['x-nfe-data']}.{$corpo}", self::SEGREDO), $cabecalhos['x-nfe-assinatura']);

        self::assertSame(['entregue', 1, null], [$this->linha($id)->estado, $this->linha($id)->tentativas, $this->linha($id)->proxima_tentativa_em]);
        self::assertSame([204, null], [$this->tentativas($id)[0]->status_http, $this->tentativas($id)[0]->erro]);
    }

    #[TestDox('tenta 5 vezes, com o mesmo corpo e as esperas combinadas, e registra todas')]
    public function test_tenta_cinco_vezes(): void
    {
        $id = $this->entrega();
        $this->destino->respostas = [500, 500, 500, 500, 500, 500];
        $esperas = [];

        foreach (range(1, 7) as $_) { // as duas últimas não devem enviar nada
            $this->servico()->executar($id);
            $proxima = $this->linha($id)->proxima_tentativa_em;
            $esperas[] = $proxima === null ? null : strtotime($proxima) - time();
            $proxima === null || $this->adiantar($id);
        }

        self::assertSame(['falhou', 5], [$this->linha($id)->estado, $this->linha($id)->tentativas]);
        self::assertSame([500, 500, 500, 500, 500], array_column($this->tentativas($id), 'status_http'));
        self::assertCount(5, $this->destino->pedidos);
        self::assertCount(1, array_unique(array_column($this->destino->pedidos, 'corpo')));

        foreach ([10, 60, 300, 1800] as $i => $espera) {
            self::assertEqualsWithDelta($espera, $esperas[$i], 1);
        }
    }

    #[TestDox('entrega quando o destino volta')]
    public function test_destino_volta(): void
    {
        $id = $this->entrega('http://127.0.0.1:1/aviso'); // ninguém escuta nesta porta

        self::assertSame('pendente', $this->servico()->executar($id));
        Db::table('clientes_api')->update(['webhook_url' => $this->destino->url()]);
        $this->adiantar($id);
        self::assertSame('entregue', $this->servico()->executar($id));

        self::assertSame(['Sem resposta do destino.', null], array_column($this->tentativas($id), 'erro'));
    }

    #[TestDox('trata redirecionamento como falha, sem seguir')]
    public function test_redirecionamento(): void
    {
        $id = $this->entrega();
        $this->destino->respostas = [302];

        self::assertSame('pendente', $this->servico()->executar($id));
        self::assertCount(1, $this->destino->pedidos);
    }

    #[TestDox('não liga se o nome passou a apontar para a rede interna')]
    public function test_rede_interna(): void
    {
        $id = $this->entrega('https://loja.exemplo/aviso');

        $this->servico(new DestinoSeguro(resolver: fn () => ['93.184.215.14', '10.0.0.5']))->executar($id);

        self::assertStringContainsString('rede interna', $this->tentativas($id)[0]->erro);
    }

    #[TestDox('liga para o IP conferido, sem consultar o DNS de novo')]
    public function test_ip_conferido(): void
    {
        $porta = parse_url($this->destino->url(), PHP_URL_PORT);
        $id = $this->entrega("http://nao-existe.invalid:{$porta}/aviso");

        self::assertSame('entregue', $this->servico(new DestinoSeguro(true, fn () => ['127.0.0.1']))->executar($id));
    }

    #[TestDox('a mesma mensagem duas vezes, ao mesmo tempo, gera uma entrega só')]
    public function test_mensagem_repetida(): void
    {
        $id = $this->entrega();
        $this->destino->demora = 0.2;

        $estados = parallel(array_fill(0, 5, fn () => $this->servico()->executar($id)));
        $this->servico()->executar($id); // e mais uma depois

        self::assertCount(1, $this->destino->pedidos);
        self::assertSame(['entregue'], array_values(array_filter($estados)));
        self::assertCount(1, $this->tentativas($id));
    }

    #[TestDox('não tenta antes da hora marcada')]
    public function test_antes_da_hora(): void
    {
        $id = $this->entrega();
        $this->destino->respostas = [500];
        $this->servico()->executar($id);

        self::assertNull($this->servico()->executar($id));
        self::assertCount(1, $this->destino->pedidos);
    }

    #[TestDox('com outra APP_KEY, não envia, não gasta tentativa e solta o lock')]
    public function test_chave_errada(): void
    {
        $id = $this->entrega();

        try {
            $this->servico(chave: 'base64:'.base64_encode(random_bytes(32)))->executar($id);
            self::fail('Devia ter recusado a chave.');
        } catch (RuntimeException $erro) {
            self::assertStringNotContainsString(self::SEGREDO, $erro->getMessage());
        }

        self::assertSame(['pendente', 0], [$this->linha($id)->estado, $this->linha($id)->tentativas]);
        self::assertSame('entregue', $this->servico()->executar($id));
    }

    #[TestDox('esperar o destino não prende as conexões do banco')]
    public function test_nao_esgota_o_pool(): void
    {
        $this->destino->demora = 0.5;
        $ids = array_map(fn () => $this->entrega(), range(1, 40)); // o pool tem 10

        $estados = parallel(array_map(fn (string $id) => fn () => $this->servico()->executar($id), $ids));

        self::assertSame(array_fill(0, 40, 'entregue'), array_values($estados));
        self::assertSame(40, $this->destino->aoMesmoTempo);
    }

    #[TestDox('a nova tentativa volta para a fila só na hora')]
    public function test_nova_tentativa_agendada(): void
    {
        $id = $this->entrega();
        $this->destino->respostas = [500];
        $this->servico()->executar($id);
        $agendadas = Mensagem::FILA.':agendadas';

        self::assertSame(0, $this->fila->moverVencidas());
        self::assertEqualsWithDelta(time() + 10, $this->redis->zScore($agendadas, Mensagem::criar($id)), 1);

        $this->redis->zAdd($agendadas, time() - 1, Mensagem::criar($id));
        self::assertSame(1, $this->fila->moverVencidas());
        self::assertSame(Mensagem::criar($id), $this->fila->proxima());
        self::assertSame(0, $this->redis->zCard($agendadas));
    }
}
