<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Produto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Serve para criar (POST) e para substituir (PUT): nos dois, o produto vem completo. */
class ProdutoRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $atual = $this->route('produto');

        return [
            'codigo' => ['required', 'string', 'max:60', Rule::unique('produtos')->ignore($atual instanceof Produto ? $atual->id : null)],
            'descricao' => ['required', 'string', 'max:120'],
            'ncm' => ['required', 'string', 'regex:/^\d{8}$/D'],
            'unidade' => ['required', 'string', 'max:6'],
            'origem' => ['sometimes', 'integer:strict', 'between:0,8'],
            'preco_centavos' => ['required', 'integer:strict', 'between:1,999999999'],
            'regra_tributaria_id' => ['required', 'integer:strict', Rule::exists('regras_tributarias', 'id')],
        ];
    }
}
