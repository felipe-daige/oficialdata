<?php

namespace App\Console\Commands;

use App\Models\AccountInvitation;
use App\Models\AccountMember;
use App\Models\Cliente;
use App\Models\User;
use App\Services\Accounts\AccountService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * LGPD fase 2.2/2.3 — processa os pedidos de exclusão de conta (`deletion_requested_at`).
 *
 * Anonimiza a PII do TITULAR (nome/e-mail/telefone/CNPJ/empresa…), a PII da sua EMPRESA
 * PRÓPRIA (o cliente `is_empresa_propria` — é a própria pessoa jurídica do titular) e
 * desabilita o login. PRESERVA a carteira fiscal ADMINISTRADA (demais `clientes`,
 * participantes, SPED/XML) — dado de terceiros com retenção legal.
 *
 * Fase 2.3: pode rodar agendado em DRY-RUN (só lista/loga, sem mutar) — o scheduler NÃO
 * passa `--force`. A anonimização de fato continua manual (`--force`) de propósito, por
 * ser irreversível em produção. `--apos-dias=N` ignora pedidos mais novos que N dias.
 */
class ProcessarExclusoesLgpd extends Command
{
    protected $signature = 'lgpd:processar-exclusoes
        {--force : Executa a anonimização de fato (sem isto, apenas lista — dry-run)}
        {--apos-dias=0 : Só processa pedidos com pelo menos N dias (carência)}';

    protected $description = 'Anonimiza a PII de titulares que pediram exclusão, preservando dados fiscais (LGPD).';

    public function handle(): int
    {
        $aposDias = max(0, (int) $this->option('apos-dias'));
        $force = (bool) $this->option('force');
        $limite = now()->subDays($aposDias);

        $pendentes = User::whereNotNull('deletion_requested_at')
            ->whereNull('anonimizado_em')
            ->where('deletion_requested_at', '<=', $limite)
            ->orderBy('deletion_requested_at')
            ->get();

        if ($pendentes->isEmpty()) {
            $this->info('Nenhum pedido de exclusão elegível para processamento.');

            return self::SUCCESS;
        }

        // A coluna de situação importa no DRY-RUN, que é o modo do scheduler (fase 2.3): sem
        // ela o operador lê a lista e assume que TODOS serão processados no próximo --force.
        $this->table(
            ['ID', 'E-mail', 'Pedido em', 'Situação'],
            $pendentes->map(fn (User $u) => [
                $u->id,
                $u->email,
                optional($u->deletion_requested_at)->format('d/m/Y'),
                $this->impedimentoDeConta($u) ?? 'pronto para anonimizar',
            ])->all()
        );

        if (! $force) {
            $this->warn("DRY-RUN: {$pendentes->count()} titular(es) seriam anonimizados. Nada foi alterado.");
            $this->line('Use --force para executar a anonimização.');

            return self::SUCCESS;
        }

        $anonimizados = 0;
        $bloqueados = 0;
        foreach ($pendentes as $user) {
            $impedimento = $this->impedimentoDeConta($user);
            if ($impedimento !== null) {
                $bloqueados++;
                $this->warn("Pulado #{$user->id} ({$user->email}): {$impedimento}");
                Log::warning('lgpd.exclusao.bloqueada_conta_ativa', [
                    'user_id' => $user->id,
                    'motivo' => $impedimento,
                ]);

                continue;
            }

            $this->anonimizar($user);
            $anonimizados++;
            Log::info('lgpd.exclusao.anonimizada', ['user_id' => $user->id]);
        }

        $this->info("{$anonimizados} titular(es) anonimizado(s). Dados fiscais preservados.");

        if ($bloqueados > 0) {
            $this->warn("{$bloqueados} pedido(s) aguardando resolução da conta (transferir posse ou remover membros).");
        }

        return self::SUCCESS;
    }

    /**
     * Dono de conta com OUTRAS pessoas dentro não pode ser anonimizado em silêncio.
     *
     * O que aconteceria: os membros continuam logando normalmente (o `ResolveAccountContext`
     * só derruba acesso quando o dono está `bloqueado_em`, e anonimizar não bloqueia), a
     * assinatura segue cobrando e NINGUÉM alcança cobrança — essas rotas são exclusivas do
     * dono, cujo login virou senha aleatória. Conta órfã e viva ao mesmo tempo.
     *
     * O direito do titular não é negado: o PEDIDO fica registrado e a anonimização acontece
     * assim que a posse for transferida ou os membros saírem. Decisão é humana, de propósito.
     */
    private function impedimentoDeConta(User $user): ?string
    {
        $membership = AccountMember::where('user_id', $user->id)->first();

        if ($membership === null || ! $membership->isOwner()) {
            return null;
        }

        $outros = AccountMember::where('account_id', $membership->account_id)
            ->where('user_id', '!=', $user->id)
            ->count();

        if ($outros === 0) {
            return null;
        }

        return "dono de conta com {$outros} outro(s) membro(s) — transfira a posse ou remova os membros antes";
    }

