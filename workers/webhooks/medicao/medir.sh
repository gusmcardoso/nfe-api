#!/usr/bin/env bash
# Compara a entrega de webhooks do Laravel com a do HyperF.
#   medir.sh curta      1 rodada, só com o destino de 500 ms: confere se tudo funciona
#   medir.sh completa   3 rodadas com cada destino
#   medir.sh curta "hyperf 2x100"      só um concorrente
#   medir.sh bloqueio   como a completa, só com o Laravel esperando no Redis (block_for)
#   medir.sh queda      derruba o worker no meio do trabalho e conta perdidos e repetidos
# Precisa das imagens e dependências instaladas: bash docker/iniciar.sh e workers/webhooks/testar.sh
set -euo pipefail
cd "$(dirname "$0")/../../.."

modo=${1:-curta}
pasta=workers/webhooks/medicao
por_segundo=20
case $modo in
    curta) rodadas=1 destinos=(500) janela=8 segundos_no_ritmo=8 ;;
    completa) rodadas=3 destinos=(50 500 2000) janela=15 segundos_no_ritmo=15 ;;
    bloqueio) rodadas=3 destinos=(50 500 2000) janela=15 segundos_no_ritmo=15 ;;
    queda) ;;
    *) echo "Use: medir.sh curta|completa|bloqueio|queda"; exit 1 ;;
esac
# "hyperf 2x100" são 2 processos com 100 corrotinas cada. No Laravel, cada entrega simultânea é um processo.
concorrentes=("laravel 1" "laravel 10" "laravel 50" "hyperf 10" "hyperf 50" "hyperf 200" "hyperf 2x100")
# "laravel+block" é acordado pelo Redis, como o HyperF. O "laravel" olha a fila a cada segundo.
[[ $modo == bloqueio ]] && concorrentes=("laravel+block 10" "laravel+block 50")
[[ -n ${2:-} ]] && concorrentes=("$2")

MEDIR_DADOS=$(mktemp -d)
chmod 777 "$MEDIR_DADOS"
export MEDIR_DADOS

dc() { docker compose -p nfe-medicao --profile hyperf -f docker-compose.yml -f "$pasta/compose.yml" "$@" 2> >(grep -vE ' (Container|Network|Volume) ' >&2); }
produtor() { dc exec -T -e MEDICAO=1 -e WEBHOOK_ENTREGA="$MEDIR_MOTOR" produtor php "$pasta/produtor.php" "$@"; }
destino() { dc exec -T destino wget -qO- "http://127.0.0.1:9000/$1"; }
limpar_fila() { dc exec -T redis redis-cli flushall >/dev/null; }
no_worker() { dc exec -T "$servico" sh -c "$1"; }
encerrar() { dc down -v -t 1 >/dev/null 2>&1 || true; rm -rf "$MEDIR_DADOS"; }
trap encerrar EXIT

