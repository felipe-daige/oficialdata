<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Painel do cadastro (2026-08-16): onde as pessoas desistem, e o que elas veem.
 *
 * `signup_funil_diario` — contagem AGREGADA de quem alcançou cada etapa. Agregada por
 * construção: dia + etapa + persona e um contador. Não guarda IP, user agent, sessão nem
 * qualquer identificador — não dá para reconstruir uma pessoa a partir dela, e é por isso que
 * pode ser coletada sem consentimento de marketing (é estatística, não perfilamento). Contar
 * `users.created_at` responde quantos criaram conta; só esta tabela responde quantos pararam
 * na senha.
 *
 * `cadastro_opcoes` — o vocabulário do formulário (personas, objetivos, faixas) editável pelo
 * admin. `config/cadastro.php` continua sendo o padrão de fábrica: tabela vazia = tela igual à
 * de hoje. Mesma regra do override de preços e dos kits — mudar uma opção de venda não deveria
 * exigir deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_funil_diario', function (Blueprint $table) {
            $table->id();
            $table->date('dia');
            // 1..5 = etapa alcançada no formulário. Conta criada não entra aqui: sai de `users`.
            $table->smallInteger('etapa');
            $table->string('persona', 20);
            $table->unsignedInteger('total')->default(0);
            $table->timestamps();

            $table->unique(['dia', 'etapa', 'persona']);
            $table->index('dia');
        });

        Schema::create('cadastro_opcoes', function (Blueprint $table) {
            $table->id();
            // persona | objetivo | volume | faturamento
            $table->string('tipo', 20);
            // Só objetivo usa: a qual persona a opção pertence. Nos demais tipos fica null.
            $table->string('persona', 20)->nullable();
            // O que persiste em `users` (users.persona, users.objetivo_inicial, ...). Trocar o
            // slug de uma opção viva reescreve o vocabulário do histórico — a tela avisa.
            $table->string('slug', 40);
            $table->string('label', 120);
            $table->string('ajuda', 255)->nullable();
            // Só objetivo usa: destino da primeira visita. Validado como caminho /app/... na
            // gravação; o redirect nunca aceita URL vinda do cliente.
            $table->string('destino', 120)->nullable();
            // Só objetivo usa: sob qual cartão da etapa 2 a opção aparece (config
            // `cadastro.intencoes`). NULL = fora dos cartões, na saída de escape da tela.
            $table->string('intencao', 20)->nullable();
            $table->smallInteger('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['tipo', 'persona', 'slug']);
            $table->index(['tipo', 'ativo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cadastro_opcoes');
        Schema::dropIfExists('signup_funil_diario');
    }
};
