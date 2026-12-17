#!/usr/bin/env bash
# Sobe o projeto do zero, com a SEFAZ simulada. Pode rodar de novo sem perder dados.
set -euo pipefail
cd "$(dirname "$0")/.."

if [[ ! -f .env ]]; then
    cp .env.example .env
    chmod 600 .env
    sed -i "s/^DB_PASSWORD=.*/DB_PASSWORD=$(openssl rand -hex 16)/" .env
fi

docker compose build app
docker compose run --rm -T app composer install --no-interaction --no-progress

if grep -q '^APP_KEY=$' .env; then
    docker compose run --rm -T app php artisan key:generate
fi

docker compose up -d
docker compose exec -T app php artisan migrate --seed --force

echo
echo "Pronto: http://localhost:8095/pronto"
echo "Crie um token: docker compose exec app php artisan cliente-api:criar Loja"
