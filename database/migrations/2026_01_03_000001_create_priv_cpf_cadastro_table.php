<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('priv_cpf_cadastro', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->onDelete('set null');
            $table->string('cpf', 11)->unique();
            $table->string('nome', 255)->nullable();
            // Nome CIVIL oficial da Receita Federal (retorno do `cadastro_pf`). Resolvido 1× por
            // CPF e reutilizado — evita o 608 billable do antecedentes criminais, que exige o nome
            // EXATO da base da PF. Presença dupla como flag "nome oficial já verificado": enquanto
            // null, o painel oferece a verificação; preenchido, a reutiliza de graça.
            $table->string('nome_oficial', 255)->nullable();
            $table->string('cod_pais', 5)->default('1058')->nullable();
            $table->string('uf', 2)->nullable();
            $table->string('codigo_municipal', 7)->nullable();
            $table->string('municipio_nome', 100)->nullable();
            $table->string('cep', 8)->nullable();
            $table->string('bairro', 60)->nullable();
            $table->string('endereco', 255)->nullable();
            $table->string('numero', 10)->nullable();
            $table->string('complemento', 60)->nullable();
            $table->string('inscricao_estadual', 20)->nullable();
            // IM: número estável, resolvido 1× e persistido; nunca reconsultado (só a CND municipal).
            $table->string('inscricao_municipal', 30)->nullable();
            $table->string('suframa', 9)->nullable();
            // Identidade PF estável (resolvida 1× e reutilizada — nunca re-pedida ao usuário, como
            // a IM). Alimenta o prefill dos campos que certas fontes exigem como INPUT (nascimento,
            // filiação, UF de nascimento, título eleitoral). docs/plataforma/camada-consultas/criar-alvo-avulso.md F5.
            $table->date('birthdate')->nullable();
            $table->string('sexo', 30)->nullable();
            $table->string('nome_mae', 255)->nullable();
            $table->string('nome_pai', 255)->nullable();
            $table->string('uf_nascimento', 2)->nullable();
            $table->string('titulo_eleitoral', 20)->nullable();
            $table->timestamps();

            // Índices
            $table->index('uf');
            $table->index('codigo_municipal');
            $table->index('nome');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('priv_cpf_cadastro');
    }
};
