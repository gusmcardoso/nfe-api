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
        Schema::create('produtos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 60)->unique();
            $table->string('descricao', 120);
            $table->string('ncm', 8);
            $table->string('unidade', 6);
            $table->unsignedSmallInteger('origem')->default(0); // 0 = nacional
            $table->unsignedBigInteger('preco_centavos');
            $table->foreignId('regra_tributaria_id')->constrained('regras_tributarias')->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE produtos ADD CONSTRAINT produtos_preco_positivo CHECK (preco_centavos > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('produtos');
    }
};
