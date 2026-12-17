<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\FormaPagamento;
use App\Support\Documento;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use NFePHP\Common\UFList;

class NotaRequest extends FormRequest
{
    /** Caracteres que a NF-e aceita: sem emoji, sem quebra de linha e sem espaço nas pontas. */
    private const TEXTO = 'regex:/^[!-ÿ](?:[ -ÿ]*[!-ÿ])?$/Du';

    /** Código do IBGE de cada estado: os 2 primeiros dígitos do código do município. */
    private const UFS = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'destinatario' => ['required', 'array'],
            'destinatario.nome' => ['required', 'string', 'min:2', 'max:60', self::TEXTO],
            'destinatario.documento' => ['required', 'string', function (string $campo, mixed $valor, Closure $falha): void {
                if (! is_string($valor) || ! (Documento::cpfValido($valor) || Documento::cnpjValido($valor))) {
                    $falha('Informe um CPF ou CNPJ válido, sem pontuação.');
                }
            }],
            'destinatario.inscricao_estadual' => ['nullable', 'string', 'regex:/^\d{2,14}$/D'],
            'destinatario.email' => ['nullable', 'string', 'email', 'max:60'],
            'destinatario.endereco' => ['required', 'array'],
            'destinatario.endereco.logradouro' => ['required', 'string', 'min:2', 'max:60', self::TEXTO],
            'destinatario.endereco.numero' => ['required', 'string', 'max:60', self::TEXTO],
            'destinatario.endereco.complemento' => ['nullable', 'string', 'max:60', self::TEXTO],
            'destinatario.endereco.bairro' => ['required', 'string', 'min:2', 'max:60', self::TEXTO],
            'destinatario.endereco.municipio' => ['required', 'string', 'min:2', 'max:60', self::TEXTO],
            'destinatario.endereco.uf' => ['bail', 'required', 'string', Rule::in(self::UFS)],
            'destinatario.endereco.codigo_municipio' => ['bail', 'required', 'string', 'digits:7', function (string $campo, string $valor, Closure $falha): void {
                $uf = $this->input('destinatario.endereco.uf');

                if (in_array($uf, self::UFS, true) && substr($valor, 0, 2) !== (string) UFList::getCodeByUF($uf)) {
                    $falha('O código do município não é do estado informado.');
                }
            }],
            'destinatario.endereco.cep' => ['required', 'string', 'digits:8'],

            'itens' => ['required', 'list', 'min:1', 'max:100'],
            'itens.*.produto_id' => ['required', 'integer:strict'],
            // Texto, e não número: em JSON, 0.1 vira um float que não é exatamente 0,1.
            'itens.*.quantidade' => ['bail', 'required', 'string', 'regex:/^\d{1,5}(\.\d{1,4})?$/D', 'not_regex:/^[0.]+$/D'],
            'itens.*.preco_centavos' => ['sometimes', 'integer:strict', 'between:1,999999999'],

            'desconto_centavos' => ['sometimes', 'integer:strict', 'min:0'],

            'pagamentos' => ['required', 'list', 'min:1', 'max:10'],
            'pagamentos.*.forma' => ['required', Rule::enum(FormaPagamento::class)],
            'pagamentos.*.valor_centavos' => ['required', 'integer:strict', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'itens.*.quantidade.regex' => 'Envie a quantidade como texto, com ponto e até 4 casas: "2.5".',
            'itens.*.quantidade.string' => 'Envie a quantidade como texto, com ponto e até 4 casas: "2.5".',
            'itens.*.quantidade.not_regex' => 'A quantidade deve ser maior que zero.',
        ];
    }
}
