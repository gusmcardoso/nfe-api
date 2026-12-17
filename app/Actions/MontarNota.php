<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\FormaPagamento;
use App\Models\Emitente;
use App\Models\Produto;
use App\Nfe\RateioDesconto;
use App\Support\Dinheiro;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Transforma o pedido validado nas colunas da nota e dos itens, com as contas fechadas. */
class MontarNota
{
    /**
     * @param  array<string, mixed>  $pedido
     * @return array{nota: array<string, mixed>, itens: list<array<string, mixed>>}
     */
    public function executar(Emitente $emitente, array $pedido): array
    {
        /** @var list<array{produto_id: int, quantidade: string, preco_centavos?: int}> $pedidos */
        $pedidos = $pedido['itens'];
        $produtos = Produto::with('regraTributaria')->findMany(array_column($pedidos, 'produto_id'))->keyBy('id');

        $itens = [];
        $erros = [];

        foreach ($pedidos as $i => $item) {
            $itens[] = $this->item($emitente, $produtos, $item, $i, $erros);
        }

        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }

        $totais = array_column($itens, 'total_centavos');
        $totalProdutos = array_sum($totais);
        $desconto = $pedido['desconto_centavos'] ?? 0;

        if ($desconto >= $totalProdutos) {
            throw ValidationException::withMessages(['desconto_centavos' => 'O desconto deve ser menor que o total dos itens.']);
        }

        $total = $totalProdutos - $desconto;
        $pago = array_sum(array_column($pedido['pagamentos'], 'valor_centavos'));

        if ($pago !== $total) {
            throw ValidationException::withMessages([
                'pagamentos' => "A soma dos pagamentos ({$pago}) deve ser igual ao total da nota ({$total}), em centavos.",
            ]);
        }

        foreach (RateioDesconto::ratear($desconto, $totais) as $i => $parte) {
            $itens[$i]['desconto_centavos'] = $parte;
        }

        return [
            'nota' => [
                'destinatario' => $pedido['destinatario'],
                'pagamentos' => array_map(fn (array $p) => [
                    'forma' => FormaPagamento::from($p['forma'])->value,
                    'valor_centavos' => $p['valor_centavos'],
                ], $pedido['pagamentos']),
                'total_produtos_centavos' => $totalProdutos,
                'desconto_centavos' => $desconto,
                'total_centavos' => $total,
            ],
            'itens' => $itens,
        ];
    }

    /**
     * @param  Collection<int, Produto>  $produtos
     * @param  array{produto_id: int, quantidade: string, preco_centavos?: int}  $item
     * @param  array<string, string>  $erros
     * @return array<string, mixed>
     */
    private function item(Emitente $emitente, Collection $produtos, array $item, int $i, array &$erros): array
    {
        $campo = "itens.{$i}.produto_id";
        $produto = $produtos->get($item['produto_id']);

        if ($produto === null) {
            $erros[$campo] = 'O produto informado não existe.';

            return [];
        }

        $regra = $produto->regraTributaria?->vigenteEm(now($this->fuso()));

        if ($regra === null) {
            $erros[$campo] = 'O produto não tem regra tributária vigente hoje.';

            return [];
        }

        if (($regra->icms_csosn !== null) !== $emitente->crt->usaCsosn()) {
            $erros[$campo] = 'A regra tributária do produto não combina com o regime do emitente.';

            return [];
        }

        $preco = $item['preco_centavos'] ?? $produto->preco_centavos;
        $total = Dinheiro::totalDoItem($item['quantidade'], $preco);

        if ($total === 0) {
            $erros["itens.{$i}.quantidade"] = 'Quantidade vezes preço deve dar pelo menos 1 centavo.';
        }

        return [
            'ordem' => $i + 1,
            'produto_id' => $produto->id,
            'regra_vigencia_id' => $regra->id,
            'codigo' => $produto->codigo,
            'descricao' => $produto->descricao,
            'ncm' => $produto->ncm,
            'unidade' => $produto->unidade,
            'origem' => $produto->origem,
            'quantidade' => $item['quantidade'],
            'preco_centavos' => $preco,
            'total_centavos' => $total,
        ];
    }

    /** O banco guarda em UTC, mas "hoje", para o imposto, é o dia na loja. */
    private function fuso(): string
    {
        return config()->string('nfe.fuso');
    }
}
