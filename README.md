# nfe-api

API em PHP e Laravel que emite NF-e pela SEFAZ, com fila, idempotência e recuperação de falhas. Nasceu de um caso real: uma loja agropecuária.

> **Só homologação.** As notas emitidas por este projeto não têm valor fiscal, e não existe configuração que mude isso.

**Situação:** o fluxo completo funciona, e a primeira nota foi autorizada pela SEFAZ no ambiente de homologação em dezembro de 2026.

## O problema

Emitir uma nota parece uma chamada de API, mas a parte difícil é o que acontece quando algo falha:

- **A SEFAZ autoriza, mas a resposta se perde.** Emitir de novo gera duas notas para a mesma venda.
- **O caixa clica duas vezes**, ou a internet cai e o sistema repete o pedido.
- **Dois pedidos ao mesmo tempo** não podem receber o mesmo número.

## Como funciona

```mermaid
sequenceDiagram
    participant Loja
    participant API
    participant Worker
    participant SEFAZ
    Loja->>API: POST /notas + Idempotency-Key
    API-->>Loja: 202, nota pendente
    API->>Worker: job na fila
    Worker->>Worker: reserva o número, assina e grava o XML
    Worker->>SEFAZ: envia
    alt respondeu
        SEFAZ-->>Worker: autorizada ou rejeitada
    else resposta perdida
        Worker->>SEFAZ: consulta pela chave
        SEFAZ-->>Worker: autorizada, ou não consta
        Note over Worker,SEFAZ: se não consta, reenvia o mesmo XML
    end
    Worker-->>Loja: webhook assinado
```

```mermaid
stateDiagram-v2
    [*] --> pendente
    pendente --> assinada: número, chave e XML gravados
    pendente --> rejeitada: XML inválido
    assinada --> autorizada
    assinada --> rejeitada
    assinada --> incerta: sem resposta
    incerta --> autorizada: consta na SEFAZ
    incerta --> assinada: não consta
    incerta --> rejeitada
    rejeitada --> pendente: dados corrigidos
    autorizada --> [*]
```

## Como rodar

Precisa só de Docker, em Linux ou WSL. Não precisa de certificado: a SEFAZ simulada vem ligada. A primeira vez leva alguns minutos, porque compila a imagem do PHP.

```bash
git clone https://github.com/gusmcardoso/nfe-api.git && cd nfe-api
bash docker/iniciar.sh
docker compose exec app php artisan cliente-api:criar Loja
```

O último comando mostra o token. Com ele:

```bash
TOKEN='cole o token aqui'

curl -i http://localhost:8095/api/v1/notas \
  -H "Authorization: Bearer $TOKEN" \
  -H "Idempotency-Key: venda-0001" \
  -H "Content-Type: application/json" \
  -d '{
    "destinatario": {
      "nome": "CLIENTE DE EXEMPLO",
      "documento": "52998224725",
      "endereco": {
        "logradouro": "RUA DE EXEMPLO", "numero": "10", "bairro": "CENTRO",
        "municipio": "PALMAS", "codigo_municipio": "1721000", "uf": "TO", "cep": "77000000"
      }
    },
    "itens": [{"produto_id": 1, "quantidade": "2"}],
    "pagamentos": [{"forma": "pix", "valor_centavos": 17980}]
  }'
```

O header `Location` traz o endereço da nota. Alguns segundos depois ela está autorizada, e `/danfe` e `/xml` nesse mesmo endereço devolvem os arquivos.

| Serviço | Papel |
|---|---|
| `nginx` | Única porta aberta (8095, só nesta máquina) |
| `app` | PHP-FPM: atende as requisições HTTP |
| `worker` | Processa a fila; único com acesso ao certificado |
| `agendador` | Recoloca na fila o que ficou parado |
| `webhooks-hyperf` | Opcional: entrega os webhooks no lugar do `worker` |
| `postgres` | Dados |
| `redis` | Fila, cache e locks |

O worker carrega o código uma vez só. Depois de mudar algo que roda na fila, use `docker compose restart worker`.

## API

A especificação completa está em [docs/openapi.yaml](docs/openapi.yaml).

| Método | Caminho | O que faz |
|---|---|---|
| `POST` | `/api/v1/notas` | Pede uma nota |
| `GET` | `/api/v1/notas/{id}` | Mostra o estado |
| `PUT` | `/api/v1/notas/{id}` | Corrige uma nota rejeitada |
| `GET` | `/api/v1/notas/{id}/xml` | Baixa o XML autorizado |
| `GET` | `/api/v1/notas/{id}/danfe` | Baixa o PDF |
| `GET` `POST` | `/api/v1/produtos` | Lista e cadastra produtos |
| `GET` `PUT` | `/api/v1/produtos/{id}` | Mostra e altera um produto |
| `GET` | `/api/v1/regras-tributarias` | Lista as regras de imposto |
| `GET` | `/up`, `/pronto` | PHP no ar; banco e fila respondendo |

Os erros seguem a [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457).

## Webhook

O aviso sai quando a nota é autorizada ou rejeitada, com até 5 tentativas, todas registradas. O endereço é definido por quem cuida do serviço, e nunca vem em um pedido:

```bash
docker compose exec app php artisan cliente-api:webhook Loja https://loja.exemplo/aviso
```

O comando mostra o segredo. Quem recebe confere assim, em TypeScript:

