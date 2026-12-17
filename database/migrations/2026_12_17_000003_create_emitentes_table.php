<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emitentes', function (Blueprint $table) {
            $table->id();
            $table->string('cnpj', 14)->unique(); // texto: o CNPJ pode ter letras
            $table->string('inscricao_estadual', 14);
            $table->string('razao_social', 60);
            $table->string('nome_fantasia', 60)->nullable();
            $table->unsignedSmallInteger('crt'); // regime tributário
            $table->string('logradouro', 60);
            $table->string('numero', 60);
            $table->string('complemento', 60)->nullable();
            $table->string('bairro', 60);
            $table->string('municipio', 60);
            $table->string('codigo_municipio', 7); // código do IBGE
            $table->string('uf', 2);
            $table->string('cep', 8);
            $table->string('telefone', 14)->nullable();
            $table->timestamps();
        });

        Schema::create('numeracoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('emitente_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('modelo');
            $table->unsignedSmallInteger('serie');
            $table->unsignedInteger('proximo_numero')->default(1);
            $table->timestamps();

            $table->unique(['emitente_id', 'modelo', 'serie']);
        });

        // O banco também recusa o que está fora da faixa da NF-e, venha de onde vier.
        DB::statement('ALTER TABLE numeracoes ADD CONSTRAINT numeracoes_numero_valido CHECK (proximo_numero BETWEEN 1 AND 1000000000)');
        DB::statement('ALTER TABLE numeracoes ADD CONSTRAINT numeracoes_serie_valida CHECK (serie BETWEEN 0 AND 999)');
    }

    public function down(): void
    {
        Schema::dropIfExists('numeracoes');
        Schema::dropIfExists('emitentes');
    }
};
