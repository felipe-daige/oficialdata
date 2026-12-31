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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sobrenome');
            $table->string('telefone');
            // Verificação de celular por código no WhatsApp (docs/plataforma/verificacao-celular.md).
            // Zera quando `telefone` muda. `exige_celular_em` = exigência individual pelo admin
            // (piloto); `suspeita_*` = marca do admin que exige celular E e-mail confirmados.
            $table->timestamp('telefone_verificado_em')->nullable();
            $table->timestamp('exige_celular_em')->nullable();
            $table->timestamp('suspeita_em')->nullable();
            $table->string('suspeita_motivo', 500)->nullable();
            $table->unsignedBigInteger('suspeita_por')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('google_sub')->nullable()->unique();
            // Troca de e-mail no perfil: só vira `email` depois de confirmado no e-mail NOVO
            // (link assinado). Até lá o e-mail antigo continua válido pra login.
            $table->string('pending_email')->nullable();
            $table->string('password');
            // Concessão administrativa: só libera o app após o titular escolher outra senha.
            $table->boolean('password_change_required')->default(false);
            $table->rememberToken();
            $table->decimal('credits', 12, 2)->default(0);
            $table->string('empresa')->nullable();
            $table->string('cargo')->nullable();
            $table->string('cnpj', 18)->nullable();
            $table->string('faturamento_anual')->nullable();
            $table->string('desafio_principal')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->boolean('marketing_opt_in')->default(false);
            $table->timestamp('marketing_opt_in_at')->nullable();
            // LGPD fase 2: pedido de exclusão de conta (direito do titular). Flag, não hard-delete —
            // o processamento/anonimização respeita a retenção fiscal de SPED/XML.
            $table->timestamp('deletion_requested_at')->nullable();
            // LGPD fase 2.2: versão dos documentos legais aceitos (force re-aceite quando sobe).
            // Backfill p/ '1.0' nos usuários existentes — eles já aceitaram a única versão que existiu.
            $table->string('terms_version')->nullable();
            $table->string('privacy_version')->nullable();
            // LGPD fase 2.2: marca quando a PII do titular foi anonimizada (comando lgpd:processar-exclusoes).
            $table->timestamp('anonimizado_em')->nullable();
            // Operador OficialData (acesso ao painel admin §6.1). Ligado manualmente via SQL.
            $table->boolean('is_admin')->default(false);
            $table->boolean('trial_used')->default(false);
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('trial_expires_at')->nullable();
            $table->decimal('trial_credits_granted', 12, 2)->default(0);
            $table->decimal('trial_credits_remaining', 12, 2)->default(0);
            $table->decimal('trial_credits_expired', 12, 2)->default(0);
            $table->string('trial_source')->nullable();
            // Relógio do BÔNUS DE QUALIFICAÇÃO (docs/produtos/bonus-qualificacao.md). Usa o mesmo
            // balde `trial_credits_*`, mas NÃO o `trial_expires_at`: aquele liga o Corporativo via
            // `hasActiveTrial()`, e o bônus é só saldo — a conta continua Gratuita.
            $table->timestamp('bonus_expira_em')->nullable();
            // Balde de CRÉDITO DE CAMPANHA (analista de uso): dinheiro de cortesia com relógio e
            // balde PRÓPRIOS, separado do trial legado para a campanha ser medida sem mistura e
            // para conceder campanha nunca empurrar `bonus_expira_em`. Consumido antes do trial.
            $table->decimal('credito_campanha_restante', 10, 2)->default(0);
            $table->timestamp('credito_campanha_expira_em')->nullable();
            // Espelham `trial_credits_granted`/`_expired`: sem eles não há como calcular o espaço
            // de reposição de um estorno (concedido - restante - expirado).
            $table->decimal('credito_campanha_concedido', 10, 2)->default(0);
            $table->decimal('credito_campanha_expirado', 10, 2)->default(0);
            // Campanha RETIRADA por chargeback/reembolso de compra (o aparo de `estornarCompra`).
            // Nunca é crédito gasto nem expirado: "não pegou" e "o dinheiro nunca foi real" são
            // histórias diferentes e a campanha é medida separando-as.
            $table->decimal('credito_campanha_estornado', 10, 2)->default(0);
            $table->boolean('alertas_operacionais')->default(true);
            $table->boolean('alertas_monitoramento')->default(true);
            $table->boolean('resumo_periodico')->default(true);
            // Frequência de notificação (gerenciável em /app/configuracoes):
            // severidade mínima para e-mail imediato ('media' = alta+média, 'alta' = só alta)
            // e cadência do resumo periódico ('semanal' | 'mensal').
            $table->string('alertas_severidade_minima')->default('media');
            $table->string('resumo_frequencia')->default('semanal');
            // Cadência dos alertas de MONITORAMENTO PROCESSUAL ('imediato' | 'diario' |
            // 'semanal'). Não se confunde com `resumo_frequencia`, que é o resumo da CONTA:
            // aqui o que muda é quando a movimentação do processo chega, e o escritório que
            // acompanha 300 feitos não quer o mesmo ritmo de quem acompanha 3.
            // O aviso de VÉSPERA de prazo ignora esta preferência de propósito — ver
            // docs/verticais/advocacia/feats/digest-e-alertas.md.
            $table->string('alertas_monitoramento_cadencia', 10)->default('imediato');
            // Escada de aviso de VENCIMENTO DE CERTIDÃO, por usuário (gerenciável em
            // /app/perfil/configuracoes). Guarda as FAIXAS em CSV, não o nome do preset: o select
            // hoje oferece 4 escadas fechadas (config `certidoes.alerta_escadas_*`), e trocá-lo por
            // chips de faixa avulsa um dia vira mudança de view — sem migration nem traduzir enum
            // em produção.
            //
            // 🔴 NULL, e não um default gravado: NULL = "usa o default do produto"
            // (`config/certidoes.php`), que continua sendo a única alavanca para mudar o
            // comportamento de quem nunca mexeu na tela. Com `default('15,7,1')` na coluna, toda
            // linha nasceria com escolha explícita e ajustar o config não moveria mais ninguém.
            // Em `pos_vencimento` a distinção é semântica, não só de higiene: NULL é "default" e
            // string VAZIA é "não me lembre depois que vencer" — duas respostas diferentes.
            $table->string('alertas_certidao_antecedencia', 20)->nullable();
            $table->string('alertas_certidao_pos_vencimento', 20)->nullable();
            // Âncora do resumo SEMANAL do monitoramento, separada de `ultimo_resumo_em` porque
            // são dois e-mails com janelas próprias: compartilhar a marca faria um suprimir o
            // outro no dia em que os dois caem juntos.
            $table->timestamp('ultimo_resumo_monitoramento_em')->nullable();
            // Âncora do relatório periódico da VIGILÂNCIA ("vigiamos X, nada novo"). Terceira
            // âncora e não reuso das outras duas: são três e-mails com janelas próprias, e
            // compartilhar a marca faria um suprimir o outro no mês em que caem juntos.
            $table->timestamp('ultimo_relatorio_vigilancia_em')->nullable();
            // Âncora + guarda de idempotência do resumo: a janela do próximo resumo começa
            // onde o último terminou (janela fixa de 7/30 dias deixava buraco quando o
            // intervalo entre 1as segundas era 35 dias), e um 2º run no mesmo período não
            // reenvia.
            $table->timestamp('ultimo_resumo_em')->nullable();
            // Feed .ics da agenda de prazos. Token OPACO e aleatório (nunca derivado do id), usado
            // numa URL buscada SEM sessão pelo cliente de calendário.
            //
            // Guardado em claro, e não como hash, de propósito: o usuário precisa recuperar a URL
            // para assinar num segundo aparelho, e hash-at-rest tornaria isso impossível sem
            // rotacionar — o que quebraria a assinatura do primeiro. A troca é aceitável porque o
            // feed expõe um SUBCONJUNTO do que a mesma linha do banco já contém: quem lê esta
            // coluna num vazamento já leria `processos` direto. Diferente de `account_invitations`,
            // onde o token CONCEDE acesso de escrita a uma conta e por isso é hasheado.
            $table->string('agenda_token', 64)->nullable()->unique();
            $table->timestamp('agenda_token_em')->nullable();
            $table->jsonb('dashboard_prefs')->nullable();
            $table->timestamps();
        });

        // Conta/workspace multiusuário. Os dados fiscais continuam usando o user_id do
        // owner como tenant key; memberships preservam a identidade individual de quem atua.
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('nome');
            // Webhook de conclusão da API pública (2026-08-31). Só a URL e o segredo do HMAC vivem
            // aqui: o webhook é da CONTA, como o token, e não do usuário que o configurou.
            //
            // 🔴 O segredo é gravado em claro DE PROPÓSITO, ao contrário do token de API (que é
            // hash). Ele não autentica ninguém contra nós — é a chave com que NÓS assinamos o que
            // enviamos, e o cliente confere do lado dele. Um hash aqui tornaria impossível assinar.
            $table->string('webhook_url', 500)->nullable();
            $table->string('webhook_segredo', 80)->nullable();
            // Liberação MANUAL do acesso à API pública (2026-09-01). Nasce NULL em TODA conta:
            // plano pago é condição necessária, não suficiente.
            //
            // 🔴 O motivo é medido, não cautela genérica: só 3 das 16 fontes têm endpoint, o RPA
            // serializa por conta (`WithoutOverlapping("rpa:conta:{id}")`, ~72s/pedido) e o p95
            // publicado é "não medido". Assinar no cartão e sair chamando seria vender vazão e
            // prazo que ninguém verificou. Quem libera é operador, uma conta por vez, depois de
            // ver a fonte entregar de verdade — e a data aqui é a prova de quando isso ocorreu.
            $table->timestamp('api_liberada_em')->nullable();
            $table->foreignId('api_liberada_por')->nullable()->constrained('users')->nullOnDelete();
            // Pedido de liberação feito pelo CLIENTE (chat do assistente ou tela /app/apis, 2026-11-12).
            // Só registra a intenção e dispara o aviso ao admin; a liberação continua manual, em
            // `api_liberada_em`. Fora do `$fillable`: escreve só `App\Services\Api\PedidoAcessoApi`.
            $table->timestamp('api_pedida_em')->nullable();
            $table->foreignId('api_pedida_por')->nullable()->constrained('users')->nullOnDelete();
            // Fontes SENSÍVEIS liberadas para esta conta (2026-09-12). Mapa
            // `chave => ['em' => ISO8601, 'por' => user_id]`, um registro por fonte.
            //
            // 🔴 Não mora em `account_subscriptions.acordo_personalizado` de propósito. Aquele JSON
            // é ANULADO em todo plano que não seja `personalizado` (`AdminAcaoService::assinatura`),
            // então guardar a liberação ali obrigaria a trocar o plano do cliente para lhe dar
            // acesso a uma fonte — acesso viraria decisão comercial. Aqui é o mesmo lugar e a mesma
            // natureza de `api_liberada_em`: gate operacional da CONTA, escrito só pelo admin.
            //
            // Mapa (e não boolean) porque a liberação é POR FONTE: o cliente que assinou o termo
            // para a ficha de CPF não ganha junto a localização por telefone. Cada entrada carrega
            // quem liberou e quando, que é o que se mostra quando alguém pergunta.
            $table->jsonb('fontes_sensiveis_liberadas')->nullable();
            // Clara (assistente IA) liberada para esta conta ANTES da abertura geral (2026-11-18).
            // Lista de piloto: dono e membros da conta entram; o admin já entra na própria conta.
            // Mesma natureza de `api_liberada_em`: gate operacional, escrito só por
            // `AdminAcaoService::definirAcessoAssistente`, com motivo na trilha.
            $table->timestamp('assistente_liberado_em')->nullable();
            $table->foreignId('assistente_liberado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('account_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            // Primeiro release: um login pertence a uma única conta. A restrição pode virar
            // unique(account_id,user_id) quando houver seletor de workspace.
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('papel')->default('leitura'); // owner | admin | operador | leitura
            $table->jsonb('permissoes')->nullable();
            $table->foreignId('convidado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('entrou_em')->nullable();
            // Cota de gasto do membro sobre o caixa ÚNICO da conta (que continua sendo o do
            // dono — ver docs/plataforma/multiusuario.md). NULL = sem teto: o membro gasta o
            // caixa livre, que é o comportamento de sempre. Zero é teto de verdade (nada pode
            // ser gasto), por isso o "sem teto" precisa ser NULL e não 0.
            $table->decimal('cota_reais', 12, 2)->nullable();
            // Início do REGIME de cota, não a data da última mexida: o consumo é derivado
            // (soma do ledger a partir daqui), então mover este marco perdoaria gasto já
            // feito. Só é gravado quando a cota sai de NULL, e volta a NULL em "sem teto".
            $table->timestamp('cota_definida_em')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'papel']);
        });

        Schema::create('account_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('email');
            $table->string('papel')->default('leitura');
            $table->jsonb('permissoes')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('convidado_por')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expira_em');
            $table->timestamp('aceito_em')->nullable();
            $table->timestamp('revogado_em')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'email']);
            $table->index(['account_id', 'aceito_em', 'revogado_em']);
        });

        Schema::create('account_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('acao');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->jsonb('detalhes')->nullable();
            $table->string('ip', 64)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['account_id', 'created_at']);
            // A tela de Equipe filtra a trilha POR PESSOA ("o que o Fulano fez"), que é a
            // pergunta que o dono faz primeiro. Sem este índice, o filtro varre a conta
            // inteira — e esta tabela cresce por página vista, não por evento de equipe.
            $table->index(['account_id', 'actor_user_id', 'created_at']);
            $table->index(['account_id', 'acao', 'created_at']);
        });

        // Bônus de qualificação: 1 por conta. Respostas do formulário + triagem do admin.
        // Escritor único: App\Services\Comercial\BonusQualificacaoService.
        Schema::create('trial_qualificacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->unique()->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->jsonb('respostas');
            $table->string('status', 20)->default('respondido');
            $table->decimal('valor_formulario', 10, 2)->default(0);
            $table->decimal('valor_atendimento', 10, 2)->nullable();
            $table->foreignId('triado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('triado_em')->nullable();
            $table->timestamp('reuniao_em')->nullable(); // horário da conversa, confirmado pelo admin (UTC)
            $table->foreignId('concluido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('concluido_em')->nullable();
            $table->text('observacao_admin')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        $this->instalarColaboracao();

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('landing_leads', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('origem')->default('banner_contato');
            $table->string('user_agent', 500)->nullable();
            $table->ipAddress('ip')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
            $table->index('email');
        });

        // Pedido LGPD de quem aparece como sócio numa página pública de CNPJ (`/consulta/{cnpj}`).
        // Anônimo por natureza — quem pede não tem conta —, por isso mora ao lado de `landing_leads`.
        // `aceita` esconde o sócio da página e dos exports; `nome_canonico` é a chave do corte.
        Schema::create('consulta_publica_remocoes', function (Blueprint $table) {
            $table->id();
            $table->string('cnpj', 14);
            $table->string('nome_socio');
            $table->string('nome_canonico');
            $table->string('solicitante_nome');
            $table->string('solicitante_email');
            $table->string('relacao', 20);
            $table->text('mensagem')->nullable();
            $table->string('status', 20)->default('pendente');
            $table->text('resposta')->nullable();
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decidido_em')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamps();
            $table->index(['cnpj', 'status']);
            $table->index('status');
        });
    }

    /** Schema aditivo para instalações existentes; não reexecutar up() em produção. */
    public function instalarColaboracao(): void
    {
        if (! Schema::hasTable('colaboracao_assuntos')) {
            Schema::create('colaboracao_assuntos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
                $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->string('tipo', 20); // conversa ou tarefa
                $table->string('titulo', 200);
                $table->text('descricao')->nullable();
                $table->string('origem_tipo', 30)->nullable();
                $table->unsignedBigInteger('origem_id')->nullable();
                $table->string('origem_modulo', 30)->nullable();
                $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
                $table->date('prazo')->nullable();
                $table->string('prioridade', 20)->default('normal');
                $table->string('status', 20)->default('pendente');
                $table->timestamp('concluido_em')->nullable();
                $table->timestamps();
                $table->index(['account_id', 'tipo', 'status']);
                $table->index(['account_id', 'origem_tipo', 'origem_id']);
                $table->index(['account_id', 'responsavel_id', 'prazo']);
            });
        }
        if (! Schema::hasColumn('colaboracao_assuntos', 'chat_chave')) {
            Schema::table('colaboracao_assuntos', function (Blueprint $table) {
                $table->string('chat_chave', 100)->nullable();
                $table->foreignId('chat_destinatario_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unique(['account_id', 'chat_chave']);
            });
        }
        if (! Schema::hasTable('colaboracao_registros')) {
            Schema::create('colaboracao_registros', function (Blueprint $table) {
                $table->id();
                $table->foreignId('assunto_id')->constrained('colaboracao_assuntos')->cascadeOnDelete();
                $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('tipo', 30);
                $table->text('texto');
                $table->jsonb('dados')->nullable();
                $table->timestamps();
                $table->index(['assunto_id', 'id']);
            });
        }
        if (! Schema::hasTable('colaboracao_avisos')) {
            Schema::create('colaboracao_avisos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('assunto_id')->constrained('colaboracao_assuntos')->cascadeOnDelete();
                $table->foreignId('registro_id')->constrained('colaboracao_registros')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('lido_em')->nullable();
                $table->timestamps();
                $table->unique(['registro_id', 'user_id']);
                $table->index(['user_id', 'lido_em']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consulta_publica_remocoes');
        Schema::dropIfExists('landing_leads');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('trial_qualificacoes');
        Schema::dropIfExists('account_activity_logs');
        Schema::dropIfExists('account_invitations');
        Schema::dropIfExists('account_members');
        Schema::dropIfExists('colaboracao_avisos');
        Schema::dropIfExists('colaboracao_registros');
        Schema::dropIfExists('colaboracao_assuntos');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('users');
    }
};
