<?php

declare(strict_types=1);

// Só as regras usadas no projeto. O teste de tradução avisa se faltar alguma.
return [
    'array' => 'O campo :attribute deve ser uma lista.',
    'between' => ['numeric' => 'O campo :attribute deve ficar entre :min e :max.'],
    'date' => 'O campo :attribute deve ser uma data válida.',
    'digits' => 'O campo :attribute deve ter :digits dígitos.',
    'digits_between' => 'O campo :attribute deve ter entre :min e :max dígitos.',
    'email' => 'O campo :attribute deve ser um e-mail válido.',
    'enum' => 'O valor de :attribute não é aceito.',
    'exists' => 'O :attribute informado não existe.',
    'in' => 'O valor de :attribute não é aceito.',
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'list' => 'O campo :attribute deve ser uma lista.',
    'max' => [
        'array' => 'O campo :attribute aceita no máximo :max itens.',
        'numeric' => 'O campo :attribute deve ser no máximo :max.',
        'string' => 'O campo :attribute aceita no máximo :max caracteres.',
    ],
    'min' => [
        'array' => 'O campo :attribute precisa de pelo menos :min item.',
        'numeric' => 'O campo :attribute deve ser no mínimo :min.',
        'string' => 'O campo :attribute precisa de pelo menos :min caracteres.',
    ],
    'not_regex' => 'O formato de :attribute é inválido.',
    'regex' => 'O formato de :attribute é inválido.',
    'required' => 'O campo :attribute é obrigatório.',
    'string' => 'O campo :attribute deve ser um texto.',
    'unique' => 'Já existe um registro com este :attribute.',
    'url' => 'O campo :attribute deve ser um endereço válido.',
];
