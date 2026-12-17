# 1. A emissão acontece na fila

**Contexto.** A SEFAZ pode levar vários segundos para responder e às vezes sai do ar. Se a venda esperasse por ela, o caixa travaria junto.

**Decisão.** `POST /notas` valida, grava a nota como `pendente` e responde `202 Accepted`. Um worker faz o resto. Cada job dá um passo só (assinar, enviar ou consultar) e agenda o próximo.

**Consequências.**

- Quem pede a nota precisa consultar o resultado ou receber o webhook.
- O job só vai para a fila depois do commit. Sem isso, o worker poderia procurar uma nota que ainda não existe.
- O Redis pode perder a fila. O banco é a fonte da verdade: a cada minuto, `notas:recuperar` recoloca na fila o que parou.
- Um passo por job mantém cada um abaixo do limite de 60 segundos do worker.

**Alternativa descartada.** Chamar a SEFAZ durante a requisição é mais simples, mas transforma cada lentidão dela em erro para o cliente.
