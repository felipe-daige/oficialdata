<?php

namespace App\Services\Admin;

use App\Models\Account;
use App\Models\AccountSubscription;
use App\Models\AdminActionLog;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SaldoService;
use App\Support\VinculoAssento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminAcaoService
{
    public const STATUS_ASSINATURA = [
        AccountSubscription::STATUS_PENDENTE,
        AccountSubscription::STATUS_ATIVA,
        AccountSubscription::STATUS_INADIMPLENTE,
        AccountSubscription::STATUS_CANCELADA,
    ];

    public function __construct(private SaldoService $credit) {}

    public function registrar(User $admin, ?User $alvo, string $acao, string $motivo, array $detalhe = []): AdminActionLog
    {
        return AdminActionLog::create([
            'admin_user_id' => $admin->id,
            'target_user_id' => $alvo?->id,
            'acao' => $acao,
            'motivo' => $motivo,
            'detalhe' => $detalhe ?: null,
            'ip' => request()->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * Liga/desliga o perfil de MARKETING (`users.perfil`).
     *
     * 🔴 Recusa promover quem é admin: o painel de marketing é um recorte pequeno do que o admin
     * já vê, e guardar os dois no mesmo usuário criaria a pergunta sem resposta de "com que chapéu
     * ele entra". Tire o admin primeiro — é uma decisão consciente, não um efeito colateral.
     *
     * O perfil não é assunto de conta: quem trabalha aqui continua tendo a própria conta de
     * cliente, com saldo e consultas, e nada disso muda ao virar marketing.
     */
    public function definirMarketing(User $admin, User $alvo, bool $tornarMarketing, string $motivo): AdminActionLog
    {
        if ($tornarMarketing && $alvo->is_admin) {
            throw new \InvalidArgumentException('Remova a permissão de admin antes de definir o perfil de marketing.');
        }

        return DB::transaction(function () use ($admin, $alvo, $tornarMarketing, $motivo) {
            $alvo->forceFill([
                'perfil' => $tornarMarketing ? User::PERFIL_MARKETING : User::PERFIL_CLIENTE,
            ])->save();

            return $this->registrar($admin, $alvo, $tornarMarketing ? 'promover_marketing' : 'rebaixar_marketing', $motivo);
        });
    }

    /**
     * Liga/desliga o acesso à API pública da conta cujo DONO é `$alvo`.
     *
     * 🔴 A liberação é da CONTA, não da pessoa: o token pertence à `Account` (§1.1 do padrão da
     * API), então liberar um membro que não é dono não significaria nada. Alvo sem conta própria
     * é recusa explícita — silenciar aqui daria "liberado" na tela e 403 na porta.
     *
     * Desligar NÃO apaga token: a credencial do cliente fica dormente e volta a valer quando a
     * conta for liberada de novo. Apagar segredo de cliente por decisão operacional nossa é o
     * tipo de coisa que ninguém consegue desfazer.
     */
    public function definirAcessoApi(User $admin, User $alvo, bool $liberar, string $motivo): AdminActionLog
    {
        $conta = $alvo->ownedAccount()->first();

        if (! $conta instanceof Account) {
            throw new \InvalidArgumentException('Este usuário não é dono de uma conta — o acesso à API é da conta, não da pessoa.');
        }

        return DB::transaction(function () use ($admin, $alvo, $conta, $liberar, $motivo) {
            $conta->forceFill([
                'api_liberada_em' => $liberar ? now() : null,
                'api_liberada_por' => $liberar ? $admin->id : null,
            ])->save();

            return $this->registrar(
                $admin,
                $alvo,
                $liberar ? 'liberar_api' : 'revogar_acesso_api',
                $motivo,
                ['account_id' => $conta->id],
            );
        });
    }

    /**
     * Libera ou retira a Clara (assistente IA) para esta conta antes da abertura geral. O gate que
     * lê a coluna é `AcessoAssistente::permitidoPara`; dono e membros da conta entram.
     */
    public function definirAcessoAssistente(User $admin, User $alvo, bool $liberar, string $motivo): AdminActionLog
    {
        $conta = $alvo->ownedAccount()->first();

        if (! $conta instanceof Account) {
            throw new \InvalidArgumentException('Este usuário não é dono de uma conta — a Clara é liberada para a conta, não para a pessoa.');
        }

        return DB::transaction(function () use ($admin, $alvo, $conta, $liberar, $motivo) {
            $conta->forceFill([
                'assistente_liberado_em' => $liberar ? now() : null,
                'assistente_liberado_por' => $liberar ? $admin->id : null,
            ])->save();

            return $this->registrar($admin, $alvo, $liberar ? 'liberar_assistente' : 'revogar_assistente', $motivo,
                ['account_id' => $conta->id]);
        });
    }

    /**
     * As fontes SENSÍVEIS que esta conta pode consultar — lista inteira, não delta.
     *
     * 🔴 Escreve em `accounts`, nunca em `account_subscriptions.acordo_personalizado`: aquele JSON
     * é anulado em todo plano que não seja `personalizado` (ver `assinatura()` acima), então
     * guardar a liberação lá obrigaria a trocar o plano do cliente para lhe dar acesso a uma fonte.
     * Acesso não é decisão comercial. Gate lido por `App\Support\FonteSensivel`.
     *
     * A lista chega COMPLETA de propósito: o formulário mostra as caixas marcadas, e o que ele
     * envia é o estado final. Fonte que sai da lista é revogada no mesmo ato — um caminho só para
     * conceder e retirar, com o mesmo motivo obrigatório na trilha.
     *
     * ⚠️ A data de `em` é PRESERVADA quando a fonte já estava liberada. Reescrever o mapa inteiro a
     * cada salvamento apagaria a data original, que é justamente o registro de quando aquela conta
     * foi habilitada — a prova que se mostra quando alguém pergunta desde quando.
     *
     * @param  list<string>  $chaves
     */
    public function definirFontesSensiveis(User $admin, User $alvo, array $chaves, string $motivo): AdminActionLog
    {
        $conta = $alvo->ownedAccount()->first();

        if (! $conta instanceof Account) {
            throw new \InvalidArgumentException('Este usuário não é dono de uma conta — a liberação é da conta, não da pessoa.');
        }

        $chaves = array_values(array_unique(array_filter(array_map('strval', $chaves))));

        foreach ($chaves as $chave) {
            if (! \App\Support\FonteSensivel::exigeLiberacao($chave)) {
                throw new \InvalidArgumentException("A fonte {$chave} não é sensível — nada a liberar.");
            }
        }

        return DB::transaction(function () use ($admin, $alvo, $conta, $chaves, $motivo) {
            $antes = (array) ($conta->fontes_sensiveis_liberadas ?? []);
            $depois = [];

            foreach ($chaves as $chave) {
                $depois[$chave] = $antes[$chave] ?? ['em' => now()->toIso8601String(), 'por' => $admin->id];
            }

            $conta->forceFill(['fontes_sensiveis_liberadas' => $depois])->save();

            return $this->registrar($admin, $alvo, 'fontes_sensiveis_definir', $motivo, [
                'account_id' => $conta->id,
                'antes' => array_keys($antes),
                'depois' => array_keys($depois),
            ]);
        });
    }

    public function bloquear(User $admin, User $alvo, string $motivo): AdminActionLog
    {
        $this->proibirAutoAlvo($admin, $alvo, 'bloquear a própria conta');

        return DB::transaction(function () use ($admin, $alvo, $motivo) {
            $alvo->forceFill(['bloqueado_em' => now()])->save();

            return $this->registrar($admin, $alvo, 'bloquear', $motivo);
        });
    }

    public function desbloquear(User $admin, User $alvo, string $motivo): AdminActionLog
    {
        return DB::transaction(function () use ($admin, $alvo, $motivo) {
            $alvo->forceFill(['bloqueado_em' => null])->save();

            return $this->registrar($admin, $alvo, 'desbloquear', $motivo);
        });
    }

    /**
     * Exigência individual de celular confirmado (docs/plataforma/verificacao-celular.md). Sem
     * proibição de auto-alvo de propósito: o piloto é o admin exigir da própria conta.
     */
    public function definirExigeCelular(User $admin, User $alvo, bool $exigir, string $motivo): AdminActionLog
    {
        return DB::transaction(function () use ($admin, $alvo, $exigir, $motivo) {
            $alvo->forceFill(['exige_celular_em' => $exigir ? now() : null])->save();

            return $this->registrar($admin, $alvo, $exigir ? 'celular_exigir' : 'celular_dispensar', $motivo);
        });
    }

    /** Marca de conta suspeita: exige celular E e-mail confirmados antes de usar o app. */
    public function definirSuspeita(User $admin, User $alvo, bool $suspeita, string $motivo): AdminActionLog
    {
        $this->proibirAutoAlvo($admin, $alvo, 'marcar a própria conta como suspeita');

        return DB::transaction(function () use ($admin, $alvo, $suspeita, $motivo) {
            $alvo->forceFill($suspeita
                ? ['suspeita_em' => now(), 'suspeita_motivo' => $motivo, 'suspeita_por' => $admin->id]
                : ['suspeita_em' => null, 'suspeita_motivo' => null, 'suspeita_por' => null])->save();

            return $this->registrar($admin, $alvo, $suspeita ? 'suspeita_marcar' : 'suspeita_remover', $motivo);
        });
    }

    /** Saída para quem não recebe WhatsApp: o admin confirma o número por outro meio. */
    public function confirmarCelularManual(User $admin, User $alvo, string $motivo): AdminActionLog
    {
        return DB::transaction(function () use ($admin, $alvo, $motivo) {
            $alvo->forceFill(['telefone_verificado_em' => now()])->save();

            return $this->registrar($admin, $alvo, 'celular_confirmar_manual', $motivo, ['telefone' => $alvo->telefone]);
        });
    }

    public function definirAdmin(User $admin, User $alvo, bool $tornarAdmin, string $motivo): AdminActionLog
    {
        if (! $tornarAdmin) {
            $this->proibirAutoAlvo($admin, $alvo, 'rebaixar a própria conta');
        }

        return DB::transaction(function () use ($admin, $alvo, $tornarAdmin, $motivo) {
            $alvo->forceFill(['is_admin' => $tornarAdmin])->save();

            return $this->registrar($admin, $alvo, $tornarAdmin ? 'promover_admin' : 'rebaixar_admin', $motivo);
        });
    }

    public function creditar(User $admin, User $alvo, float $valor, string $motivo): AdminActionLog
    {
        $valor = round($valor, 2);

        if ($valor == 0.0) {
            throw new \InvalidArgumentException('Valor do ajuste não pode ser zero.');
        }

        $this->proibirAjusteEmAssento($alvo);

        return DB::transaction(function () use ($admin, $alvo, $valor, $motivo) {
            $saldoAntes = (float) $alvo->fresh()->credits;
            $desc = "[admin {$admin->id}] {$motivo}";

            if ($valor > 0) {
                $this->credit->add($alvo, $valor, 'manual_add', $desc);
                $acao = 'creditar';
            } else {
                $ok = $this->credit->deduct($alvo, abs($valor), 'manual_ajuste', $desc);
                if (! $ok) {
                    throw new \RuntimeException('Saldo insuficiente para o débito.');
                }
                $acao = 'debitar';
            }

            $saldoDepois = (float) $alvo->fresh()->credits;

            return $this->registrar($admin, $alvo, $acao, $motivo, [
                'valor' => $valor,
                'saldo_antes' => $saldoAntes,
                'saldo_depois' => $saldoDepois,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function criarUsuario(User $admin, array $dados, string $motivo): User
    {
        return DB::transaction(function () use ($admin, $dados, $motivo) {
            $marketing = (bool) ($dados['marketing_opt_in'] ?? false);
            $bloqueado = (bool) ($dados['bloqueado'] ?? false);
            $emailVerificado = (bool) ($dados['email_verified'] ?? false);

            $usuario = User::create([
                'name' => trim((string) $dados['name']),
                'sobrenome' => trim((string) $dados['sobrenome']),
                'telefone' => $this->normalizarTelefone($dados['telefone'] ?? ''),
                'email' => Str::lower(trim((string) $dados['email'])),
                'password' => (string) $dados['password'],
                'credits' => (float) ($dados['credits'] ?? 0),
                'empresa' => $this->nullSeVazio($dados['empresa'] ?? null),
                'cargo' => $this->nullSeVazio($dados['cargo'] ?? null),
                'cnpj' => $this->nullSeVazio($dados['cnpj'] ?? null),
                'faturamento_anual' => $this->nullSeVazio($dados['faturamento_anual'] ?? null),
                'volume_consultas_mes' => $this->nullSeVazio($dados['volume_consultas_mes'] ?? null),
                'desafio_principal' => $this->nullSeVazio($dados['desafio_principal'] ?? null),
                'desafio_secundario' => $this->nullSeVazio($dados['desafio_secundario'] ?? null),
                'marketing_opt_in' => $marketing,
                'marketing_opt_in_at' => $marketing ? now() : null,
                'is_admin' => (bool) ($dados['is_admin'] ?? false),
                'bloqueado_em' => $bloqueado ? now() : null,
                // null força reaceite no primeiro acesso; admin nao aceita termos pelo titular.
                'terms_version' => null,
                'privacy_version' => null,
            ]);

            // email_verified_at fora do mass-assign (não é fillable): admin marca
            // explícito a partir do toggle validado. Ver docs/plataforma/emails/hardening.md F2.
            if ($emailVerificado) {
                $usuario->forceFill(['email_verified_at' => now()])->save();
            }

            $this->registrar($admin, $usuario, 'usuario_criar', $motivo, [
                'email' => $usuario->email,
                'is_admin' => (bool) $usuario->is_admin,
                'bloqueado' => $usuario->bloqueado_em !== null,
            ]);

            return $usuario;
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function atualizarUsuario(User $admin, User $alvo, array $dados, string $motivo): AdminActionLog
    {
        $tornarAdmin = (bool) ($dados['is_admin'] ?? false);
        $bloquear = (bool) ($dados['bloqueado'] ?? false);

        if (! $tornarAdmin && $alvo->is_admin) {
            $this->proibirAutoAlvo($admin, $alvo, 'rebaixar a própria conta');
        }

        if ($bloquear && $alvo->bloqueado_em === null) {
            $this->proibirAutoAlvo($admin, $alvo, 'bloquear a própria conta');
        }

        return DB::transaction(function () use ($admin, $alvo, $dados, $motivo, $tornarAdmin, $bloquear) {
            $camposAuditados = [
                'name', 'sobrenome', 'telefone', 'email', 'email_verified_at',
                'empresa', 'cargo', 'cnpj', 'cpf', 'faturamento_anual', 'volume_consultas_mes',
                'desafio_principal', 'desafio_secundario', 'marketing_opt_in', 'is_admin', 'bloqueado_em',
                'terms_version', 'privacy_version', 'alertas_operacionais',
                'alertas_monitoramento', 'resumo_periodico', 'avisos_admin_email',
            ];
            $antes = $alvo->only($camposAuditados);
            $marketing = (bool) ($dados['marketing_opt_in'] ?? false);
            $emailVerificado = (bool) ($dados['email_verified'] ?? false);

            $payload = [
                'name' => trim((string) $dados['name']),
                'sobrenome' => trim((string) $dados['sobrenome']),
                'telefone' => $this->normalizarTelefone($dados['telefone'] ?? ''),
                'email' => Str::lower(trim((string) $dados['email'])),
                'email_verified_at' => $emailVerificado ? ($alvo->email_verified_at ?? now()) : null,
                'empresa' => $this->nullSeVazio($dados['empresa'] ?? null),
                'cargo' => $this->nullSeVazio($dados['cargo'] ?? null),
                'cnpj' => $this->nullSeVazio($dados['cnpj'] ?? null),
                'faturamento_anual' => $this->nullSeVazio($dados['faturamento_anual'] ?? null),
                'volume_consultas_mes' => $this->nullSeVazio($dados['volume_consultas_mes'] ?? null),
                'desafio_principal' => $this->nullSeVazio($dados['desafio_principal'] ?? null),
                'desafio_secundario' => $this->nullSeVazio($dados['desafio_secundario'] ?? null),
                'marketing_opt_in' => $marketing,
                'marketing_opt_in_at' => $marketing ? ($alvo->marketing_opt_in_at ?? now()) : null,
                'is_admin' => $tornarAdmin,
                'bloqueado_em' => $bloquear ? ($alvo->bloqueado_em ?? now()) : null,
                'alertas_operacionais' => (bool) ($dados['alertas_operacionais'] ?? false),
                'alertas_monitoramento' => (bool) ($dados['alertas_monitoramento'] ?? false),
                'resumo_periodico' => (bool) ($dados['resumo_periodico'] ?? false),
                // Sem o campo, mantém: calar o plantão de alguém não pode ser efeito colateral.
                'avisos_admin_email' => (bool) ($dados['avisos_admin_email'] ?? $alvo->avisos_admin_email ?? true),
            ];

            if (! empty($dados['password'])) {
                $payload['password'] = (string) $dados['password'];
                $payload['remember_token'] = null;
            }

            // Só quando o formulário traz o campo: edição que não o envia não apaga CPF.
            if (array_key_exists('cpf', $dados)) {
                $payload['cpf'] = \App\Support\Cpf::digitos((string) ($dados['cpf'] ?? '')) ?: null;
            }

            if ((bool) ($dados['force_terms_reaccept'] ?? false)) {
                $payload['terms_accepted_at'] = null;
                $payload['terms_version'] = null;
                $payload['privacy_version'] = null;
            }

            $alvo->forceFill($payload)->save();
            $depois = $alvo->fresh()->only($camposAuditados);

            return $this->registrar($admin, $alvo, 'usuario_editar', $motivo, [
                'antes' => $antes,
                'depois' => $depois,
                'senha_alterada' => ! empty($dados['password']),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function atualizarAssinatura(User $admin, User $alvo, ?SubscriptionPlan $plano, array $dados, string $motivo): AdminActionLog
    {
        if ($alvo->accountOwner()->id !== $alvo->id) {
            throw new \InvalidArgumentException('Gerencie o acordo na conta responsável: '.$alvo->accountOwner()->email);
        }

        return DB::transaction(function () use ($admin, $alvo, $plano, $dados, $motivo) {
            $assinatura = AccountSubscription::lockForUpdate()->where('user_id', $alvo->id)->first();
            $antes = $assinatura?->toArray();

            if ($plano === null) {
                $assinatura?->delete();

                return $this->registrar($admin, $alvo, 'assinatura_remover', $motivo, [
                    'antes' => $antes,
                    'depois' => null,
                ]);
            }

            $payload = [
                'subscription_plan_id' => $plano->id,
                'status' => (string) $dados['status'],
                'ciclo' => (string) $dados['ciclo'],
                'iniciada_em' => $this->nullSeVazio($dados['iniciada_em'] ?? null),
                'renova_em' => $this->nullSeVazio($dados['renova_em'] ?? null),
                'creditos_inclusos_saldo' => round((float) ($dados['creditos_inclusos_saldo'] ?? 0), 2),
                'limite_consumo_automatico' => $this->valorOuNull($dados['limite_consumo_automatico'] ?? null),
                'assentos_extras' => (int) ($dados['assentos_extras'] ?? 0),
                'proximo_grant_em' => $this->nullSeVazio($dados['proximo_grant_em'] ?? null),
                'ultimo_grant_em' => $this->nullSeVazio($dados['ultimo_grant_em'] ?? null),
                'proration_pendente' => null,
            ];

            // Uma troca de plano inicia o saldo mensal do NOVO contrato. Preservar o valor
            // congelado do contrato anterior (ex.: R$ 750 do enterprise legado) concederia
            // saldo indevido nos planos atuais, que entregam cotas e têm R$ 0 incluso.
            if ($assinatura?->subscription_plan_id !== $plano->id) {
                $payload['saldo_mensal_contratado'] = (float) $plano->creditos_inclusos;
            }

            if ($payload['status'] === AccountSubscription::STATUS_ATIVA && $payload['iniciada_em'] === null) {
                $payload['iniciada_em'] = now();
            }

            if ($plano->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO) {
                $inicio = \Illuminate\Support\Carbon::parse($dados['iniciada_em'] ?? $assinatura?->iniciada_em ?? now());
                // Os formulários enviam os dois campos; chamadas antigas preservam o acordo.
                $acordo = $assinatura?->acordo_personalizado ?? [];
                $meses = array_key_exists('duracao_meses', $dados)
                    ? ($dados['duracao_meses'] === null ? null : (int) $dados['duracao_meses'])
                    : ($acordo['duracao_meses'] ?? null);
                $mensalidade = array_key_exists('mensalidade_reais', $dados)
                    ? ($dados['mensalidade_reais'] === null ? null : (int) round((float) $dados['mensalidade_reais'] * 100))
                    : ($acordo['mensalidade_centavos'] ?? null);
                if (($meses !== null && ($meses < 1 || $meses > 120)) || ($mensalidade !== null && $mensalidade < 0)) {
                    throw new \InvalidArgumentException('Informe duração de 1 a 120 meses e mensalidade não negativa.');
                }
                $payload['iniciada_em'] = $inicio;
                $payload['acordo_personalizado'] = [
                    'mensalidade_centavos' => $mensalidade,
                    'duracao_meses' => $meses,
                    'termina_em' => $meses === null ? null : $inicio->copy()->addMonthsNoOverflow($meses)->toIso8601String(),
                    'cobranca' => 'administrativa',
                ];
                $condicoes = array_key_exists('condicoes', $dados)
                    ? \App\Support\Consultas\AcordoComercial::validar($dados['condicoes'])
                    : array_intersect_key($acordo, array_flip(['rotulo', 'modo_consultas', 'custo_com_impostos', 'cenprot_liberado', 'beneficios', 'fontes', 'cotas']));
                if (isset($dados['condicoes']) && ! array_key_exists('cotas', $dados['condicoes'])) {
                    $condicoes['cotas'] = $acordo['cotas'] ?? [];
                }
                $payload['acordo_personalizado'] = array_replace($payload['acordo_personalizado'], $condicoes);
                if ($assinatura?->plan?->codigo !== SubscriptionPlan::CODIGO_PERSONALIZADO) {
                    $payload['acordo_personalizado']['modo_consultas'] ??= 'normal';
                }
                if (! empty($dados['termina_em'])) {
                    $fim = \Illuminate\Support\Carbon::parse($dados['termina_em']);
                    if ($fim->lte($inicio)) {
                        throw new \InvalidArgumentException('O fim do acordo precisa ser posterior ao início.');
                    }
                    $payload['acordo_personalizado']['termina_em'] = $fim->toIso8601String();
                    $payload['acordo_personalizado']['duracao_meses'] = null;
                } elseif (! array_key_exists('termina_em', $dados) && ! array_key_exists('duracao_meses', $dados)) {
                    $payload['acordo_personalizado']['termina_em'] = $acordo['termina_em'] ?? null;
                }
                $payload['ciclo'] = 'mensal';
                $payload['renova_em'] = null;
                $payload['proximo_grant_em'] = null;
                $payload['ultimo_grant_em'] = null;
                $payload['creditos_inclusos_saldo'] = 0;
            } else {
                $payload['acordo_personalizado'] = null;
            }

            $assinatura = AccountSubscription::updateOrCreate(['user_id' => $alvo->id], $payload);

            return $this->registrar($admin, $alvo, 'assinatura_editar', $motivo, [
                'antes' => $antes,
                'depois' => $assinatura->fresh()->toArray(),
                'plano_codigo' => $plano->codigo,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function atualizarTrial(User $admin, User $alvo, array $dados, string $motivo): AdminActionLog
    {
        if (! $admin->is_admin) {
            throw new \InvalidArgumentException('Somente admin pode gerenciar trial.');
        }
        if ((float) ($dados['trial_credits_granted'] ?? 0) > (float) $alvo->trial_credits_granted
            || (float) ($dados['trial_credits_remaining'] ?? 0) > (float) $alvo->trial_credits_remaining) {
            throw new \InvalidArgumentException('Não é permitido conceder saldo de trial.');
        }
        if (filled($dados['trial_expires_at'] ?? null) && \Carbon\Carbon::parse($dados['trial_expires_at'])->isFuture()
            && (! $alvo->hasActiveTrial() || \App\Support\TrialOferta::ehManual($dados['trial_source'] ?? null))
            && ! \App\Models\TrialQualificacao::where('user_id', $alvo->id)->where('status', 'concluido')->whereNotNull('concluido_por')->exists()) {
            throw new \InvalidArgumentException('Aprove primeiro o formulário em Pedidos de trial.');
        }

        return DB::transaction(function () use ($admin, $alvo, $dados, $motivo) {
            $campos = [
                'trial_used', 'trial_started_at', 'trial_expires_at', 'trial_credits_granted',
                'trial_credits_remaining', 'trial_credits_expired', 'trial_source',
            ];
            $antes = $alvo->only($campos);

            $alvo->forceFill([
                'trial_used' => (bool) ($dados['trial_used'] ?? false),
                'trial_started_at' => $this->nullSeVazio($dados['trial_started_at'] ?? null),
                'trial_expires_at' => $this->nullSeVazio($dados['trial_expires_at'] ?? null),
                'trial_credits_granted' => round((float) ($dados['trial_credits_granted'] ?? 0), 2),
                'trial_credits_remaining' => round((float) ($dados['trial_credits_remaining'] ?? 0), 2),
                'trial_credits_expired' => round((float) ($dados['trial_credits_expired'] ?? 0), 2),
                'trial_source' => $this->nullSeVazio($dados['trial_source'] ?? null),
            ])->save();

            return $this->registrar($admin, $alvo, 'trial_editar', $motivo, [
                'antes' => $antes,
                'depois' => $alvo->fresh()->only($campos),
            ]);
        });
    }

    public function anonimizarUsuario(User $admin, User $alvo, string $motivo): AdminActionLog
    {
        $this->proibirAutoAlvo($admin, $alvo, 'anonimizar a própria conta');

        if ($alvo->is_admin) {
            throw new \InvalidArgumentException('Remova a permissão admin antes de anonimizar esta conta.');
        }

        if ($alvo->anonimizado_em !== null) {
            throw new \InvalidArgumentException('Esta conta já foi anonimizada.');
        }

        return DB::transaction(function () use ($admin, $alvo, $motivo) {
            // Trilha da anonimização: registra QUE o campo tinha valor, não QUAL era. Copiar o
            // "antes" cru para `admin_action_logs` fazia o e-mail, o telefone e o CPF que a
            // anonimização acabou de apagar sobreviverem em outra tabela, indefinidamente —
            // o log desfazia o efeito do próprio ato que ele documenta.
            $antes = self::mascararTrilha($alvo->only([
                'name', 'sobrenome', 'email', 'telefone', 'empresa', 'cargo', 'cnpj', 'cpf',
                'oab_numero', 'oab_uf', 'origem_utm',
                'faturamento_anual', 'persona_outro', 'desafio_principal', 'desafio_secundario',
                'marketing_opt_in', 'deletion_requested_at', 'anonimizado_em', 'bloqueado_em',
            ]));

            $alvo->forceFill([
                'name' => 'Titular',
                'sobrenome' => 'anonimizado',
                'email' => 'anon-'.$alvo->id.'@anonimizado.invalid',
                'telefone' => '',
                'empresa' => null,
                'cargo' => null,
                'cnpj' => null,
                // Mesmo motivo do comando de exclusão: CPF do responsável é dado pessoal e
                // sobrevivia à anonimização.
                'cpf' => null,
                // Inscrição na OAB identifica a pessoa tanto quanto o CPF; UTM/referrer pode
                // carregar querystring com dado dela.
                'oab_numero' => null,
                'oab_uf' => null,
                'origem_utm' => null,
                'faturamento_anual' => null,
                'persona_outro' => null,
                'desafio_principal' => null,
                'desafio_secundario' => null,
                'marketing_opt_in' => false,
                'marketing_opt_in_at' => null,
                'password' => Str::random(48),
                'remember_token' => null,
                'bloqueado_em' => $alvo->bloqueado_em ?? now(),
                'deletion_requested_at' => $alvo->deletion_requested_at ?? now(),
                'anonimizado_em' => now(),
            ])->save();

            AccountSubscription::where('user_id', $alvo->id)
                ->update(['status' => AccountSubscription::STATUS_CANCELADA]);

            app(\App\Services\Analista\LimpezaLgpdAnalista::class)->anonimizar($alvo);

            return $this->registrar($admin, $alvo, 'usuario_anonimizar', $motivo, [
                'antes' => $antes,
                'depois' => self::mascararTrilha($alvo->fresh()->only(array_keys($antes))),
            ]);
        });
    }

    /**
     * Assento não tem carteira: o caixa da conta é do dono.
     *
     * Creditar aqui joga dinheiro em `users.credits` de quem nenhum fluxo de `/app` consulta —
     * `ResolveAccountContext` troca o ator pelo dono antes de ler saldo ou debitar. O valor
     * sairia do balanço sem virar crédito de ninguém, e o estorno não teria de onde voltar.
     */
    private function proibirAjusteEmAssento(User $alvo): void
    {
        $assento = VinculoAssento::doUsuario($alvo);

        if (! $assento->ehAssento()) {
            return;
        }

        throw new \InvalidArgumentException(
            "Este usuário é assento da conta de {$assento->rotuloDono()} ({$assento->donoEmail()}) e não tem saldo próprio. "
            ."Aplique o ajuste no titular (usuário #{$assento->donoId()})."
        );
    }

    private function proibirAutoAlvo(User $admin, User $alvo, string $oQue): void
    {
        if ($admin->id === $alvo->id) {
            throw new \InvalidArgumentException("Operador não pode {$oQue}.");
        }
    }

    private function normalizarTelefone(?string $valor): string
    {
        return substr(preg_replace('/\D/', '', (string) $valor), 0, 20);
    }

    /**
     * Máscara dos campos pessoais na trilha da anonimização.
     *
     * O log precisa provar que o campo TINHA valor e deixou de ter; guardar o valor em si
     * transforma `admin_action_logs` no lugar onde o dado apagado continua existindo. Campos
     * não pessoais (faixa de faturamento, flags, datas) passam intactos — é o que dá sentido
     * ao "antes/depois" sem carregar identificador nenhum.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private static function mascararTrilha(array $dados): array
    {
        $pessoais = ['name', 'sobrenome', 'email', 'telefone', 'empresa', 'cargo', 'cnpj', 'cpf', 'oab_numero', 'oab_uf', 'origem_utm', 'persona_outro'];

        foreach ($pessoais as $campo) {
            if (! array_key_exists($campo, $dados)) {
                continue;
            }

            $valor = $dados[$campo];
            $dados[$campo] = ($valor === null || $valor === '') ? null : '[preenchido]';
        }

        return $dados;
    }

    private function nullSeVazio(mixed $valor): mixed
    {
        if ($valor === null) {
            return null;
        }

        $valor = is_string($valor) ? trim($valor) : $valor;

        return $valor === '' ? null : $valor;
    }

    private function valorOuNull(mixed $valor): ?float
    {
        $valor = $this->nullSeVazio($valor);

        return $valor === null ? null : round((float) $valor, 2);
    }
}
