<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // `cte_consultas` e as tabelas de tratamento do Clearance saíram com a área fiscal
        // (10/12/2026). Fica o certificado digital, usado pelos robôs.
        Schema::create('certificados_digitais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('arquivo_path');
            $table->text('senha_cifrada');
            $table->string('cnpj', 14)->nullable();
            $table->string('titular_nome')->nullable();
            $table->date('validade');
            $table->string('status', 16)->default('ativo');
            $table->timestamps();

            $table->unique('cliente_id'); // 1 certificado ativo por empresa
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificados_digitais');
    }
};
