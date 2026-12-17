# nfe-api

API em PHP e Laravel para emitir NF-e pela SEFAZ, com fila, idempotência e recuperação de falhas.

> **Só homologação.** As notas emitidas por este projeto não têm valor fiscal.

**Situação:** em construção.

## Como rodar

Precisa só de Docker. Antes, copie o modelo e defina um valor para `DB_PASSWORD`:

```bash
cp .env.example .env
```

```bash
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose up -d
docker compose exec app php artisan migrate
```

A API responde em <http://localhost:8095/up>.

| Serviço | Papel |
|---|---|
| `nginx` | Única porta aberta (8095, só nesta máquina) |
| `app` | PHP-FPM: atende as requisições HTTP |
| `worker` | Processa a fila; único com acesso ao certificado |
| `postgres` | Dados |
| `redis` | Fila e cache |

O worker carrega o código uma vez só. Depois de mudar um job, rode `docker compose restart worker`.

## Qualidade

```bash
docker compose exec app composer qualidade
```

Roda o Pint (formatação), o Larastan (tipos, nível 6) e o Pest (testes). Para corrigir a formatação, use `composer formatar`.

Os testes usam o banco `nfe_testes`, separado do de desenvolvimento. O Postgres cria esse banco quando o volume é novo.

O CI repete essas verificações a cada push na `main`, em cada pull request e toda segunda-feira. Ele também procura pacotes com falhas conhecidas e falha se encontrar certificado, chave, `.env` ou senha em qualquer commit.

## Etapas

- [ ] Base: Docker, Laravel e CI
- [ ] Cadastros: emitente, produto e regra tributária
- [ ] Emissão pela fila
- [ ] XML, DANFE e webhook
- [ ] Documentação e versão 1.0

<br>

---

<div align="center">

Desenvolvido por **Gustavo Martins** · Analista de Sistemas · Fullstack & DevOps

[![LinkedIn](https://img.shields.io/badge/LinkedIn-0A66C2?style=flat-square&logo=linkedin&logoColor=white)](https://www.linkedin.com/in/gustavomartinsc)
[![GitHub](https://img.shields.io/badge/GitHub-181717?style=flat-square&logo=github&logoColor=white)](https://github.com/gusmcardoso)

<sub>Código publicado para fins de portfólio. Todos os direitos reservados.</sub>

</div>
