# Laravel e HyperF entregando webhooks: comparativo

**Resumo.** Com 50 entregas simultâneas e um destino que responde em 500 ms, os dois entregam o mesmo: cerca de 96 por segundo. O Laravel usa 2 GB de memória para isso, e o HyperF, 26 MB. No tempo de espera, os dois ficam próximos quando a fila do Laravel está bem configurada.

Medido em 22 de dezembro de 2026. Os números valem para esta máquina e este trabalho. O que vale levar é a diferença entre os dois, e não os valores absolutos.

## Por que comparar

Entregar um webhook é quase só esperar: o worker envia o aviso e aguarda o servidor do cliente responder. No Laravel, cada processo espera uma entrega por vez. Para fazer 50 ao mesmo tempo, são 50 processos.

No HyperF, enquanto uma entrega espera, o mesmo processo cuida das outras, com corrotinas. Em teoria, é o cenário ideal para ele. A medição responde se o ganho paga manter um segundo serviço.

A emissão da nota ficou fora: ela continua no Laravel nos dois casos.

## O que foi medido

| Medida | O que é |
|---|---|
| Entregas por segundo | Quantas terminam em 15 segundos, com a fila sempre cheia |
| Espera | Da entrada na fila até o aviso chegar ao destino, com 20 avisos por segundo |
| p50, p95 e p99 | O tempo que 50%, 95% e 99% dos avisos não passam |
| Memória | O maior valor do container, sem o cache de arquivos |
| CPU por entrega | Tempo de processador gasto em cada entrega, com a fila cheia |

O destino é um servidor de teste que demora 50, 500 ou 2000 ms para responder e confere a assinatura de cada aviso.

## Ambiente

| Item | Valor |
|---|---|
| Processador | AMD Ryzen 5 5500U, 6 núcleos e 12 threads (notebook) |
| Memória | 16 GB, com 7,5 GB para o WSL 2 |
| Sistema | Windows 11, Ubuntu 26.04 no WSL 2, Docker 29.10 |
| Laravel | Laravel 13.47, PHP 8.5.13, `queue:work` |
| HyperF | HyperF 3.2.0, PHP 8.5, Swoole 6.3.2 |
| Dados e fila | PostgreSQL 18 e Redis 8 |

## Como a comparação ficou justa

- Cada concorrente teve o mesmo limite: 2 CPUs e 3 GB de memória, sem swap.
- Os dois leem o mesmo banco, montam a mesma assinatura e entregam para o mesmo destino.
- Um concorrente por vez, sempre com aquecimento antes de medir.
- Três rodadas de cada cenário, alternando os concorrentes. As tabelas mostram a mediana. A vazão variou até cerca de 9% entre as rodadas.
- Antes de medir, o script confere se todos os processos estão no ar.

### O ajuste que mudou o resultado

Na primeira medição, a espera p99 era de 269 ms no Laravel e 8 ms no HyperF. A diferença vinha quase toda da configuração.

Com a fila vazia, o worker do Laravel dormia 1 segundo antes de olhar de novo (`--sleep=1`). O do HyperF já ficava esperando no Redis, que o acorda na hora. O Laravel também sabe fazer isso:

| Ajuste | Efeito |
|---|---|
| `block_for=1` | O worker espera no Redis e acorda quando chega um job |
| `--sleep=0` | Se 1 segundo passar sem job, ele volta a esperar no Redis em vez de dormir |

Os dois precisam andar juntos. Com eles, a espera p99 do Laravel caiu de 269 para 20 ms. As tabelas trazem as duas configurações: "com bloqueio" é a ajustada.

O ajuste foi medido logo depois da rodada principal, com o mesmo script e o mesmo número de rodadas.

## Resultados

"Não chegou" quer dizer que os avisos entravam mais rápido do que saíam, e parte deles não chegou até o fim da medição. Nenhum se perde: eles continuam na fila.

### Destino que responde em 50 ms

| Concorrente | Entregas/s | Espera p50 (ms) | p95 | p99 | Memória (MB) | CPU por entrega (ms) |
|---|---|---|---|---|---|---|
| Laravel, 1 processo | 14,6 | 2831 | não chegou | não chegou | 45 | 8,46 |
| Laravel, 10 processos | 147,6 | 123 | 239 | 495 | 411 | 9,39 |
| Laravel, 50 processos | 141,9 | 34 | 87 | 101 | 2043 | 13,18 |
| Laravel, 10 processos, com bloqueio | 145,7 | 7 | 10 | 13 | 411 | 9,79 |
| Laravel, 50 processos, com bloqueio | 139,3 | 7 | 10 | 65 | 2043 | 13,4 |
| HyperF, 10 corrotinas | 158,8 | 5 | 7 | 8 | 24 | 4,36 |
| HyperF, 50 corrotinas | 248,4 | 5 | 6 | 7 | 26 | 4,29 |
| HyperF, 200 corrotinas | 243,4 | 5 | 6 | 8 | 34 | 4,35 |
| HyperF, 2 processos de 100 | 363 | 5 | 6 | 7 | 57 | 5,18 |

Aqui o limite é a CPU. Com 50 processos, o Laravel não passa do que faz com 10. O HyperF gasta cerca de metade da CPU por entrega. Um processo dele usa só um núcleo, e por isso o segundo processo ajuda.

