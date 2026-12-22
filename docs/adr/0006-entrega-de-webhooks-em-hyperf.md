# 6. Entrega de webhooks em HyperF

**Contexto.** Entregar um webhook é quase só esperar o servidor do cliente. Cada worker do Laravel espera uma entrega por vez, então um destino lento segura os outros. O HyperF atende várias no mesmo processo, com corrotinas.

**Decisão.** A emissão continua no Laravel. `WEBHOOK_ENTREGA` escolhe quem entrega, e o padrão é `laravel`.

- A mensagem leva só a versão e o id: `{"versao":1,"entrega_id":"..."}`. Corpo, endereço e segredo ficam no banco.
- **O banco é a fonte da verdade.** Se a mensagem se perder, ou o worker cair com ela na mão, `webhooks:reenviar` a refaz em cerca de 3 minutos.
- A mensagem repetida não gera entrega repetida: há um lock por entrega, e o estado é lido de novo depois dele.
- O formato da mensagem, a assinatura e a proteção contra SSRF são os mesmos arquivos nos dois serviços.

**Consequências.**

- O worker em HyperF recebe a `APP_KEY`, porque o segredo do webhook está cifrado com ela. São dois serviços a proteger, e trocar a chave exige reiniciar os dois.
- Os dois serviços escrevem nas mesmas tabelas. Uma migration que mude `webhook_entregas` ou `webhook_tentativas` precisa considerar ambos.
- Como antes, o aviso pode chegar duas vezes, se o worker cair entre o envio e a gravação. Quem recebe ignora o `id` repetido.

**Medição.** Com a mesma concorrência, a vazão empata e o HyperF usa muito menos memória. No volume de uma loja, isso não paga um segundo serviço, e por isso o padrão continua sendo o Laravel. Os números estão no [comparativo](../comparativo-laravel-hyperf.md).

**Alternativa descartada.** Fazer o HyperF ler a fila do Laravel evitaria a segunda fila, mas o job é um objeto PHP serializado, com classes do Laravel dentro. O contrato ficaria preso à versão do framework.
