<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cartórios, relatórios e pedidos da Ficha do Imóvel. */
return new class extends Migration
{
    public function up(): void
    {
        // Cartórios e matrículas.
        Schema::create('cartorio_serventias', function (Blueprint $table) {
            $table->id();
            $table->string('servico', 20);
            $table->string('uf', 2);
            $table->string('municipio', 120);
            $table->string('municipio_slug', 120);
            $table->string('opcao_cidade');
            $table->string('cidade_base_slug', 120);
            $table->smallInteger('ordinal')->nullable();
            $table->string('nome');
            $table->boolean('enderecavel');
            $table->integer('id_cidade_portal')->nullable();
            $table->integer('id_portal')->nullable();
            $table->boolean('atende');
            $table->string('cns', 6)->nullable();
            $table->date('medido_em');

            $table->unique(['servico', 'uf', 'opcao_cidade', 'nome'], 'cartorio_serventias_unica');
            $table->index(['servico', 'uf', 'cidade_base_slug'], 'cartorio_serventias_base_idx');
            $table->index('cns', 'cartorio_serventias_cns_idx');
            $table->index(['servico', 'uf', 'municipio_slug'], 'cartorio_serventias_municipio_idx');
        });

        Schema::create('cartorio_documentos_pedidos', function (Blueprint $table) {
            $table->id();
            $table->string('documento', 40);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('uf', 2);
            $table->string('municipio', 80);
            $table->string('municipio_slug', 80);
            $table->smallInteger('cartorio');
            $table->string('matricula', 40);
            $table->string('origem', 12);
            $table->string('numero_pedido', 40)->nullable();
            $table->bigInteger('consulta_lote_id')->nullable();
            $table->timestamp('observado_em');
            $table->timestamps();

            $table->index(
                ['documento', 'uf', 'municipio_slug', 'cartorio', 'matricula', 'observado_em'],
                'cartorio_docs_imovel_idx',
            );
        });

        Schema::create('pesquisa_previa_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('referencia_tipo', 40)->nullable();
            $table->bigInteger('referencia_id')->nullable();
            $table->string('documento', 14);
            $table->string('nome')->nullable();
            $table->string('uf', 2);
            $table->smallInteger('finalidade')->default(2);
            $table->string('estado', 20)->default('criado');
            $table->string('protocolo', 40)->nullable();
            $table->uuid('pesquisa_slug')->nullable();
            $table->uuid('cobranca_uuid')->nullable();
            $table->decimal('valor_orcado', 10, 2)->nullable();
            $table->decimal('valor_pago', 10, 2)->nullable();
            $table->decimal('saldo_antes', 10, 2)->nullable();
            $table->decimal('saldo_depois', 10, 2)->nullable();
            $table->string('status_pagamento', 30)->nullable();
            $table->string('status_pesquisa', 30)->nullable();
            $table->json('resultado')->nullable();
            $table->json('erro')->nullable();
            $table->timestamp('pago_em')->nullable();
            $table->timestamp('respondido_em')->nullable();
            $table->timestamp('conferido_em')->nullable();
            $table->timestamps();
            $table->string('conta', 60)->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->smallInteger('tentativas')->default(0);
            $table->timestamp('enfileirado_em')->nullable();
            $table->bigInteger('consulta_lote_id')->nullable();

            $table->unique('cobranca_uuid');
            $table->unique('idempotency_key');
            $table->index('consulta_lote_id');
            $table->index('conta');
            $table->index(['estado', 'conferido_em']);
            $table->index('estado');
            $table->index('pesquisa_slug');
            $table->index('protocolo');
        });

        Schema::create('matricula_leituras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->bigInteger('consulta_resultado_id')->nullable();
            $table->string('arquivo_path');
            $table->char('arquivo_sha256', 64);
            $table->string('status', 20)->default('pendente');
            $table->jsonb('leitura')->nullable();
            $table->jsonb('alertas')->nullable();
            $table->integer('recusados')->default(0);
            $table->text('motivo')->nullable();
            $table->string('modelo', 60)->nullable();
            $table->integer('tokens_entrada')->nullable();
            $table->integer('tokens_saida')->nullable();
            $table->decimal('custo_reais', 10, 4)->nullable();
            $table->decimal('segundos', 8, 1)->nullable();
            $table->decimal('valor_cobrado', 10, 2)->default(0);
            $table->bigInteger('saldo_transacao_id')->nullable();
            $table->timestamp('estornado_em')->nullable();
            $table->string('origem', 20)->default('resultado');
            $table->timestamps();

            $table->unique(['account_id', 'arquivo_sha256']);
            $table->index('consulta_resultado_id');
        });

        // Relatórios e Ficha do Imóvel.
        Schema::create('relatorio_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'relatorio_pedidos_user_id_fkey')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()
                ->constrained('accounts', indexName: 'relatorio_pedidos_account_id_fkey')->nullOnDelete();
            $table->foreignId('ator_user_id')->nullable()
                ->constrained('users', indexName: 'relatorio_pedidos_ator_user_id_fkey')->nullOnDelete();
            $table->string('tipo', 20)->default('essencial');
            $table->string('documento', 14);
            $table->string('tipo_pessoa', 2);
            $table->string('nome_informado', 200)->nullable();
            $table->jsonb('ufs')->default('[]');
            $table->text('finalidade');
            $table->string('alvo_tipo', 20)->nullable();
            $table->bigInteger('alvo_id')->nullable();
            $table->string('status', 20)->default('fila');
            $table->string('etapa', 20)->default('identificacao');
            $table->timestamp('etapa_iniciada_em')->nullable();
            $table->jsonb('dados_identificacao')->nullable();
            $table->jsonb('lotes')->default('{}');
            $table->jsonb('composicao')->nullable();
            $table->string('semaforo', 10)->nullable();
            $table->jsonb('achados')->nullable();
            $table->text('leitura_ia')->nullable();
            $table->decimal('preco_cobrado', 10, 2)->default(DB::raw('0'));
            $table->bigInteger('saldo_transacao_id')->nullable();
            $table->timestamp('estornado_em')->nullable();
            $table->string('arquivo_path')->nullable();
            $table->string('hash_doc', 32)->nullable();
            $table->integer('paginas')->nullable();
            $table->text('erro')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();

            $table->index(['status', 'etapa']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('ficha_pedidos', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40);
            $table->string('produto', 40);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('autor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 24)->default('aguardando_pagamento');
            $table->jsonb('dados');
            $table->decimal('valor', 10, 2);
            $table->decimal('emolumento', 10, 2)->default(0);
            $table->bigInteger('pagamento_id')->nullable();
            $table->foreignId('relatorio_pedido_id')->nullable()
                ->constrained('relatorio_pedidos')->nullOnDelete();
            $table->text('motivo_atencao')->nullable();
            $table->timestamp('pago_em')->nullable();
            $table->timestamp('avisado_pronto_em')->nullable();
            $table->timestamp('alertado_em')->nullable();
            $table->timestamps();
            $table->bigInteger('protocolo_oficialdata')->nullable();
            $table->string('arquivo_path')->nullable();
            $table->timestamp('pdf_expira_em')->nullable();
            $table->decimal('devolvido', 10, 2)->default(DB::raw('0'));

            $table->unique('pagamento_id');
            $table->unique('token');
            $table->index(['status', 'created_at']);
        });

        Schema::create('ficha_pessoas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('documento', 14);
            $table->string('tipo', 2);
            $table->string('nome')->nullable();
            $table->date('nascimento')->nullable();
            $table->timestamp('guardar_ate')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'documento']);
        });

        Schema::create('ficha_pessoa_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ficha_pessoa_id')->constrained('ficha_pessoas')->cascadeOnDelete();
            $table->foreignId('ficha_pedido_id')->constrained('ficha_pedidos')->cascadeOnDelete();
            $table->string('papel', 20);
            $table->string('origem', 12)->default('informado');
            $table->string('vinculo')->nullable();
            $table->jsonb('consultas')->nullable();
            $table->timestamps();

            $table->unique(
                ['ficha_pessoa_id', 'ficha_pedido_id', 'papel'],
                'ficha_pessoa_pedidos_ficha_pessoa_id_ficha_pedido_id_papel_uniq',
            );
            $table->index('ficha_pedido_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ficha_pessoa_pedidos');
        Schema::dropIfExists('ficha_pessoas');
        Schema::dropIfExists('ficha_pedidos');
        Schema::dropIfExists('relatorio_pedidos');
        Schema::dropIfExists('matricula_leituras');
        Schema::dropIfExists('pesquisa_previa_pedidos');
        Schema::dropIfExists('cartorio_documentos_pedidos');
        Schema::dropIfExists('cartorio_serventias');
    }
};
