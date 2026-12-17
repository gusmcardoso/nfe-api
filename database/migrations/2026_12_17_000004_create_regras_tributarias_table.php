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
        Schema::create('regras_tributarias', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 100)->unique();
            $table->timestamps();
        });

        // Quando o imposto muda, entra uma linha nova. A antiga fica como histórico.
        Schema::create('regra_vigencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('regra_tributaria_id')->constrained('regras_tributarias')->restrictOnDelete();
            $table->date('valida_desde');
            $table->string('cfop_interno', 4);
            $table->string('cfop_interestadual', 4)->nullable();
            $table->string('icms_cst', 2)->nullable();
            $table->string('icms_csosn', 3)->nullable();
            $table->decimal('icms_aliquota', 7, 4)->default(0);
            $table->string('pis_cst', 2);
            $table->decimal('pis_aliquota', 7, 4)->default(0);
            $table->string('cofins_cst', 2);
            $table->decimal('cofins_aliquota', 7, 4)->default(0);

            // Reforma tributária: vazios até o contador confirmar.
            $table->string('ibscbs_cst', 3)->nullable();
            $table->string('ibscbs_cclasstrib', 6)->nullable();
            $table->decimal('ibs_uf_aliquota', 7, 4)->nullable();
            $table->decimal('ibs_municipio_aliquota', 7, 4)->nullable();
            $table->decimal('cbs_aliquota', 7, 4)->nullable();

            $table->boolean('conferida_pelo_contador')->default(false);
            $table->timestamps();

            $table->unique(['regra_tributaria_id', 'valida_desde']);
        });

        // Simples Nacional usa CSOSN, regime normal usa CST: sempre um, nunca os dois.
        DB::statement('ALTER TABLE regra_vigencias ADD CONSTRAINT regra_vigencias_cst_ou_csosn CHECK (num_nonnulls(icms_cst, icms_csosn) = 1)');
        // IBS/CBS: ou tudo preenchido, ou nada.
        DB::statement('ALTER TABLE regra_vigencias ADD CONSTRAINT regra_vigencias_ibscbs_completo CHECK (num_nonnulls(ibscbs_cst, ibscbs_cclasstrib, ibs_uf_aliquota, ibs_municipio_aliquota, cbs_aliquota) IN (0, 5))');
    }

    public function down(): void
    {
        Schema::dropIfExists('regra_vigencias');
        Schema::dropIfExists('regras_tributarias');
    }
};
