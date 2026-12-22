<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Assinaturas e cobrança. Os campos monetários com nome legado de créditos guardam reais. */
return new class extends Migration
{
    public function up(): void
    {
        // Assinaturas, franquias e qualificação.
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->string('nome');
            $table->integer('preco_mensal_centavos')->default(0);
            $table->integer('preco_anual_centavos')->default(0);
            $table->decimal('creditos_inclusos', 14, 2)->default(DB::raw('0'));
            $table->string('faixa_slug')->default('base');
            $table->integer('limite_clientes')->nullable();
            $table->integer('limite_cnpjs_monitorados')->nullable();
            $table->integer('frequencia_padrao_dias')->default(30);
            $table->string('profundidade_auto_monitor')->nullable();
            $table->integer('assentos_inclusos')->default(1);
            $table->decimal('rollover_cap_multiplicador', 4, 2)->default(1);
            $table->jsonb('capabilities')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('ordem')->default(0);
            $table->timestamps();
            $table->string('mp_preapproval_plan_id_mensal')->nullable();
            $table->string('mp_preapproval_plan_id_anual')->nullable();
            $table->integer('preco_assento_extra_centavos')->default(0);

            $table->unique('codigo');
        });

        Schema::create('cartoes_salvos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'cartoes_salvos_user_id_fkey')->cascadeOnDelete();
            $table->string('gateway', 20)->default('asaas');
            $table->string('asaas_customer_id');
            $table->text('asaas_card_token');
            $table->string('bandeira', 40)->nullable();
            $table->string('final', 4)->nullable();
            $table->string('status', 20)->default('ativo');
            $table->string('origem', 20);
            $table->string('motivo_inativacao', 40)->nullable();
            $table->timestamp('ativado_em')->nullable();
            $table->timestamp('inativado_em')->nullable();
            $table->string('ultimo_erro')->nullable();
            $table->timestamp('ultimo_erro_em')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX cartoes_salvos_um_ativo_por_usuario ON cartoes_salvos (user_id) WHERE status = 'ativo';
            SQL);

        // A unicidade dos identificadores externos é definida por índices independentes.
        Schema::create('account_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans');
            $table->string('status')->default('ativa');
            $table->string('ciclo')->default('mensal');
            $table->timestamp('iniciada_em')->nullable();
            $table->timestamp('renova_em')->nullable();
            $table->decimal('creditos_inclusos_saldo', 14, 2)->default(DB::raw('0'));
            $table->decimal('limite_consumo_automatico', 12, 2)->nullable();
            $table->integer('assentos_extras')->default(0);
            $table->timestamps();
            $table->string('mp_preapproval_id')->nullable();
            $table->timestamp('proximo_grant_em')->precision(null)->nullable();
            $table->timestamp('ultimo_grant_em')->precision(null)->nullable();
            $table->jsonb('proration_pendente')->nullable();
            $table->integer('espaco_extra_pacotes')->default(0);
            $table->jsonb('acordo_personalizado')->nullable();
            $table->decimal('saldo_mensal_contratado', 12, 2)->nullable();
            $table->integer('oabs_extras')->default(0);
            $table->string('asaas_subscription_id')->nullable();
            $table->timestamp('cancela_em')->nullable();
            $table->foreignId('cartao_salvo_id')->nullable()->constrained('cartoes_salvos')->nullOnDelete();

            $table->unique('user_id');
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX account_subscriptions_asaas_subscription_id_unique
                ON account_subscriptions (asaas_subscription_id);
            CREATE UNIQUE INDEX account_subscriptions_mp_preapproval_id_unique
                ON account_subscriptions (mp_preapproval_id);
            SQL);

        Schema::create('trial_qualificacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')
                ->constrained('accounts', indexName: 'trial_qualificacoes_account_id_fkey')->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'trial_qualificacoes_user_id_fkey')->cascadeOnDelete();
            $table->jsonb('respostas');
            $table->string('status', 20)->default('respondido');
            $table->decimal('valor_formulario', 10, 2)->default(DB::raw('0'));
            $table->decimal('valor_atendimento', 10, 2)->nullable();
            $table->foreignId('triado_por')->nullable()
                ->constrained('users', indexName: 'trial_qualificacoes_triado_por_fkey')->nullOnDelete();
            $table->timestamp('triado_em')->nullable();
            $table->foreignId('concluido_por')->nullable()
                ->constrained('users', indexName: 'trial_qualificacoes_concluido_por_fkey')->nullOnDelete();
            $table->timestamp('concluido_em')->nullable();
            $table->text('observacao_admin')->nullable();
            $table->timestamps();
            $table->timestamp('reuniao_em')->nullable();

            $table->unique('account_id', 'trial_qualificacoes_account_id_key');
            $table->index(['status', 'created_at']);
        });

        Schema::create('franquia_consumos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('eixo', 20);
            $table->smallInteger('unidades');
            $table->string('fonte_chave', 120);
            $table->string('alvo_chave', 120);
            $table->foreignId('consulta_lote_id')->nullable()->constrained('consulta_lotes')->nullOnDelete();
            $table->timestamp('estornado_em')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['account_id', 'eixo', 'created_at']);
            $table->index('consulta_lote_id');
        });

        // Saldo e cobrança.
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->string('type', 30);
            $table->string('description')->nullable();
            $table->string('source_type')->nullable();
            $table->bigInteger('source_id')->nullable();
            $table->timestamps();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('valor_promocional', 12, 2)->nullable();
            $table->decimal('saldo_promocional_apos', 12, 2)->nullable();
            $table->decimal('valor_campanha', 12, 2)->nullable();

            $table->index(['actor_user_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('recarga_automaticas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('pacote');
            $table->decimal('creditos', 14, 2);
            $table->decimal('valor', 10, 2);
            $table->integer('frequencia_meses')->nullable()->default(1);
            $table->string('status')->default('pendente');
            $table->string('mp_preapproval_id')->nullable();
            $table->timestamp('ultima_cobranca_em')->precision(null)->nullable();
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();
            $table->string('gatilho')->default('tempo');
            $table->decimal('limite_creditos', 14, 2)->nullable();
            $table->string('mp_customer_id')->nullable();
            $table->string('mp_card_id')->nullable();
            $table->boolean('cobranca_em_andamento')->default(false);
            $table->timestamp('ultima_tentativa_em')->precision(null)->nullable();
            $table->string('cartao_bandeira', 40)->nullable();
            $table->string('cartao_final', 4)->nullable();
            $table->string('cartao_validade', 5)->nullable();
            $table->string('gateway', 20)->default('mercadopago');
            $table->string('asaas_customer_id')->nullable();
            $table->string('asaas_card_token')->nullable();
            $table->foreignId('cartao_salvo_id')->nullable()->constrained('cartoes_salvos')->nullOnDelete();

            $table->unique('user_id');
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX recarga_automaticas_mp_preapproval_id_unique
                ON recarga_automaticas (mp_preapproval_id);
            SQL);

        Schema::create('mercado_pago_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('pacote');
            $table->string('mp_payment_id')->nullable();
            $table->string('mp_preference_id')->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('status_detail')->nullable();
            $table->string('payment_method', 40)->nullable();
            $table->decimal('valor', 10, 2);
            $table->decimal('creditos', 14, 2);
            $table->string('idempotency_key');
            $table->timestamp('credited_at')->nullable();
            $table->jsonb('payload')->nullable();
            $table->timestamps();
            $table->string('tipo', 20)->default('avulso');
            $table->foreignId('account_subscription_id')->nullable()
                ->constrained('account_subscriptions', indexName: 'mercado_pago_payments_account_subscription_id_fkey')
                ->nullOnDelete();
            $table->string('gateway', 20)->default('mercadopago');

            $table->unique('idempotency_key');
            $table->unique('mp_payment_id');
            $table->index(['user_id', 'status']);
        });

        Schema::create('comercial_parametros', function (Blueprint $table) {
            $table->id();
            $table->string('chave');
            $table->string('valor');
            $table->bigInteger('updated_by')->nullable();
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();

            $table->unique('chave', 'comercial_parametros_chave_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comercial_parametros');
        Schema::dropIfExists('mercado_pago_payments');
        Schema::dropIfExists('recarga_automaticas');
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('franquia_consumos');
        Schema::dropIfExists('trial_qualificacoes');
        Schema::dropIfExists('account_subscriptions');
        Schema::dropIfExists('cartoes_salvos');
        Schema::dropIfExists('subscription_plans');
    }
};
