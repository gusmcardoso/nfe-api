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
        Schema::create('notas', function (Blueprint $table) {
            $table->uuid('id')->primary(); // não revela quantas notas existem
            $table->foreignId('cliente_api_id')->constrained('clientes_api')->restrictOnDelete();
            $table->foreignId('emitente_id')->constrained()->restrictOnDelete();

            // Idempotência: o mesmo pedido enviado duas vezes gera uma nota só.
            $table->string('chave_idempotencia', 100);
            $table->string('hash_pedido', 64);

            $table->string('estado', 20);
            $table->unsignedSmallInteger('modelo')->default(55);
            $table->unsignedSmallInteger('serie')->nullable();
            $table->unsignedInteger('numero')->nullable();
            $table->string('chave', 44)->nullable()->unique();

            $table->jsonb('destinatario');
            $table->jsonb('pagamentos');
            $table->unsignedBigInteger('total_produtos_centavos');
            $table->unsignedBigInteger('desconto_centavos')->default(0);
            $table->unsignedBigInteger('total_centavos');

            $table->text('xml_assinado')->nullable();
            $table->text('xml_autorizado')->nullable();
            $table->string('protocolo', 20)->nullable();
            $table->string('cstat', 3)->nullable();
            $table->string('motivo', 500)->nullable();
            $table->timestampTz('autorizada_em')->nullable();

            // Controle das novas tentativas.
            $table->unsignedInteger('tentativas')->default(0);
            $table->timestampTz('proxima_tentativa_em')->nullable();
            $table->timestamps();

            $table->unique(['cliente_api_id', 'chave_idempotencia']);
            $table->unique(['emitente_id', 'modelo', 'serie', 'numero']);
            $table->index(['estado', 'proxima_tentativa_em']);
        });

        // Serve de última defesa: sem protocolo não é autorizada, sem XML guardado não foi enviada.
        DB::statement("ALTER TABLE notas ADD CONSTRAINT notas_estado_valido CHECK (estado IN ('pendente', 'assinada', 'incerta', 'autorizada', 'rejeitada'))");
        DB::statement("ALTER TABLE notas ADD CONSTRAINT notas_xml_antes_do_envio CHECK (estado NOT IN ('assinada', 'incerta', 'autorizada') OR num_nulls(numero, chave, xml_assinado) = 0)");
        DB::statement("ALTER TABLE notas ADD CONSTRAINT notas_autorizada_tem_protocolo CHECK (estado <> 'autorizada' OR num_nulls(protocolo, xml_autorizado) = 0)");

        Schema::create('nota_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('nota_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('ordem');
            $table->foreignId('produto_id')->constrained()->restrictOnDelete();
            $table->foreignId('regra_vigencia_id')->constrained('regra_vigencias')->restrictOnDelete();

            // Cópia do produto na hora da venda: mudar o cadastro não muda a nota.
            $table->string('codigo', 60);
            $table->string('descricao', 120);
            $table->string('ncm', 8);
            $table->string('unidade', 6);
            $table->unsignedSmallInteger('origem');

            $table->decimal('quantidade', 15, 4);
            $table->unsignedBigInteger('preco_centavos');
            $table->unsignedBigInteger('total_centavos');
            $table->unsignedBigInteger('desconto_centavos')->default(0);

            $table->unique(['nota_id', 'ordem']);
        });

        // Histórico das mudanças de estado: só recebe linhas novas.
        Schema::create('nota_eventos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('nota_id')->constrained()->cascadeOnDelete();
            $table->string('de', 20)->nullable();
            $table->string('para', 20);
            $table->string('cstat', 3)->nullable();
            $table->string('motivo', 500)->nullable();
            $table->timestampTz('criado_em', 3);

            $table->index(['nota_id', 'criado_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nota_eventos');
        Schema::dropIfExists('nota_itens');
        Schema::dropIfExists('notas');
    }
};
