<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('monitoramento_assinaturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->onDelete('cascade');
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->onDelete('cascade');
            // 3º alvo possível: GRUPO (monitoramento dinâmico — cada ciclo consulta os membros
            // atuais). Excluir o grupo cancela a assinatura (cascade de negócio).
            $table->foreignId('grupo_id')->nullable()->constrained('participantes_grupos')->onDelete('cascade');
            // plano_id nullable: assinatura à la carte (migração por-fonte, backward-compat) não tem
            // plano — a seleção de fontes vive em `fontes`. Legado (escada) mantém plano_id set.
            $table->foreignId('plano_id')->nullable()->constrained('monitoramento_planos');
            // Seleção de fontes à la carte (null = assinatura legada por plano). Backward-compat:
            // DispararConsultaMonitoramento deriva consultasIncluidas/etapas/preço daqui quando set.
            $table->jsonb('fontes')->nullable();
            // Modo de agenda (2026-10-14). `frequencia` = a cada `frequencia_dias` (tudo o que existia).
            // `vencimento` = renovação de certidão: UMA fonte, e a próxima execução sai da validade
            // da certidão (AgendaRenovacao), não da frequência. Spec:
            // docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
            $table->string('modo', 20)->default('frequencia');
            $table->enum('status', ['ativo', 'pausado', 'cancelado'])->default('ativo');
            $table->string('pausada_motivo')->nullable(); // manual | saldo | falhas — null quando ativa
            $table->integer('frequencia_dias')->default(30); // 30 = mensal
            $table->timestamp('proxima_execucao_em')->nullable();
            $table->timestamp('ultima_execucao_em')->nullable();
            // Renovação de certidão (modo `vencimento`): marco do contador de tentativas. Reinicia ao
            // ligar/religar e quando a validade realmente avança — a 2ª via da MESMA certidão não
            // reinicia (ver RenovacaoCertidao::aoRegistrar). Aplicada à mão em prod (ALTER).
            $table->timestamp('tentativas_desde')->nullable();
            $table->timestamps();

            $table->unique(['participante_id', 'plano_id']); // Um participante só pode ter uma assinatura por plano
            $table->unique(['cliente_id', 'plano_id']);       // Um cliente só pode ter uma assinatura por plano
            $table->unique(['grupo_id', 'plano_id']);         // Um grupo só pode ter uma assinatura por plano
        });

        if (! Schema::hasTable('account_subscriptions')) {
            Schema::create('account_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->onDelete('cascade');
                // sem cascade: arquivar plano via is_active, nunca hard-delete (RESTRICT protege assinaturas)
                $table->foreignId('subscription_plan_id')->constrained('subscription_plans');
                // string (não enum) de propósito: estados de cobrança podem crescer sem ALTER de constraint
                $table->string('status')->default('ativa'); // pendente, ativa, trial, cancelada, inadimplente
                $table->string('ciclo')->default('mensal');  // mensal, anual
                $table->timestamp('iniciada_em')->nullable();
                $table->timestamp('renova_em')->nullable();
                // Cancelamento pelo cliente (2026-10-16): os benefícios seguem até o fim do período
                // pago. A assinatura fica `ativa` até aqui, e `assinatura:encerrar-canceladas` encerra.
                $table->timestamp('cancela_em')->nullable();
                $table->decimal('creditos_inclusos_saldo', 12, 2)->default(0);
                // Saldo mensal COMO CONTRATADO nesta assinatura (2026-09-15). Reduzir o saldo do
                // plano no meio do contrato é downgrade unilateral — o cliente assinou vendo um
                // número. Gravado na assinatura, o plano novo só vale para quem assina a partir
                // dele.
                //
                // ⚠️ `null` é "não foi gravado, vale o plano"; `0.00` é a decisão de que ESTA
                // assinatura não recebe saldo. Tratar os dois igual devolveria saldo a quem foi
                // deliberadamente zerado.
                $table->decimal('saldo_mensal_contratado', 12, 2)->nullable();
                $table->decimal('limite_consumo_automatico', 12, 2)->nullable(); // cap do cliente em R$; null = default
                $table->integer('assentos_extras')->default(0);
                $table->integer('espaco_extra_pacotes')->default(0); // pacotes de armazenamento extra (add-on mensal via saldo)
                $table->integer('oabs_extras')->default(0); // OABs acima do teto do plano (add-on mensal via saldo, 2026-10-08)
                $table->string('mp_preapproval_id')->nullable()->unique(); // id do preapproval (assinatura) no MP
                $table->string('asaas_subscription_id')->nullable()->unique(); // id da assinatura no Asaas (sub_…)
                $table->timestamp('proximo_grant_em')->nullable();         // quando o scheduler concede o próximo mês
                $table->timestamp('ultimo_grant_em')->nullable();          // última concessão (guard de idempotência)
                // Proration da troca de plano: fração do ciclo ainda não usada no momento da troca.
                // Setado em TrocarPlanoMercadoPago, consumido/limpo por ConcederCreditosService na
                // 1ª concessão do tier destino (expira antigo pro-rata + concede novo pro-rata).
                $table->jsonb('proration_pendente')->nullable();
                $table->jsonb('acordo_personalizado')->nullable();
                $table->timestamps();
            });
        }

        // Saldo congelado por assinatura (D17, 2026-09-15 — idempotente): cobre bancos onde
        // account_subscriptions já existia. 🔴 Achado em 2026-10-01 (task-1 de `planos-no-ar`):
        // esta coluna foi acrescentada ao bloco de CRIAÇÃO acima quando a migration já tinha
        // rodado em produção (batch 1, 2026-01-14) e NUNCA ganhou o bloco idempotente — ela nunca
        // existiu na produção real, então `AccountSubscription::saldoMensalDevido()` sempre caía
        // no saldo do PLANO (nunca congelava nada) sem que nenhum teste pegasse (RefreshDatabase
        // recria o schema do zero, passa pelo bloco de criação, sempre teve a coluna). Ver
        // `feedback_editar_migration_aplicar_delta_prod` — mesmo padrão do `proration_pendente`
        // logo abaixo, só que escrito 1 ciclo depois do bug.
        if (Schema::hasTable('account_subscriptions')
            && ! Schema::hasColumn('account_subscriptions', 'saldo_mensal_contratado')) {
            Schema::table('account_subscriptions', function (Blueprint $table) {
                $table->decimal('saldo_mensal_contratado', 12, 2)->nullable()->after('creditos_inclusos_saldo');
            });
        }

        // Coluna de proration (idempotente): cobre bancos onde account_subscriptions já existia.
        if (Schema::hasTable('account_subscriptions')
            && ! Schema::hasColumn('account_subscriptions', 'proration_pendente')) {
            Schema::table('account_subscriptions', function (Blueprint $table) {
                $table->jsonb('proration_pendente')->nullable()->after('ultimo_grant_em');
            });
        }

        // Coluna do add-on de espaço (idempotente): cobre bancos onde a tabela já existia.
        if (Schema::hasTable('account_subscriptions')
            && ! Schema::hasColumn('account_subscriptions', 'espaco_extra_pacotes')) {
            Schema::table('account_subscriptions', function (Blueprint $table) {
                $table->integer('espaco_extra_pacotes')->default(0)->after('assentos_extras');
            });
        }

        // Coluna do add-on de OAB extra (idempotente, 2026-10-08): mesmo motivo da de espaço.
        if (Schema::hasTable('account_subscriptions')
            && ! Schema::hasColumn('account_subscriptions', 'oabs_extras')) {
            Schema::table('account_subscriptions', function (Blueprint $table) {
                $table->integer('oabs_extras')->default(0)->after('espaco_extra_pacotes');
            });
        }

        // Assinatura recorrente pelo Asaas (idempotente, 2026-10-15): boleto/Pix/cartão.
        if (Schema::hasTable('account_subscriptions')
            && ! Schema::hasColumn('account_subscriptions', 'asaas_subscription_id')) {
            Schema::table('account_subscriptions', function (Blueprint $table) {
                $table->string('asaas_subscription_id')->nullable()->unique()->after('mp_preapproval_id');
            });
        }

        // Cancelamento no fim do período (idempotente, 2026-10-16; em prod foi ALTER manual).
        if (Schema::hasTable('account_subscriptions')
            && ! Schema::hasColumn('account_subscriptions', 'cancela_em')) {
            Schema::table('account_subscriptions', function (Blueprint $table) {
                $table->timestamp('cancela_em')->nullable()->after('renova_em');
            });
        }

        // À la carte (backward-compat, idempotente): coluna `fontes` + plano_id nullable em bancos
        // onde a tabela já existia. A escada legada (plano_id set, fontes null) segue intacta.
        if (Schema::hasTable('monitoramento_assinaturas')
            && ! Schema::hasColumn('monitoramento_assinaturas', 'fontes')) {
            Schema::table('monitoramento_assinaturas', function (Blueprint $table) {
                $table->jsonb('fontes')->nullable()->after('plano_id');
            });
        }
        if (Schema::hasTable('monitoramento_assinaturas')) {
            DB::statement('ALTER TABLE monitoramento_assinaturas ALTER COLUMN plano_id DROP NOT NULL');
        }
        if (Schema::hasTable('monitoramento_consultas')) {
            DB::statement('ALTER TABLE monitoramento_consultas ALTER COLUMN plano_id DROP NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_subscriptions');
        Schema::dropIfExists('monitoramento_assinaturas');
    }
};
