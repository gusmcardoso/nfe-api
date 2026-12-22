<?php

declare(strict_types=1);

return [

    // "simulada" roda tudo sem certificado nem internet. "homologacao" fala com a SEFAZ de testes.
    // Não existe opção de produção.
    'sefaz' => env('SEFAZ', 'simulada'),

    // Dados do emitente: vêm do .env porque o repositório é público.
    'emitente' => [
        'cnpj' => env('EMITENTE_CNPJ'),
        'inscricao_estadual' => env('EMITENTE_IE'),
        'razao_social' => env('EMITENTE_RAZAO_SOCIAL'),
        'nome_fantasia' => env('EMITENTE_NOME_FANTASIA'),
        'crt' => env('EMITENTE_CRT'),
        'logradouro' => env('EMITENTE_LOGRADOURO'),
        'numero' => env('EMITENTE_NUMERO'),
        'complemento' => env('EMITENTE_COMPLEMENTO'),
        'bairro' => env('EMITENTE_BAIRRO'),
        'municipio' => env('EMITENTE_MUNICIPIO'),
        'codigo_municipio' => env('EMITENTE_CODIGO_MUNICIPIO'),
        'uf' => env('EMITENTE_UF'),
        'cep' => env('EMITENTE_CEP'),
        'telefone' => env('EMITENTE_TELEFONE'),
    ],

    // Quem desenvolveu o sistema. O Tocantins exige (rejeição 972).
    'responsavel_tecnico' => [
        'cnpj' => env('RESPTEC_CNPJ'),
        'contato' => env('RESPTEC_CONTATO'),
        'email' => env('RESPTEC_EMAIL'),
        'telefone' => env('RESPTEC_TELEFONE'),
    ],

    // Caminhos dentro do container do worker, o único que monta essa pasta.
    'certificado' => [
        'arquivo' => env('CERT_ARQUIVO', '/run/segredos/certificado.p12'),
        'arquivo_da_senha' => env('CERT_ARQUIVO_SENHA', '/run/segredos/certificado.senha'),
    ],

    // A série de testes deve ser diferente da usada pela loja.
    // De 1 a 889: a SEFAZ reserva as demais para outros tipos de emissão (rejeição 244).
    'serie' => (int) env('NFE_SERIE', 880),

    // Fuso da loja: define o dia da regra tributária e a data de emissão.
    'fuso' => env('NFE_FUSO', 'America/Araguaina'),

    // Quem entrega os webhooks: "laravel" (o worker de sempre) ou "hyperf" (workers/webhooks).
    'webhook_entrega' => env('WEBHOOK_ENTREGA', 'laravel'),

    // Só para testar na própria máquina: libera http e endereços internos nos webhooks.
    'webhook_rede_interna' => (bool) env('WEBHOOK_REDE_INTERNA', false),

];
