<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes_api', function (Blueprint $table) {
            $table->string('webhook_url', 500)->nullable();
            $table->text('webhook_segredo')->nullable(); // cifrado com a APP_KEY
        });

        Schema::create('webhook_entregas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('cliente_api_id')->constrained('clientes_api')->cascadeOnDelete();
            $table->foreignUuid('nota_evento_id')->unique()->constrained('nota_eventos')->cascadeOnDelete();
            $table->text('corpo'); // o texto exato que é assinado, igual em todas as tentativas
            $table->string('estado', 20);
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->timestampTz('proxima_tentativa_em')->nullable();
            $table->timestamps();

            $table->index(['estado', 'proxima_tentativa_em']);
        });

        Schema::create('webhook_tentativas', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('webhook_entrega_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('status_http')->nullable();
            $table->string('erro', 200)->nullable();
            $table->unsignedInteger('duracao_ms');
            $table->timestampTz('criada_em');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_tentativas');
        Schema::dropIfExists('webhook_entregas');
        Schema::table('clientes_api', fn (Blueprint $table) => $table->dropColumn(['webhook_url', 'webhook_segredo']));
    }
};
