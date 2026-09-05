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
        Schema::create('consulta_lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('cliente_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('plano_id')->nullable()->constrained('monitoramento_planos')->onDelete('restrict');
            $table->string('status', 20)->default('pendente'); // pendente, processando, concluido, erro
            $table->integer('total_participantes');
            $table->decimal('creditos_cobrados', 12, 2)->default(0);
            $table->string('tab_id', 36)->nullable();
            // QUEM criou o lote: `api` (integração externa) ou NULL/`tela`. Até 2026-08-31 o `modo`
            // do `ExecutarLoteAvulsoService` só ia para o log, e sem esta coluna não havia como o
            // fechamento saber se deve chamar o webhook do cliente — a alternativa era inferir pela
            // fonte, que dispararia webhook por consulta feita na TELA, com a mesma fonte.
            $table->string('origem', 20)->nullable()->index();
            $table->jsonb('resultado_resumo')->nullable();
            // Lote avulso por fontes (vertical advocacia): chaves selecionadas à la carte.
            // NULL = lote de plano (plano_id set) ou de clearance (plano_id null + fontes null).
            $table->jsonb('fontes_selecionadas')->nullable();
            // Safeguard LGPD (dado sensível art. 11): declaração feita ao consultar fonte sensível
            // (antecedentes/mandado). Trilha de auditoria — quem consultou declarou finalidade+base.
            $table->text('sensivel_finalidade')->nullable();
            $table->string('sensivel_base_legal', 255)->nullable();
            $table->timestamp('sensivel_declarado_em')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('processado_em')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index('tab_id');
        });

        Schema::create('consulta_lote_participantes', function (Blueprint $table) {
            $table->foreignId('consulta_lote_id')->constrained('consulta_lotes')->onDelete('cascade');
            $table->foreignId('participante_id')->constrained('participantes')->onDelete('cascade');
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['consulta_lote_id', 'participante_id']);
        });

        // Kits da consulta avulsa por fontes (vertical advocacia, fase 3): preset NOMEADO de
        // seleção com desconto — dado editável no admin, NÃO é plano/entidade de billing. O
        // desconto só se aplica quando a seleção do usuário bate exatamente com as fontes do kit.
        Schema::create('consulta_kits', function (Blueprint $table) {
            $table->id();
            // NULL = kit GLOBAL (preset do admin, pode ter desconto). Preenchido = preset PESSOAL
            // do usuário (combinação salva na tela de consulta; sem desconto, preço = soma).
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
            $table->string('nome', 120);
            $table->string('slug', 60)->unique();
            $table->string('descricao', 255)->nullable();
            $table->jsonb('fontes'); // chaves de fonte (mesmo vocabulário do FonteRegistry)
            $table->decimal('desconto_percentual', 5, 2)->default(0);
            // Preço FIXO em R$ do kit inteiro (override). NULL = precifica pela soma das fontes com
            // desconto_percentual. Preenchido = venc; rateado por fonte proporcional ao unitário no
            // precificar (estorno de falha continua devolvendo o preço efetivo por fonte).
            $table->decimal('preco_fixo', 8, 2)->nullable();
            // Kit DO SISTEMA (planos oficiais recriados da escada: Gratuito/Validação/Licitação/
            // Compliance). Hoje serve só como proteção de exclusão no CRUD — NÃO gate mais a vitrine
            // (quem decide visibilidade é `ativo` + `publico`). Preset pessoal (user_id) nunca é sistema.
            $table->boolean('sistema')->default(false);
            // Alcance da vitrine (só p/ kit global): 'todos' = todo usuário vê e é cobrado pelo kit;
            // 'selecionados' = só os usuários em consulta_kit_usuarios veem e levam o preço.
            $table->string('publico', 20)->default('todos');
            $table->boolean('ativo')->default(true);
            $table->integer('ordem')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'ativo']);
        });

        // Segmentação de kit global por usuário (publico='selecionados'): kit só aparece e cobra
        // pros usuários listados aqui. Vazio + publico='selecionados' = kit não aparece pra ninguém.
        Schema::create('consulta_kit_usuarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_id')->constrained('consulta_kits')->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamps();

            $table->unique(['kit_id', 'user_id']);
        });

        // Preço de venda por FONTE (R$), editável no admin (/app/admin/fontes). Vazia = cai no
        // fallback config (advocacia.precos.* → preco_fonte_default). CatalogoFontesAvulsas::precoDe
        // resolve DB override → config → default. `ativo=false` esconde a fonte da tela de seleção.
        Schema::create('fonte_precos', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 40)->unique(); // chave da fonte (FonteRegistry)
            $table->decimal('preco', 8, 2);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fonte_precos');
        Schema::dropIfExists('consulta_kit_usuarios');
        Schema::dropIfExists('consulta_kits');
        Schema::dropIfExists('consulta_lote_participantes');
        Schema::dropIfExists('consulta_lotes');
    }
};
