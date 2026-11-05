<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->string('type', 30); // consulta_lote, sped_importacao, manual_add, purchase, refund
            $table->string('description')->nullable();
            $table->string('source_type')->nullable(); // morph type
            $table->unsignedBigInteger('source_id')->nullable(); // morph id
            // QUEM apertou o botão. `user_id` é o dono da conta (tenant key do saldo), então
            // sozinho ele não responde "quem gastou" numa conta com equipe. Nulo em consumo
            // de scheduler/job sem ator (varredura, renovação) — isso É a conta gastando.
            // Fonte única do consumo por membro: a cota de `account_members` soma daqui, sem
            // contador paralelo para divergir. Estorno herda o ator do débito de mesma origem.
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Quanto do `amount` é saldo PROMOCIONAL (trial, ajuste do admin, saldo do plano) e
            // não dinheiro que entrou pelo Mercado Pago. Mesmo sinal do `amount`. É o que separa
            // receita de bônus na margem: consulta paga com trial não gera lucro nenhum.
            // `saldo_promocional_apos` é o espelho de `balance_after` para essa fatia.
            // Regra em `App\Support\Financeiro\RateioPromocional`; histórico por
            // `saldo:ratear-promocional`. Nulo = linha anterior ao rateio.
            $table->decimal('valor_promocional', 12, 2)->nullable();
            $table->decimal('saldo_promocional_apos', 12, 2)->nullable();
            // Quanto deste DÉBITO saiu do balde de crédito de campanha (positivo). Só é gravado
            // quando > 0, então a coluna nunca é tocada por débito de quem não tem campanha. É o
            // que permite ao estorno devolver a fatia ao balde certo, no relógio certo.
            $table->decimal('valor_campanha', 12, 2)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['actor_user_id', 'created_at']);
        });

        // Pagamentos via Mercado Pago (Fase 1 — fundação de pagamentos + pacote avulso).
        // Guarda de idempotência de schema: nunca recriar se já existe em prod.
        if (! Schema::hasTable('mercado_pago_payments')) {
            Schema::create('mercado_pago_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('tipo', 20)->default('avulso'); // avulso | subscription
                // ⚠️ Nome legado: desde 2026-10-15 a tabela guarda o Asaas também. `gateway` diz de
                // quem é a linha, e `mp_payment_id` passa a ser o id NO GATEWAY (pay_… no Asaas).
                $table->string('gateway', 20)->default('mercadopago'); // mercadopago | asaas
                $table->foreignId('account_subscription_id')->nullable()->constrained('account_subscriptions')->nullOnDelete();
                $table->string('pacote'); // slug do catálogo (business, enterprise, custom)
                $table->string('mp_payment_id')->nullable()->unique(); // id do pagamento no MP
                $table->string('mp_preference_id')->nullable(); // id de preference (fluxos futuros)
                $table->string('status', 30)->default('pending'); // pending|approved|rejected|cancelled|refunded
                $table->string('status_detail')->nullable();
                $table->string('payment_method', 40)->nullable(); // pix, credit_card, ...
                $table->decimal('valor', 10, 2); // R$ cobrado (fonte: catálogo backend)
                $table->decimal('creditos', 12, 2); // saldo em R$ a liberar (fonte: catálogo backend)
                $table->string('idempotency_key')->unique(); // X-Idempotency-Key enviado ao MP
                $table->timestamp('credited_at')->nullable(); // quando os créditos foram liberados (guard)
                $table->jsonb('payload')->nullable(); // resposta/notificação bruta do MP
                $table->timestamps();

                $table->index(['user_id', 'status']);
            });
        }

        // Recarga automática por tempo (Fase 2): recompra recorrente de um pacote de
        // créditos via preapproval do Mercado Pago. Uma por usuário (unique user_id).
        // Gateway do pagamento (idempotente, 2026-10-15): o Asaas entra na mesma tabela para os
        // relatórios de receita, que só leem `mercado_pago_payments` aprovados.
        if (Schema::hasTable('mercado_pago_payments')
            && ! Schema::hasColumn('mercado_pago_payments', 'gateway')) {
            Schema::table('mercado_pago_payments', function (Blueprint $table) {
                $table->string('gateway', 20)->default('mercadopago')->after('tipo');
            });
        }

        if (! Schema::hasTable('recarga_automaticas')) {
            Schema::create('recarga_automaticas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->onDelete('cascade');
                $table->string('pacote');                 // slug do catálogo (business, volume, custom)
                $table->decimal('creditos', 12, 2);      // saldo em R$ liberado a cada cobrança (do catálogo)
                $table->decimal('valor', 10, 2);          // R$ por cobrança (do catálogo backend)
                $table->integer('frequencia_meses')->nullable()->default(1); // periodicidade (só gatilho=tempo)
                $table->string('status')->default('pendente');   // pendente|ativa|inadimplente|cancelada
                $table->string('mp_preapproval_id')->nullable()->unique(); // id do preapproval no MP (só tempo)
                $table->timestamp('ultima_cobranca_em')->nullable();
                // Auto top-up por saldo baixo: gatilho exclusivo via vault de cartão (MIT on-demand).
                $table->string('gatilho')->default('tempo');     // tempo | saldo
                $table->decimal('limite_creditos', 12, 2)->nullable(); // threshold em R$ (só gatilho=saldo)
                $table->string('mp_customer_id')->nullable();    // vault: customer MP (só saldo)
                $table->string('mp_card_id')->nullable();        // vault: cartão salvo (só saldo)
                // Identificação do cartão salvo para a tela (nunca o número): o que o MP devolve ao salvar.
                $table->string('cartao_bandeira', 40)->nullable(); // ex.: Visa, Master
                $table->string('cartao_final', 4)->nullable();     // últimos 4 dígitos
                $table->string('cartao_validade', 5)->nullable();  // MM/AA
                // Recarga por saldo no Asaas (2026-10-16): o cartão vem da 1ª recarga paga na fatura
                // (`creditCardToken`, preso ao customer). `gateway` diz quem cobra as seguintes.
                $table->string('gateway', 20)->default('mercadopago'); // mercadopago | asaas
                $table->string('asaas_customer_id')->nullable();
                $table->string('asaas_card_token')->nullable();
                $table->boolean('cobranca_em_andamento')->default(false); // guarda de cobrança em voo
                $table->timestamp('ultima_tentativa_em')->nullable();     // cooldown + teto diário
                $table->timestamps();
            });
        }

        // Colunas do Asaas na tabela que já existia (idempotente, 2026-10-16; em prod foi ALTER manual).
        if (Schema::hasTable('recarga_automaticas')
            && ! Schema::hasColumn('recarga_automaticas', 'asaas_card_token')) {
            Schema::table('recarga_automaticas', function (Blueprint $table) {
                $table->string('gateway', 20)->default('mercadopago');
                $table->string('asaas_customer_id')->nullable();
                $table->string('asaas_card_token')->nullable();
            });
        }

        // Cartão salvo único (2026-10-21): UM cartão ativo por usuário, registrado em qualquer
        // pagamento no cartão do Asaas e usado por recarga, depósito e assinatura. Nunca o número:
        // token cifrado (cast `encrypted`), bandeira e 4 finais. Ver docs/provedores/asaas/cartao-salvo.md.
        if (! Schema::hasTable('cartoes_salvos')) {
            Schema::create('cartoes_salvos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('gateway', 20)->default('asaas');
                $table->string('asaas_customer_id');
                $table->text('asaas_card_token');                 // cifrado pela APP_KEY
                $table->string('bandeira', 40)->nullable();
                $table->string('final', 4)->nullable();
                $table->string('status', 20)->default('ativo');   // ativo | inativo
                $table->string('origem', 20);                     // deposito | recarga | assinatura
                $table->string('motivo_inativacao', 40)->nullable(); // trocado | removido
                $table->timestamp('ativado_em')->nullable();
                $table->timestamp('inativado_em')->nullable();
                $table->string('ultimo_erro')->nullable();        // última recusa ao cobrar por ele
                $table->timestamp('ultimo_erro_em')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status']);
            });
            // Um ativo por usuário: a troca inativa o anterior na mesma transação.
            DB::statement("CREATE UNIQUE INDEX cartoes_salvos_um_ativo_por_usuario ON cartoes_salvos (user_id) WHERE status = 'ativo'");
        }

        if (Schema::hasTable('recarga_automaticas')
            && ! Schema::hasColumn('recarga_automaticas', 'cartao_salvo_id')) {
            Schema::table('recarga_automaticas', function (Blueprint $table) {
                $table->foreignId('cartao_salvo_id')->nullable()->constrained('cartoes_salvos')->nullOnDelete();
            });
        }

        // A assinatura nasce numa migration anterior; a coluna mora aqui porque depende de `cartoes_salvos`.
        if (Schema::hasTable('account_subscriptions')
            && ! Schema::hasColumn('account_subscriptions', 'cartao_salvo_id')) {
            Schema::table('account_subscriptions', function (Blueprint $table) {
                $table->foreignId('cartao_salvo_id')->nullable()->constrained('cartoes_salvos')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['account_subscriptions', 'recarga_automaticas'] as $tabela) {
            if (Schema::hasTable($tabela) && Schema::hasColumn($tabela, 'cartao_salvo_id')) {
                Schema::table($tabela, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('cartao_salvo_id');
                });
            }
        }
        Schema::dropIfExists('cartoes_salvos');
        Schema::dropIfExists('recarga_automaticas');
        Schema::dropIfExists('mercado_pago_payments');
        Schema::dropIfExists('credit_transactions');
    }
};