subir() { # motor, simultâneas (ou processos x simultâneas)
    local esperados vivos
    export MEDIR_MOTOR=${1%+block} MEDIR_PROCESSOS=1 MEDIR_POR_PROCESSO=${2#*x} MEDIR_BLOCK_FOR="" MEDIR_SLEEP=1
    rotulo="$1,$2"
    [[ $1 == *+block ]] && MEDIR_BLOCK_FOR=1 MEDIR_SLEEP=0
    [[ $2 == *x* ]] && MEDIR_PROCESSOS=${2%x*}
    export MEDIR_SIMULTANEAS=$((MEDIR_PROCESSOS * MEDIR_POR_PROCESSO)) # o total
    if [[ $MEDIR_MOTOR == laravel ]]; then
        servico=laravel esperados=$2
    else
        servico=webhooks-hyperf esperados=$MEDIR_PROCESSOS
    fi
    limpar_fila
    dc up -d --no-deps --force-recreate "$servico"
    # Aquecimento: todos os workers no ar, com conexões abertas e classes carregadas.
    produtor preparar $((MEDIR_SIMULTANEAS * 5 + 20)) 20
    produtor encher >/dev/null
    for _ in $(seq 120); do
        # Um processo que morreu ao subir deixaria a medição errada sem ninguém notar.
        vivos=$(no_worker 'grep -l "^php" /proc/[0-9]*/cmdline 2>/dev/null | wc -l')
        [[ $vivos == "$esperados" && $(produtor pendentes) == 0 ]] && return
        sleep 0.5
    done
    echo "O worker $1 $2 não terminou o aquecimento: $vivos de $esperados processos no ar." >&2
    dc logs --tail 20 "$servico" >&2
    exit 1
}

derrubar() { dc kill "$servico"; dc rm -f "$servico" >/dev/null; limpar_fila; }

rodada() { # ms, número
    local ms=$1 numero=$2 inicio fim cpu quantas

    # Memória do container, sem o cache de arquivos, a cada meio segundo. Fica o maior valor.
    no_worker 'rm -f /tmp/fim; m=0; while [ ! -e /tmp/fim ]; do a=$(awk "/^(anon|shmem) /{s+=\$2} END{print s}" /sys/fs/cgroup/memory.stat); [ "$a" -gt "$m" ] && m=$a && echo $m > /tmp/memoria; sleep 0.5; done' &
    local medidor=$!

    # 1. Espera: avisos chegando aos poucos, como no dia a dia.
    produtor preparar $((por_segundo * segundos_no_ritmo)) "$ms"
    destino zerar
    produtor ritmo $por_segundo
    sleep $((ms / 1000 + 3))
    destino avisos >"$MEDIR_DADOS/avisos-ritmo.json"
    limpar_fila
    sleep $((ms / 1000 + 1))

    # 2. Vazão: fila sempre cheia. O tamanho supõe no máximo 1500 entregas por segundo.
    quantas=$((MEDIR_SIMULTANEAS * 1000 / ms))
    ((quantas > 1500)) && quantas=1500
    quantas=$((quantas * (janela + 12) + 50))
    produtor preparar $quantas "$ms"
    destino zerar
    inicio=$(produtor encher)
    cpu=$(no_worker "awk '/^usage_usec/{print \$2}' /sys/fs/cgroup/cpu.stat")
    sleep "$janela"
    cpu=$(($(no_worker "awk '/^usage_usec/{print \$2}' /sys/fs/cgroup/cpu.stat") - cpu))
    fim=$(date +%s.%N)
    destino avisos >"$MEDIR_DADOS/avisos-cheia.json"
    [[ $(produtor pendentes) -gt 0 ]] || echo "Aviso: a fila esvaziou antes do fim da janela; a vazão está subestimada." >&2

    no_worker 'touch /tmp/fim'
    wait "$medidor"
    dc exec -T produtor php "$pasta/calcular.php" "${rotulo%,*}" "${rotulo#*,}" "$ms" "$numero" "$inicio" "$fim" "$cpu" "$(no_worker 'cat /tmp/memoria')" | tee -a "$csv"
}

queda() {
    subir "$1" "$2"
    produtor preparar 200 500
    destino zerar
    produtor encher >/dev/null
    sleep 1
    dc kill -s SIGKILL "$servico"
    dc rm -f "$servico" >/dev/null
    local antes
    antes=$(produtor pendentes)
    sleep 61 # o lock de quem morreu vence em 60 segundos
    limpar_fila # o pior caso: a fila também se perdeu
    dc up -d --no-deps "$servico"
    produtor envelhecer
    dc exec -T -e WEBHOOK_ENTREGA="$1" produtor php artisan webhooks:reenviar >/dev/null
    for _ in $(seq 60); do [[ $(produtor pendentes) == 0 ]] && break; sleep 1; done
    destino avisos >"$MEDIR_DADOS/avisos-queda.json"
    echo "| $1 $2 | $antes | $(produtor pendentes) | $(dc exec -T produtor php -r '$v = array_count_values(array_column(json_decode(file_get_contents("/dados/avisos-queda.json"), true), 0)); echo count(array_filter($v, fn ($n) => $n > 1));') |"
    derrubar
}

export MEDIR_MOTOR=laravel
dc up -d --wait postgres redis
dc up -d --no-deps produtor destino
dc exec -T produtor php artisan migrate --force --quiet

if [[ $modo == queda ]]; then
    echo "| Concorrente | Pendentes na queda | Perdidos | Repetidos |"
    echo "|---|---|---|---|"
    queda laravel 50
    queda hyperf 50
    exit
fi

csv="$pasta/resultados/$(date +%Y-%m-%d)-$modo.csv"
echo "motor,simultaneas,ms,rodada,entregas_s,p50_ms,p95_ms,p99_ms,nao_chegaram,memoria_mb,cpu_ms,assinaturas_invalidas" | tee "$csv"

# As rodadas se alternam entre os concorrentes: se a máquina ficar mais lenta, afeta todos.
for numero in $(seq "$rodadas"); do
    for ms in "${destinos[@]}"; do
        for concorrente in "${concorrentes[@]}"; do
            read -r motor simultaneas <<<"$concorrente"
            subir "$motor" "$simultaneas"
            rodada "$ms" "$numero"
            derrubar
        done
    done
done

dc exec -T produtor php "$pasta/resumir.php" "$csv"
