<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoNota;
use App\Jobs\GerarDanfeJob;
use App\Webhooks\AgendarWebhook;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * @property EstadoNota $estado
 * @property array{nome: string, documento: string, inscricao_estadual?: string|null, email?: string|null, endereco: array{logradouro: string, numero: string, complemento?: string|null, bairro: string, municipio: string, codigo_municipio: string, uf: string, cep: string}} $destinatario
 * @property list<array{forma: string, valor_centavos: int}> $pagamentos
 * @property CarbonImmutable|null $autorizada_em
 * @property CarbonImmutable|null $proxima_tentativa_em
 */
class Nota extends Model
{
    use HasUuids;

    /** Só é preenchida pelo próprio código, nunca direto do pedido. */
    protected $guarded = [];

    /** @return BelongsTo<ClienteApi, $this> */
    public function clienteApi(): BelongsTo
    {
        return $this->belongsTo(ClienteApi::class);
    }

    /** @return BelongsTo<Emitente, $this> */
    public function emitente(): BelongsTo
    {
        return $this->belongsTo(Emitente::class);
    }

    /** @return HasMany<NotaItem, $this> */
    public function itens(): HasMany
    {
        return $this->hasMany(NotaItem::class)->orderBy('ordem');
    }

    /** @return HasMany<NotaEvento, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(NotaEvento::class)->orderBy('criado_em')->orderBy('id');
    }

    /**
     * Único caminho para mudar de estado: confere a transição e registra o evento junto.
     *
     * @param  array<string, mixed>  $dados  colunas gravadas na mesma operação
     */
    public function mudarEstado(EstadoNota $para, array $dados = []): void
    {
        if (! $this->estado->podeIrPara($para)) {
            throw new LogicException("A nota {$this->id} não pode ir de {$this->estado->value} para {$para->value}.");
        }

        if (isset($dados['motivo'])) {
            $dados['motivo'] = Str::limit($dados['motivo'], 490);
        }

        DB::transaction(function () use ($para, $dados): void {
            $de = $this->estado;
            $this->fill([...$dados, 'estado' => $para])->save();
            $evento = $this->eventos()->create([
                'de' => $de,
                'para' => $para,
                'cstat' => $dados['cstat'] ?? null,
                'motivo' => $dados['motivo'] ?? null,
                'criado_em' => now(),
            ]);

            AgendarWebhook::para($this, $evento);

            if ($para === EstadoNota::Autorizada) {
                GerarDanfeJob::dispatch($this->id);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estado' => EstadoNota::class,
            'destinatario' => 'array',
            'pagamentos' => 'array',
            'modelo' => 'integer',
            'serie' => 'integer',
            'numero' => 'integer',
            'total_produtos_centavos' => 'integer',
            'desconto_centavos' => 'integer',
            'total_centavos' => 'integer',
            'tentativas' => 'integer',
            'autorizada_em' => 'immutable_datetime',
            'proxima_tentativa_em' => 'immutable_datetime',
        ];
    }
}
