# 2. O mesmo pedido gera uma nota só

**Contexto.** Se a conexão cai depois do `POST`, o sistema da loja não sabe se o pedido chegou e envia de novo. Duas notas para a mesma venda são um problema fiscal.

**Decisão.** O header `Idempotency-Key` é obrigatório. Um índice único por cliente e chave decide no banco, e um hash do corpo detecta o uso errado:

| Situação | Resposta |
|---|---|
| Chave nova | `202`, nota criada |
| Mesma chave, mesmo pedido | `200`, a nota que já existe |
| Mesma chave, pedido diferente | `422` |

**Consequências.** Dois pedidos iguais e simultâneos passam os dois pela busca inicial. Um deles perde no índice único, e o código devolve a nota do outro. Um teste com 8 processos reproduz isso.

**Alternativa descartada.** Só consultar antes de gravar: entre a consulta e a gravação cabe outro pedido.
