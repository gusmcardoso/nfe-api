#!/usr/bin/env bash
# Falha se um certificado, chave ou .env estiver no Git, ou já tiver passado por ele.
set -euo pipefail

proibidos='(\.(pfx|p12|pem|key|senha)|(^|/)\.env(\.[^/]+)?)$'
permitidos='(^|/)\.env\.example$'

# quotePath=false: sem isso, nomes com acento saem entre aspas e escapam da busca.
todos=$(
    git -c core.quotePath=false ls-files
    git -c core.quotePath=false log --all -m --no-renames --diff-filter=A --name-only --pretty=format:
)

achados=$(grep -iE "$proibidos" <<<"$todos" | grep -vE "$permitidos" | sort -u || true)

if [[ -n "$achados" ]]; then
    echo "Arquivo proibido no repositório ou no histórico:"
    echo "$achados"
    exit 1
fi

echo "Nenhum certificado, chave ou .env no Git."
