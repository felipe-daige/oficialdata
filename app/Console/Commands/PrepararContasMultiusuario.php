<?php

namespace App\Console\Commands;

use App\Models\AccountMember;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Instala de forma idempotente a estrutura multiusuário em bancos já existentes.
 *
 * A regra do projeto impede novas migrations; ambientes novos recebem as tabelas pela
 * migration inicial editada e ambientes já migrados executam este comando uma vez no deploy.
 */
class PrepararContasMultiusuario extends Command
{
    protected $signature = 'accounts:instalar';

    protected $description = 'Cria a estrutura multiusuário e vincula usuários existentes como donos de suas contas';

    public function handle(AccountService $accounts): int
    {
        $this->createSchema();

        $provisionados = 0;
        // Titular já anonimizado pela LGPD fica de fora: provisionar aqui criaria uma conta
        // NOVA com o excluído como DONO — a mesma ressurreição que o ResolveAccountContext
        // barra no request, entrando pela porta do provisionamento em massa.
        User::query()->whereNull('anonimizado_em')->orderBy('id')
            ->eachById(function (User $user) use ($accounts, &$provisionados) {
                $accounts->ensureForOwner($user);
                $provisionados++;
            });

        $this->info("Estrutura multiusuário pronta; {$provisionados} login(s) verificado(s).");

        $this->backfillModulos();

        return self::SUCCESS;
    }

    /**
     * Grava explicitamente os módulos que faltam no jsonb `permissoes`.
     *
     * `AccountMember::permits()` trata chave ausente como o preset do papel — é o que impede
     * um módulo novo de revogar acesso em silêncio no intervalo entre o deploy e este comando.
     * Mas permissão implícita não aparece na tela de Equipe nem na trilha: o gestor não vê o
     * que o membro ganhou. Aqui a decisão vira dado, auditável e editável.
     *
     * O valor gravado é o do preset, que preserva o comportamento ANTERIOR ao gate — as rotas
     * de `processos` não tinham módulo nenhum, então todo membro já as alcançava. Isto não
     * amplia acesso; torna visível o que já valia. Membros restritos aparecem no aviso final
     * porque só quem administra a conta sabe se DIREITO deveria ficar ligado para eles.
     */
    private function backfillModulos(): void
    {
        if (! Schema::hasTable('account_members')) {
            return;
        }

        $ajustados = 0;
        $paraRevisar = [];

        AccountMember::query()->orderBy('id')->eachById(function (AccountMember $member) use (&$ajustados, &$paraRevisar) {
            $atuais = is_array($member->permissoes) ? $member->permissoes : [];
            $faltando = array_diff(AccountMember::MODULOS, array_keys($atuais));

            if ($faltando === [] || $member->isAdmin()) {
                return;
            }

            $preset = AccountMember::permissoesPadrao($member->papel);
            $novas = $atuais;
            foreach ($faltando as $modulo) {
                $novas[$modulo] = (bool) ($preset[$modulo] ?? false);
            }

            $member->forceFill(['permissoes' => $novas])->save();
            $ajustados++;

            // Só é "restrito à mão" quem DIVERGE do preset do próprio papel nas chaves que já
            // tinha. Testar `in_array(false, $atuais)` marcaria todo operador normal (o preset
            // dele já traz relatorios=false) — um aviso que dispara para todos vira ruído, e o
            // ponto desta lista é exatamente a conferência humana.
            $divergeDoPreset = false;
            foreach ($atuais as $modulo => $valor) {
                if (array_key_exists($modulo, $preset) && (bool) $valor !== (bool) $preset[$modulo]) {
                    $divergeDoPreset = true;
                    break;
                }
            }

            $ganhou = array_keys(array_filter(array_intersect_key($novas, array_flip($faltando))));
            if ($ganhou !== [] && $divergeDoPreset) {
                $paraRevisar[] = "#{$member->id} ({$member->papel}) ganhou: ".implode(', ', $ganhou);
            }
        });

        if ($ajustados === 0) {
            $this->info('Permissões de módulo já estavam completas.');

            return;
        }

        $this->info("{$ajustados} membership(s) com módulos novos gravados a partir do preset do papel.");

        if ($paraRevisar !== []) {
            $this->warn('Revise na tela de Equipe — estes acessos eram restritos à mão:');
            foreach ($paraRevisar as $linha) {
                $this->line("  {$linha}");
            }
        }
    }

    private function createSchema(): void
    {
        if (! Schema::hasTable('accounts')) {
            Schema::create('accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('owner_user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('nome');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('account_members')) {
            Schema::create('account_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('papel')->default('leitura');
                $table->jsonb('permissoes')->nullable();
                $table->foreignId('convidado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('entrou_em')->nullable();
                $table->timestamps();
                $table->index(['account_id', 'papel']);
            });
        }

        if (! Schema::hasTable('account_invitations')) {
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
        }

        if (! Schema::hasTable('account_activity_logs')) {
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
            });
        }

        if (Schema::hasTable('subscription_plans')
            && ! Schema::hasColumn('subscription_plans', 'preco_assento_extra_centavos')) {
            Schema::table('subscription_plans', function (Blueprint $table) {
                $table->integer('preco_assento_extra_centavos')->default(0);
            });
        }
    }
}
