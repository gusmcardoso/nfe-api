#!/usr/bin/env bash
# Testa o worker em HyperF, com um banco (nfe_webhooks_testes) e um Redis (db 5) só dele.
# Precisa do projeto no ar: bash docker/iniciar.sh
set -euo pipefail
cd "$(dirname "$0")/../.."

banco=nfe_webhooks_testes
compose=(docker compose --profile hyperf)

if [[ -z "$("${compose[@]}" exec -T postgres sh -c "psql -U \"\$POSTGRES_USER\" -d postgres -tAc \"select 1 from pg_database where datname = '$banco'\"")" ]]; then
    "${compose[@]}" exec -T postgres sh -c "createdb -U \"\$POSTGRES_USER\" $banco"
fi

# As tabelas são do Laravel: as migrations dele criam o banco de testes daqui.
"${compose[@]}" exec -T -e DB_DATABASE=$banco app php artisan migrate --force --quiet

if [[ ! -d workers/webhooks/vendor ]]; then
    "${compose[@]}" run --rm --no-deps -T webhooks-hyperf composer install --no-interaction --no-progress
fi

"${compose[@]}" run --rm --no-deps -T -e DB_DATABASE=$banco -e REDIS_DB=5 webhooks-hyperf composer "${1:-qualidade}"