```ts
import { createHmac, timingSafeEqual } from "node:crypto";

// corpo: o texto recebido, antes de qualquer JSON.parse
export function avisoValido(corpo: string, data: string, assinatura: string, segredo: string): boolean {
  const idade = Math.abs(Date.now() / 1000 - Number(data)); // X-Nfe-Data
  if (!(idade <= 300)) return false; // aviso antigo: pode ser uma cópia reenviada

  const esperada = Buffer.from("v1=" + createHmac("sha256", segredo).update(`${data}.${corpo}`).digest("hex"));
  const recebida = Buffer.from(assinatura); // X-Nfe-Assinatura
  return esperada.length === recebida.length && timingSafeEqual(esperada, recebida);
}
```

### Entrega pelo HyperF

Um worker do Laravel espera uma entrega por vez. Como alternativa, [workers/webhooks](workers/webhooks) faz o mesmo trabalho em HyperF, com várias entregas ao mesmo tempo em um processo só. O padrão continua sendo o Laravel. Para trocar, ponha `WEBHOOK_ENTREGA=hyperf` no `.env` e rode:

```bash
docker compose --profile hyperf run --rm --no-deps webhooks-hyperf composer install
docker compose --profile hyperf up -d
docker compose restart worker agendador
```

### Laravel e HyperF, medidos

Mesmo limite de 2 CPUs e 3 GB para cada um, 50 entregas simultâneas e um destino que responde em 500 ms:

| | Laravel | HyperF |
|---|---|---|
| Entregas por segundo | 96 | 97 |
| Memória | 2043 MB | 26 MB |
| CPU por entrega | 9,8 ms | 4,5 ms |
| Espera na fila, p99 | 20 ms | 8 ms |

A vazão empata, e a diferença é a memória. A espera também parecia muito pior no Laravel, até o worker passar a esperar no Redis (`block_for`) em vez de dormir entre as consultas. Para o volume de uma loja, o Laravel basta, e ele continua sendo o padrão.

O [comparativo completo](docs/comparativo-laravel-hyperf.md) traz a máquina, o método, todos os cenários e quando não usar o HyperF.

### Avisos repetidos

O mesmo aviso pode chegar duas vezes, por exemplo se a resposta se perder. O campo `id` não muda: guarde os que já tratou e ignore os repetidos.

## Decisões técnicas

1. [A emissão acontece na fila](docs/adr/0001-emissao-pela-fila.md)
2. [O mesmo pedido gera uma nota só](docs/adr/0002-idempotencia.md)
3. [Resposta perdida: consultar antes de reenviar](docs/adr/0003-resposta-perdida.md)
4. [Onde fica o certificado digital](docs/adr/0004-guarda-do-certificado.md)
5. [Conferir o certificado do servidor da SEFAZ](docs/adr/0005-conferir-o-servidor-da-sefaz.md)
6. [Entrega de webhooks em HyperF](docs/adr/0006-entrega-de-webhooks-em-hyperf.md)

## Qualidade

```bash
docker compose exec app composer qualidade
```

Roda o Pint (formatação), o Larastan (tipos, nível 6) e o Pest (testes). Para corrigir a formatação, use `composer formatar`.

O worker em HyperF tem os próprios testes, contra Postgres, Redis e um servidor HTTP de verdade: `bash workers/webhooks/testar.sh`.

Os testes usam o banco `nfe_testes`, separado do de desenvolvimento, e nunca falam com a SEFAZ. Os de concorrência abrem 8 processos contra o Postgres, para provar que o lock da numeração funciona.

O CI repete essas verificações a cada push na `main`, em cada pull request e toda segunda-feira. Ele também procura pacotes com falhas conhecidas e falha se encontrar certificado, chave, `.env` ou senha em qualquer commit.

## Limites

- Só venda presencial, sem frete e sem contingência.
- ICMS: CSOSN 102, 103, 300, 400 e 500; CST 00, 40, 41, 50 e 60. Os outros são recusados com uma mensagem clara.
- IBS e CBS: só o CST 000.
- Os códigos de imposto do seed são fictícios e não foram conferidos por contador.
- Ainda não há cancelamento, carta de correção nem inutilização de número.

## Usar a SEFAZ de homologação

Precisa de um certificado A1 e do credenciamento da empresa na SEFAZ do estado.

1. Em uma pasta fora do repositório, guarde o `.p12` e um arquivo só com a senha, ambos com permissão 600.
2. No `.env`, preencha `CERT_DIR`, `CERT_ARQUIVO`, `CERT_ARQUIVO_SENHA` e os dados `EMITENTE_*` e `RESPTEC_*` (responsável técnico), e troque para `SEFAZ=homologacao`.
3. Recomece o banco, para trocar o emitente fictício pelo seu, e confira. Isto **apaga as notas simuladas** e não envia nada à SEFAZ:

```bash
docker compose up -d
docker compose exec app php artisan migrate:fresh --seed
docker compose exec worker php artisan certificado:conferir
docker compose exec worker php artisan sefaz:status
```

## Etapas

- [x] Base: Docker, Laravel e CI
- [x] Cadastros: emitente, produto e regra tributária
- [x] Emissão pela fila, com a primeira nota autorizada em homologação
- [x] XML, DANFE e webhook
- [x] Versão 1.0
- [x] Entrega de webhooks em HyperF, comparada com a do Laravel
- [ ] AWS com Terraform, cancelamento e carta de correção

<br>

---

<div align="center">

Desenvolvido por **Gustavo Martins** · Desenvolvedor Backend PHP

[![LinkedIn](https://img.shields.io/badge/LinkedIn-0A66C2?style=flat-square&logo=linkedin&logoColor=white)](https://www.linkedin.com/in/gustavomartinsc)
[![GitHub](https://img.shields.io/badge/GitHub-181717?style=flat-square&logo=github&logoColor=white)](https://github.com/gusmcardoso)

<sub>Código publicado para fins de portfólio. Todos os direitos reservados.</sub>

</div>