### Destino que responde em 500 ms

| Concorrente | Entregas/s | Espera p50 (ms) | p95 | p99 | Memória (MB) | CPU por entrega (ms) |
|---|---|---|---|---|---|---|
| Laravel, 1 processo | 1,9 | não chegou | não chegou | não chegou | 45 | 12,82 |
| Laravel, 10 processos | 18,6 | 599 | 906 | 1006 | 411 | 9,79 |
| Laravel, 50 processos | 95,9 | 51 | 216 | 269 | 2039 | 9,8 |
| Laravel, 10 processos, com bloqueio | 19,3 | 270 | 546 | 597 | 411 | 11,19 |
| Laravel, 50 processos, com bloqueio | 95,6 | 7 | 10 | 20 | 2043 | 9,79 |
| HyperF, 10 corrotinas | 19,4 | 174 | 332 | 381 | 24 | 4,95 |
| HyperF, 50 corrotinas | 97,4 | 5 | 6 | 8 | 26 | 4,5 |
| HyperF, 200 corrotinas | 247,3 | 5 | 6 | 7 | 43 | 4,32 |
| HyperF, 2 processos de 100 | 343,6 | 5 | 6 | 8 | 65 | 5,59 |

Com a mesma quantidade de entregas simultâneas, a vazão é a mesma: quem manda é o tempo do destino. A memória é que muda, porque cada processo do Laravel ocupa cerca de 41 MB. Com 10 simultâneas, os dois ficam no limite dos 20 avisos por segundo, e forma-se fila.

### Destino que responde em 2000 ms

| Concorrente | Entregas/s | Espera p50 (ms) | p95 | p99 | Memória (MB) | CPU por entrega (ms) |
|---|---|---|---|---|---|---|
| Laravel, 1 processo | 0,5 | não chegou | não chegou | não chegou | 45 | 28,65 |
| Laravel, 10 processos | 4,5 | não chegou | não chegou | não chegou | 411 | 12,27 |
| Laravel, 50 processos | 22,5 | 223 | 558 | 617 | 2043 | 11,35 |
| Laravel, 10 processos, com bloqueio | 4,5 | não chegou | não chegou | não chegou | 411 | 14,01 |
| Laravel, 50 processos, com bloqueio | 22,5 | 7 | 10 | 70 | 2039 | 12,8 |
| HyperF, 10 corrotinas | 4,5 | não chegou | não chegou | não chegou | 25 | 6,18 |
| HyperF, 50 corrotinas | 22,6 | 5 | 6 | 7 | 26 | 4,86 |
| HyperF, 200 corrotinas | 90,4 | 5 | 6 | 7 | 46 | 4,41 |
| HyperF, 2 processos de 100 | 90,5 | 5 | 6 | 8 | 63 | 5,09 |

### Se o worker cair

O script também mata o worker no meio de 200 entregas e apaga a fila, o pior caso. Em uma rodada com 50 simultâneas, os dois se recuperaram sem perder nenhum aviso e com 50 repetidos, os que estavam em andamento. Quem recebe ignora o repetido pelo `id`.

## Quando não usar o HyperF

- **Volume baixo.** Dez processos do Laravel entregam 19 avisos por segundo a um destino de 500 ms, com 411 MB. Uma loja está muito abaixo disso.
- **Só para diminuir a espera.** `block_for` com `--sleep=0` resolve quase tudo sem um segundo framework.
- **Equipe sem experiência com corrotinas.** Uma função bloqueante ou uma conexão presa por engano para todas as entregas do processo.
- **Sem alguém para cuidar de dois serviços.** São duas imagens, duas listas de dependências e dois lugares com a `APP_KEY`.

O HyperF compensa com centenas de entregas ao mesmo tempo para destinos lentos ou quando a memória é cara. Pela conta de 41 MB por processo, 200 entregas simultâneas no Laravel pediriam cerca de 8 GB. Esse valor é estimado, não medido.

**Decisão neste projeto:** o padrão continua sendo o Laravel, e o HyperF é opcional.

## Limites desta medição

- Tudo rodou em um notebook, sem a rede de verdade entre o worker e o destino.
- O worker em HyperF é um código enxuto, escrito só para esta tarefa. Parte da economia de CPU pode vir daí, e não do framework.
- Só foi testado o `queue:work` do Laravel. Horizon e Octane ficaram de fora.
- O `compose` deste projeto usa um worker do Laravel para duas filas, e o `block_for` só espera na primeira. O ganho medido aqui é o de um worker dedicado aos webhooks.

## Como repetir

Os dois primeiros comandos preparam as imagens e as dependências. Os outros sobem um ambiente separado, que é apagado no fim, e não tocam no banco de desenvolvimento.

```bash
bash docker/iniciar.sh
bash workers/webhooks/testar.sh
bash workers/webhooks/medicao/medir.sh curta      # cerca de 5 minutos, só para conferir
bash workers/webhooks/medicao/medir.sh completa   # cerca de 1 hora
bash workers/webhooks/medicao/medir.sh bloqueio   # cerca de 20 minutos
bash workers/webhooks/medicao/medir.sh queda      # cerca de 3 minutos
```

Todas as rodadas estão em [workers/webhooks/medicao/resultados](../workers/webhooks/medicao/resultados).