    private function anonimizar(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill([
                'name' => 'Titular',
                'sobrenome' => 'anonimizado',
                'email' => 'anon-'.$user->id.'@anonimizado.invalid',
                'telefone' => '', // coluna NOT NULL — placeholder vazio em vez de null
                'empresa' => null,
                'cargo' => null,
                'cnpj' => null,
                // CPF do responsável: dado pessoal direto, e ficava de fora desta lista — a conta
                // anonimizada continuava carregando o CPF do solicitante das certidões.
                'cpf' => null,
                // Inscrição na OAB identifica a pessoa tanto quanto o CPF; UTM/referrer pode
                // carregar querystring com dado dela.
                'oab_numero' => null,
                'oab_uf' => null,
                'origem_utm' => null,
                'faturamento_anual' => null,
                'persona_outro' => null,
                'desafio_principal' => null,
                'marketing_opt_in' => false,
                'password' => Str::random(48), // cast 'hashed' rehasha; login fica impossível
                'remember_token' => null,
                'anonimizado_em' => now(),
            ])->save();

            app(\App\Services\Analista\LimpezaLgpdAnalista::class)->anonimizar($user);
            $this->anonimizarEmpresaPropria($user);
            $this->liberarAssento($user);
            $this->revogarConvitesDaContaEncerrada($user);
            $this->encerrarSessoes($user);
        });
    }

    /**
     * Reescrever a senha NÃO derruba sessão: o cookie continua válido (não há
     * `AuthenticateSession` no stack). Com o membership já apagado, a próxima requisição
     * de uma aba aberta cairia no `ensureForOwner` do `ResolveAccountContext` e criaria uma
     * conta NOVA com o excluído como dono. O middleware trava por `anonimizado_em`; aqui
     * fechamos a porta antes, apagando as sessões persistidas.
     */
    private function encerrarSessoes(User $user): void
    {
        $tabela = config('session.table', 'sessions');

        // Sem gate por `session.driver`: a limpeza depende da TABELA existir, não do driver
        // configurado agora. Gatear pelo driver fazia isto virar no-op silencioso — e o modo
        // em que ele estiver desligado é justamente onde ninguém perceberia a sessão viva.
        // Trocar de driver não deve deixar sessão órfã de titular excluído para trás.
        if (! Schema::hasTable($tabela)) {
            return;
        }

        DB::table($tabela)->where('user_id', $user->id)->delete();
    }

    /**
     * Dono anonimizado (necessariamente sem membros — `impedimentoDeConta` barra o resto) ainda
     * podia ter CONVITES pendentes. Aceitar um deles depois criaria um membership numa conta
     * cujo dono não existe mais: exatamente a conta órfã que o impedimento evita, só que com
     * atraso e disparada por um link antigo de e-mail. O token vira inválido junto.
     */
    private function revogarConvitesDaContaEncerrada(User $user): void
    {
        $membership = AccountMember::where('user_id', $user->id)->first();

        if ($membership === null || ! $membership->isOwner()) {
            return;
        }

        AccountInvitation::where('account_id', $membership->account_id)
            ->whereNull('aceito_em')
            ->whereNull('revogado_em')
            ->update(['revogado_em' => now()]);
    }

    /**
     * Colaborador anonimizado precisa SAIR da conta.
     *
     * Sem isso a `account_members` sobrevive com um login impossível (senha aleatória) e o
     * assento fica ocupado para sempre: a conta não consegue convidar o substituto
     * ("A conta não possui mais assentos disponíveis") por causa de alguém que já foi embora.
     * Chega aqui só quem passou pelo `impedimentoDeConta()`, então nunca é o dono de uma
     * conta com equipe. Os dados fiscais não são tocados — pertencem ao dono, não ao membro.
     */
    private function liberarAssento(User $user): void
    {
        $membership = AccountMember::where('user_id', $user->id)->first();

        if ($membership === null || $membership->isOwner()) {
            return;
        }

        $account = $membership->account;
        $membership->delete();

        if ($account !== null) {
            app(AccountService::class)->log($account, null, 'membro_anonimizado_lgpd', null, [
                'user_id' => $user->id,
            ]);
        }
    }

    /**
     * Fase 2.3 — anonimiza a PII da empresa própria do titular (o cliente `is_empresa_propria`).
     * Só os campos identificadores/contato/endereço; mantém os fiscais-estatísticos (uf,
     * município, porte, CNAE, regime, situação) que não identificam pessoa. A carteira
     * ADMINISTRADA (demais clientes) é deliberadamente preservada — retenção fiscal de terceiros.
     */
    private function anonimizarEmpresaPropria(User $user): void
    {
        Cliente::where('user_id', $user->id)
            ->empresaPropria()
            ->get()
            ->each(function (Cliente $cliente) {
                $cliente->forceFill([
                    // documento é NOT NULL + UNIQUE(user_id, documento) — placeholder por-id evita colisão.
                    'documento' => str_pad((string) $cliente->id, 14, '0', STR_PAD_LEFT),
                    'nome' => 'Empresa anonimizada',
                    'razao_social' => 'Empresa anonimizada',
                    'nome_fantasia' => null,
                    'telefone' => null,
                    'email' => null,
                    'inscricao_estadual' => null,
                    'endereco' => null,
                    'numero' => null,
                    'complemento' => null,
                    'bairro' => null,
                    'cep' => null,
                    'cnpj_matriz' => null,
                    'codigo_municipal' => null,
                    'suframa' => null,
                    'qsa' => null, // sócios (nomes/CPFs de PF) — PII de terceiros
                ])->save();
            });
    }
}
