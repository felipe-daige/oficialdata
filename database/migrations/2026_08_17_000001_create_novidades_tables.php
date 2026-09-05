<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Novidades do produto (o foguete da topbar) — 2026-08-17.
 *
 * `novidades` é o changelog que o operador escreve pelo console admin: nada de deploy para
 * anunciar uma fonte nova. Rascunho existe (`publicado_em` nulo) porque escrever o anúncio e
 * soltá-lo são momentos diferentes — quem redige quer revisar antes de aparecer para a base.
 *
 * `novidade_leituras` guarda "esta pessoa já viu esta novidade". Fica em tabela própria, e não
 * numa coluna `visto_em` em `users`, porque o badge conta ITENS não lidos: com uma data só,
 * abrir o painel uma vez zeraria tudo o que fosse publicado depois no mesmo dia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('novidades', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 150);
            // Uma linha, é o que o painel mostra. O corpo (`conteudo`) é opcional e só abre
            // quando a pessoa expande.
            $table->string('resumo', 255);
            $table->text('conteudo')->nullable();
            // novidade | melhoria | correcao — muda só a cor da tarja e o rótulo.
            $table->string('tipo', 20)->default('novidade');
            // "Saiba mais": caminho interno (/app/...) ou URL. Opcional.
            $table->string('url', 255)->nullable();
            // Nulo = rascunho: não sai no painel nem conta no badge.
            $table->timestamp('publicado_em')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('publicado_em');
        });

        Schema::create('novidade_leituras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('novidade_id')->constrained('novidades')->cascadeOnDelete();
            $table->timestamp('lido_em');

            $table->unique(['user_id', 'novidade_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('novidade_leituras');
        Schema::dropIfExists('novidades');
    }
};
