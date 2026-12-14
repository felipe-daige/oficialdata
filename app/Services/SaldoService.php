<?php

namespace App\Services;

use App\Models\SaldoTransacao;
use App\Models\User;
use App\Support\Financeiro\TipoSaldo;
use App\Support\Tracking\EventosDeConversao;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ledger de saldo pré-pago em reais (R$). `users.credits` e `credit_transactions.amount`
 * armazenam valores em R$ com 2 casas decimais — a unidade legada de "créditos"
 * (1 crédito = R$ 0,20) foi removida em 2026-07-14.
 */
class SaldoService
{
    /**
     * Retorna o saldo atual do usuário em reais.
     */
    public function getBalance(User $user): float
    {
        $user = $user->accountOwner();

        return round($user->credits, 2);
    }

    /**
     * Verifica se o usuário tem saldo suficiente.
     *
     * Numa conta com equipe isto responde por DUAS réguas: o caixa do dono e o teto de gasto
     * de quem está atuando (`CotaMembroService`). Sem a segunda, a cota seria decorativa —
     * quem checa `hasEnough` antes de agir passaria pelo teto e só esbarraria no `deduct`.
     */
    public function hasEnough(User $user, float $amount): bool
    {
        if ($this->getBalance($user) < round($amount, 2)) {
            return false;
        }

        return ! app(\App\Services\Accounts\CotaMembroService::class)->bloqueia($amount);
    }

    /**
     * Por que este débito não pode acontecer — em português, para a tela não dizer "saldo
     * insuficiente" quando o caixa está cheio e o que acabou foi a cota da pessoa.
     * Devolve null quando nada impede.
     */
    public function motivoIndisponibilidade(User $user, float $amount): ?string
    {
        if ($this->getBalance($user) < round($amount, 2)) {
            return 'Saldo insuficiente.';
        }

        $cota = app(\App\Services\Accounts\CotaMembroService::class);
        if (! $cota->bloqueia($amount)) {
            return null;
        }

        $membro = $cota->membroAtual();
        $disponivel = $membro ? $cota->disponivel($membro) : 0.0;

        return sprintf(
            'Seu limite de gasto nesta conta acabou (restam R$ %s). Peça ao responsável para liberar mais.',
            number_format((float) $disponivel, 2, ',', '.')
        );
    }

    /**
     * Desconta saldo do usuário (valor em R$).
     * Retorna true se a operacao foi bem-sucedida, false caso contrario.
     *
     * Alias booleano de `debitar()` — quem precisa amarrar a origem DEPOIS (porque o registro
     * pago ainda não existe na hora do débito) chama aquele e fica com a linha do ledger na mão.
     */
    public function deduct(User $user, float $amount, string $type = 'consulta_lote', ?string $description = null, ?Model $source = null): bool
    {
        return $this->debitar($user, $amount, $type, $description, $source) !== false;
    }

    /**
     * O mesmo débito, devolvendo a LINHA do ledger que ele criou (ou `false` quando não houve
     * débito). Existe por causa da ordem imposta pelo contrato de execução do lote — orçar →
     * DEBITAR → criar o lote —, em que o registro pago nasce depois do dinheiro sair.
     *
     * Devolve `true` para o caso degenerado do valor zero: não há linha, e não houve falha.
     */
    public function debitar(User $user, float $amount, string $type = 'consulta_lote', ?string $description = null, ?Model $source = null, float $parcelaSemCortesia = 0.0): SaldoTransacao|bool
    {
        $user = $user->accountOwner();
        $amount = round($amount, 2);

        if ($amount <= 0) {
            return true;
        }

        // Teto do membro ANTES do caixa: os dois devolvem false, mas só este registra na
        // trilha da conta por que o gestor está vendo alguém parado com dinheiro em caixa.
        $cotaService = app(\App\Services\Accounts\CotaMembroService::class);
        if ($cotaService->bloqueia($amount)) {
            $cotaService->registrarBloqueio($amount, $type);
            Log::warning('Débito barrado pelo teto de gasto do membro', [
                'user_id' => $user->id,
                'amount_solicitado' => $amount,
                'type' => $type,
            ]);

            return false;
        }

        if (! $this->hasEnough($user, $amount)) {
            Log::warning('Tentativa de desconto com saldo insuficiente', [
                'user_id' => $user->id,
                'saldo_atual' => $user->credits,
                'amount_solicitado' => $amount,
            ]);

            return false;
        }

        $parcelaSemCortesia = round(max(0.0, $parcelaSemCortesia), 2);

        $transacao = DB::transaction(function () use ($user, $amount, $type, $description, $source, $parcelaSemCortesia) {
            $freshUser = User::lockForUpdate()->find($user->id);

            if (! $freshUser || round($freshUser->credits, 2) < $amount) {
                return false;
            }

            // Fonte de repasse (emolumento): a campanha não paga a parcela dela, então o saldo
            // PRÓPRIO tem de cobri-la. Decidido aqui, já sob o lock — fora dele outro débito
            // concorrente poderia gastar o saldo próprio entre a checagem e a escrita.
            if ($parcelaSemCortesia > 0 && ! $this->proprioCobre($freshUser, $amount, $parcelaSemCortesia)) {
                Log::warning('Débito recusado: '.self::MOTIVO_SALDO_PROPRIO, [
                    'user_id' => $user->id,
                    'amount_solicitado' => $amount,
                    'parcela_sem_cortesia' => $parcelaSemCortesia,
                ]);

                return false;
            }

            $freshUser->credits = round($freshUser->credits - $amount, 2);

            // Crédito de campanha sai PRIMEIRO: é o mais restrito e perecível. Inerte enquanto a
            // coluna for 0 (todos os usuários hoje): `$restante` fica igual a `$amount` e o trial
            // abaixo enxerga exatamente o valor de antes.
            $restante = $amount;
            $campanhaConsumida = 0.0;
            if ((float) $freshUser->credito_campanha_restante > 0) {
                // A campanha cobre no máximo a parte ORDINÁRIA do débito; com parcela 0 isto é o
                // próprio `$restante` e nada muda.
                $campanhaConsumida = min(max(0.0, round($restante - $parcelaSemCortesia, 2)), round((float) $freshUser->credito_campanha_restante, 2));
                $freshUser->credito_campanha_restante = round(max(0, (float) $freshUser->credito_campanha_restante - $campanhaConsumida), 2);
                $restante = round($restante - $campanhaConsumida, 2);
            }

            if ($restante > 0 && (float) $freshUser->trial_credits_remaining > 0) {
                $trialConsumed = min($restante, round($freshUser->trial_credits_remaining, 2));
                $freshUser->trial_credits_remaining = round(max(0, (float) $freshUser->trial_credits_remaining - $trialConsumed), 2);
            }

            $freshUser->save();

            $user->credits = $freshUser->credits;

            $transacao = $this->logTransaction($user, -$amount, (float) $freshUser->credits, $type, $description, $source, $campanhaConsumida);

            Log::info('Saldo descontado com sucesso', [
                'user_id' => $user->id,
                'amount' => $amount,
                'novo_saldo' => $freshUser->credits,
            ]);

            return $transacao;
        });

        // Efeitos colaterais pós-débito (nunca bloqueiam/lançam): auto top-up e aviso de saldo
        // baixo. O aviso vive AQUI, e não em cada produto, porque este é o único ponto por onde
        // todo consumo passa — consulta, clearance, monitoramento de CNPJ e de processos.
        if ($transacao !== false) {
            app(\App\Services\MercadoPago\AutoTopUpTrigger::class)->aposDeducao($user);
            app(SaldoBaixoNotifier::class)->aposDeducao($user);
        }

        return $transacao;
    }

    public const MOTIVO_SALDO_PROPRIO = 'Esta fonte exige saldo próprio: o crédito de campanha não paga emolumento de cartório.';

    public function motivoSaldoProprio(): string
    {
        return self::MOTIVO_SALDO_PROPRIO;
    }

    /**
     * O saldo PRÓPRIO (tudo que não é campanha) cobre o que a campanha não pode pagar?
     * Com `$parcelaSemCortesia` 0 é só "o saldo total cobre o débito". Para a tela recusar antes
     * de debitar, com o mesmo critério que `debitar()` aplica sob o lock.
     */
    public function saldoProprioSuficiente(User $user, float $amount, float $parcelaSemCortesia = 0.0): bool
    {
        $user = $user->accountOwner();
        if ($parcelaSemCortesia <= 0) {
            return $this->getBalance($user) >= round($amount, 2);
        }

        return $this->proprioCobre($user, round($amount, 2), round($parcelaSemCortesia, 2));
    }

    private function proprioCobre(User $user, float $amount, float $parcelaSemCortesia): bool
    {
        $campanha = round((float) $user->credito_campanha_restante, 2);
        $fatiaCampanha = min($campanha, max(0.0, round($amount - $parcelaSemCortesia, 2)));
        $proprio = round((float) $user->credits - $campanha, 2);

        return $proprio >= round($amount - $fatiaCampanha, 2);
    }

    /**
     * Amarra uma linha do ledger ao registro que ela pagou, depois do fato.
     *
     * 🔴 Não é cosmético. `source_type`/`source_id` são o que liga DINHEIRO a ENTREGA, e duas
     * coisas leem essa ligação: a trilha do admin, que descobre por ela qual membro da equipe
     * pediu o lote (o `user_id` é sempre o dono do caixa), e o estorno, que herda o ator do
     * débito de mesma origem para devolver COTA a quem gastou. Débito órfão quebra as duas em
     * silêncio — ver `atorDaTransacao()`.
     *
     * Best-effort e idempotente: nunca derruba um débito que já aconteceu, e não sobrescreve
     * uma origem já gravada.
     */
    public function vincularOrigem(SaldoTransacao|bool|null $transacao, Model $source): void
    {
        if (! $transacao instanceof SaldoTransacao || $transacao->source_type !== null) {
            return;
        }

        try {
            $transacao->forceFill([
                'source_type' => get_class($source),
                'source_id' => $source->getKey(),
            ])->save();
        } catch (\Throwable $e) {
            Log::warning('Falha ao amarrar o débito à origem', [
                'transacao_id' => $transacao->id,
                'origem' => get_class($source).'#'.$source->getKey(),
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Adiciona saldo ao usuário (valor em R$).
     *
     * Estorno também repõe o saldo de teste. `deduct()` come o trial PRIMEIRO, então uma cobrança
     * devolvida que só voltasse para `credits` deixava a barra do trial menor que o dinheiro que
     * a conta realmente tem — o usuário via saldo promocional consumido por uma consulta que
     * falhou e foi devolvida. Só natureza `estorno` repõe: compra, ajuste e saldo de plano são
     * dinheiro novo, e promoção não se recarrega comprando.
     */
    public function add(User $user, float $amount, string $type = 'manual_add', ?string $description = null, ?Model $source = null): void
    {
        $user = $user->accountOwner();
        $amount = round($amount, 2);

        if ($amount <= 0) {
            return;
        }

        DB::transaction(function () use ($user, $amount, $type, $description, $source) {
            $freshUser = User::lockForUpdate()->find($user->id);

            if (! $freshUser) {
                return;
            }

            $freshUser->credits = round($freshUser->credits + $amount, 2);
            $freshUser->save();

            $transacao = $this->logTransaction($user, $amount, (float) $freshUser->credits, $type, $description, $source);

            // Dinheiro de verdade entrando: enfileira a conversão para o próximo navegador daquela
            // conta. Aqui é o ponto único — depósito Asaas, 1ª mensalidade cobrada como compra e o
            // legado do Mercado Pago passam todos por este `add`. Não dispara nada agora: o webhook
            // que confirma o pagamento não tem navegador. Ver `Support\Tracking\EventosDeConversao`.
            if ($type === 'purchase') {
                EventosDeConversao::registrarCompra((int) $freshUser->id, $amount);
            }

            // Estorno repõe no balde SÓ a fatia promocional do próprio estorno (a mesma que o ledger
            // rateou pelo débito de origem): devolver consulta paga com dinheiro do Mercado Pago ao
            // balde faria esse dinheiro expirar. Teto = o que foi concedido e ainda não saiu (gasto
            // ou expirado). Balde vencido não repõe — `expireTrialBalance` já tirou esse dinheiro.
            $fatiaCampanha = TipoSaldo::natureza($type) === TipoSaldo::NATUREZA_ESTORNO
                ? $this->fatiaCampanhaDoEstorno($freshUser, $amount, $source)
                : 0.0;

            if (TipoSaldo::natureza($type) === TipoSaldo::NATUREZA_ESTORNO && $this->promocionalVigente($freshUser)) {
                $espaco = round((float) $freshUser->trial_credits_granted
                    - (float) $freshUser->trial_credits_remaining
                    - (float) $freshUser->trial_credits_expired, 2);
                // A fatia de CAMPANHA do estorno nunca migra para o trial: senão dinheiro de
                // campanha passaria a valer no relógio do trial legado (`bonus_expira_em`).
                $repor = min(max(0.0, (float) $transacao->valor_promocional - $fatiaCampanha), max(0.0, $espaco));
                if ($repor > 0) {
                    $freshUser->trial_credits_remaining = round((float) $freshUser->trial_credits_remaining + $repor, 2);
                    $freshUser->save();
                }
            }

            // Campanha volta ao PRÓPRIO balde, no próprio relógio e até o que foi concedido e ainda
            // não saiu (gasto ou expirado). Só roda para quem já recebeu campanha.
            if ($fatiaCampanha > 0 && $freshUser->credito_campanha_expira_em !== null && now()->lt($freshUser->credito_campanha_expira_em)) {
                $espacoCampanha = round((float) $freshUser->credito_campanha_concedido
                    - (float) $freshUser->credito_campanha_restante
                    - (float) $freshUser->credito_campanha_expirado
                    - (float) $freshUser->credito_campanha_estornado, 2);
                $reporCampanha = min($fatiaCampanha, max(0.0, $espacoCampanha));
                if ($reporCampanha > 0) {
                    $freshUser->credito_campanha_restante = round((float) $freshUser->credito_campanha_restante + $reporCampanha, 2);
                    $freshUser->save();
                    // O estorno grava o que de fato voltou ao balde (não a fatia teórica): é o que
                    // fecha a identidade concedido = restante + gasto líquido + expirado + estornado.
                    $transacao->forceFill(['valor_campanha' => $reporCampanha])->save();
                }
            }

            $user->credits = $freshUser->credits;
            $user->trial_credits_remaining = $freshUser->trial_credits_remaining;

            Log::info('Saldo adicionado com sucesso', [
                'user_id' => $user->id,
                'amount' => $amount,
                'novo_saldo' => $freshUser->credits,
            ]);
        });

        // Recarregou: resolve o aviso e destrava os degraus. Sem isto, o throttle de 7 dias faria
        // um NOVO período de saldo baixo passar mudo — e o segundo susto é pior que o primeiro,
        // porque o usuário já confiava no aviso.
        SaldoBaixoNotifier::aposRecarga($user);
    }

    /**
     * Tira da conta o saldo de uma compra que o Mercado Pago devolveu ao pagador (reembolso ou
     * chargeback).
     *
     * 🔴 É o único débito que pode deixar o saldo NEGATIVO, de propósito. O dinheiro já voltou
     * para o cartão: se o cliente gastou parte antes da contestação, recusar o débito por "saldo
     * insuficiente" deixaria o consumo pago por nós sem rastro nenhum. Saldo negativo é a dívida
     * registrada no ledger — e `hasEnough()` já barra qualquer consumo até ela ser coberta.
     *
     * Por isso não passa por `debitar()`: lá o teto do membro e a checagem de caixa recusam, e
     * os efeitos pós-débito (auto top-up, aviso de saldo baixo) cobrariam o cartão de novo logo
     * depois de ele contestar.
     */
    public function estornarCompra(User $user, float $amount, string $description, Model $source): ?SaldoTransacao
    {
        $user = $user->accountOwner();
        $amount = round($amount, 2);

        if ($amount <= 0) {
            return null;
        }

        return DB::transaction(function () use ($user, $amount, $description, $source) {
            $freshUser = User::lockForUpdate()->find($user->id);

            if (! $freshUser) {
                return null;
            }

            $freshUser->credits = round($freshUser->credits - $amount, 2);
            // O balde promocional nunca passa do saldo total: sem isto a conta negativa ainda
            // exibiria "saldo de teste" disponível.
            $freshUser->trial_credits_remaining = round(min(
                (float) $freshUser->trial_credits_remaining,
                max(0.0, (float) $freshUser->credits)
            ), 2);
            // Idem para a campanha, DEPOIS do trial — política deliberada: num chargeback o trial é
            // aparado primeiro e a campanha em segundo, então o trial tem prioridade. Campanha +
            // trial nunca passam do saldo. O que sai é lançado em `credito_campanha_estornado`
            // (nem gasto, nem expirado). Só atribui se mudar, para não gravar coluna que o banco
            // pode ainda não ter.
            $tetoCampanha = round(max(0.0, (float) $freshUser->credits - (float) $freshUser->trial_credits_remaining), 2);
            if ((float) $freshUser->credito_campanha_restante > $tetoCampanha) {
                $freshUser->credito_campanha_estornado = round((float) $freshUser->credito_campanha_estornado
                    + (float) $freshUser->credito_campanha_restante - $tetoCampanha, 2);
                $freshUser->credito_campanha_restante = $tetoCampanha;
            }
            $freshUser->save();

            $user->credits = $freshUser->credits;
            $user->trial_credits_remaining = $freshUser->trial_credits_remaining;

            $transacao = $this->logTransaction($user, -$amount, (float) $freshUser->credits, 'purchase_refund', $description, $source);

            Log::warning('Compra estornada no Mercado Pago: saldo retirado', [
                'user_id' => $user->id,
                'amount' => $amount,
                'novo_saldo' => $freshUser->credits,
            ]);

            return $transacao;
        });
    }

    /**
     * Quanto de um estorno corresponde ao que o débito de origem pagou com crédito de campanha
     * (proporcional, como o rateio promocional). Zero para quem nunca recebeu campanha: a consulta
     * à coluna `valor_campanha` nem acontece, o que mantém o estorno comum idêntico ao de antes.
     */
    private function fatiaCampanhaDoEstorno(User $freshUser, float $amount, ?Model $source): float
    {
        if ($source === null || (float) $freshUser->credito_campanha_concedido <= 0) {
            return 0.0;
        }

        $debitos = SaldoTransacao::where('user_id', $freshUser->id)
            ->where('source_type', get_class($source))->where('source_id', $source->id)
            ->where('amount', '<', 0)
            ->selectRaw('coalesce(-sum(amount), 0) AS debitado, coalesce(sum(valor_campanha), 0) AS campanha')
            ->first();

        if ((float) $debitos->debitado <= 0 || (float) $debitos->campanha <= 0) {
            return 0.0;
        }

        return round($amount * min(1.0, (float) $debitos->campanha / (float) $debitos->debitado), 2);
    }

    private function trialAtivo(User $user): bool
    {
        return (bool) $user->trial_used
            && $user->trial_expires_at
            && now()->lt($user->trial_expires_at);
    }

    /** O balde promocional ainda vale: trial antigo ativo OU bônus de qualificação não vencido. */
    private function promocionalVigente(User $user): bool
    {
        return $this->trialAtivo($user)
            || ($user->bonus_expira_em !== null && now()->lt($user->bonus_expira_em));
    }

    public function grantTrial(User $user, float $amount, CarbonInterface $expiresAt, string $source = 'landing_signup'): void
    {
        if (config('trial.aprovacao_manual', true) && $amount > 0) {
            throw new \LogicException('Trial automático com saldo desativado. Aprove o pedido no admin.');
        }
        $amount = round($amount, 2);

        if ($amount <= 0) {
            return;
        }

        DB::transaction(function () use ($user, $amount, $expiresAt, $source) {
            $freshUser = User::lockForUpdate()->find($user->id);

            if (! $freshUser || $freshUser->trial_used) {
                return;
            }

            $freshUser->credits = round($freshUser->credits + $amount, 2);
            $freshUser->trial_used = true;
            $freshUser->trial_started_at = now();
            $freshUser->trial_expires_at = $expiresAt;
            $freshUser->trial_credits_granted = $amount;
            $freshUser->trial_credits_remaining = $amount;
            $freshUser->trial_credits_expired = 0;
            $freshUser->trial_source = $source;
            $freshUser->save();

            $user->credits = $freshUser->credits;
            $user->trial_used = $freshUser->trial_used;
            $user->trial_started_at = $freshUser->trial_started_at;
            $user->trial_expires_at = $freshUser->trial_expires_at;
            $user->trial_credits_granted = $freshUser->trial_credits_granted;
            $user->trial_credits_remaining = $freshUser->trial_credits_remaining;
            $user->trial_credits_expired = $freshUser->trial_credits_expired;
            $user->trial_source = $freshUser->trial_source;

            $this->logTransaction(
                $user,
                $amount,
                (float) $freshUser->credits,
                'trial_bonus',
                sprintf('Bônus de boas-vindas: R$ %s de saldo grátis válido até %s.', number_format($amount, 2, ',', '.'), $expiresAt->format('d/m/Y H:i')),
                null
            );
        });
    }

    /**
     * Bônus de qualificação (docs/produtos/bonus-qualificacao.md): saldo promocional com relógio
     * PRÓPRIO. Usa o balde `trial_credits_*` — consumido antes do pago, devolvido no estorno,
     * expirado pelo `trial:expirar-saldo` — mas nunca toca `trial_used`/`trial_expires_at`: esses
     * ligam o plano do trial via `User::hasActiveTrial()`, e o bônus é só dinheiro.
     *
     * Cada concessão empurra a validade do balde inteiro para agora + `validade_dias`.
     */
    public function concederBonusQualificacao(User $user, float $valor, string $descricao, ?Model $source = null): float
    {
        if (config('trial.aprovacao_manual', false)) {
            if ($valor > 0) {
                throw new \RuntimeException('Bônus de saldo desativado. Somente trial aprovado pelo administrador.');
            }

            return 0.0;
        }

        $valor = round($valor, 2);

        if ($valor <= 0) {
            return 0.0;
        }

        $validade = now()->addDays((int) config('bonus_qualificacao.validade_dias'));

        DB::transaction(function () use ($user, $valor, $descricao, $source, $validade) {
            $fresh = User::lockForUpdate()->findOrFail($user->id);

            $fresh->credits = round($fresh->credits + $valor, 2);
            $fresh->trial_credits_granted = round((float) $fresh->trial_credits_granted + $valor, 2);
            $fresh->trial_credits_remaining = round((float) $fresh->trial_credits_remaining + $valor, 2);
            if ($fresh->bonus_expira_em === null || $fresh->bonus_expira_em->lt($validade)) {
                $fresh->bonus_expira_em = $validade;
            }
            $fresh->save();

            $user->forceFill($fresh->only([
                'credits', 'trial_credits_granted', 'trial_credits_remaining', 'bonus_expira_em',
            ]));

            $this->logTransaction(
                $user,
                $valor,
                (float) $fresh->credits,
                'bonus_qualificacao',
                sprintf('%s: R$ %s de saldo grátis válido até %s.', $descricao, number_format($valor, 2, ',', '.'), \App\Support\HoraBr::de($validade, 'd/m/Y')),
                $source
            );
        });

        return $valor;
    }

    /**
     * Crédito de campanha (analista de uso): balde PRÓPRIO, com relógio próprio.
     *
     * 🔴 Deliberadamente NÃO chama `concederBonusQualificacao` nem `grantTrial`: aquelas guardas
     * (`trial.aprovacao_manual`) são de outra política e seguem intactas. Também não toca em
     * `trial_*` nem `bonus_expira_em` — o trial legado não pode ter a validade empurrada.
     * Valor e prazo vêm por parâmetro; a configuração é de quem chama. Nova concessão soma ao
     * restante e a validade do balde passa a ser a mais distante.
     */
    public function concederCreditoCampanha(User $user, float $valor, string $descricao, ?Model $source = null, int $validadeDias = 30): void
    {
        $user = $user->accountOwner();
        $valor = round($valor, 2);

        if ($valor <= 0) {
            return;
        }

        $validade = now()->addDays($validadeDias);

        DB::transaction(function () use ($user, $valor, $descricao, $source, $validade) {
            $fresh = User::lockForUpdate()->findOrFail($user->id);

            $fresh->credits = round($fresh->credits + $valor, 2);
            $fresh->credito_campanha_restante = round((float) $fresh->credito_campanha_restante + $valor, 2);
            $fresh->credito_campanha_concedido = round((float) $fresh->credito_campanha_concedido + $valor, 2);
            if ($fresh->credito_campanha_expira_em === null || $fresh->credito_campanha_expira_em->lt($validade)) {
                $fresh->credito_campanha_expira_em = $validade;
            }
            $fresh->save();

            $user->forceFill($fresh->only(['credits', 'credito_campanha_restante', 'credito_campanha_expira_em', 'credito_campanha_concedido']));

            $this->logTransaction(
                $user,
                $valor,
                (float) $fresh->credits,
                'credito_campanha',
                sprintf('%s: R$ %s de crédito válido até %s.', $descricao, number_format($valor, 2, ',', '.'), \App\Support\HoraBr::de($validade, 'd/m/Y')),
                $source
            );
        });
    }

    /**
     * Expira o que sobrou do crédito de campanha vencido e lança no extrato. Devolve o valor.
     *
     * `$forcar` ignora o relógio e é só da anonimização (LGPD): dinheiro de campanha preso a uma
     * pessoa que deixou de existir não pode esperar o vencimento. Default false = comportamento
     * de sempre.
     */
    public function expirarCreditoCampanha(User $user, bool $forcar = false): float
    {
        $user = $user->accountOwner();

        return DB::transaction(function () use ($user, $forcar) {
            $fresh = User::lockForUpdate()->find($user->id);

            if (! $fresh || (float) $fresh->credito_campanha_restante <= 0
                || (! $forcar && ($fresh->credito_campanha_expira_em === null || now()->lt($fresh->credito_campanha_expira_em)))) {
                return 0.0;
            }

            // Lança o restante INTEIRO em `expirado` (a identidade contábil fecha), mas só abate de
            // `credits` o que o saldo cobre: parte sem lastro é anomalia que o aparo do chargeback
            // deveria impedir, e não pode sumir dos livros.
            $restanteTotal = round((float) $fresh->credito_campanha_restante, 2);
            $amount = round(min($restanteTotal, (float) $fresh->credits), 2);
            $fresh->credito_campanha_restante = 0;
            $fresh->credito_campanha_expirado = round((float) $fresh->credito_campanha_expirado + $restanteTotal, 2);

            if ($amount <= 0) {
                $fresh->save();

                return 0.0;
            }

            $fresh->credits = round(max(0, (float) $fresh->credits - $amount), 2);
            $fresh->save();

            $user->forceFill($fresh->only(['credits', 'credito_campanha_restante']));

            $this->logTransaction($user, -$amount, (float) $fresh->credits, 'credito_campanha_expiracao',
                $forcar ? 'Crédito de campanha expirado pela anonimização do titular.' : 'Expiração automática do crédito de campanha.', null);

            return $amount;
        });
    }

    /**
     * Corta o crédito de campanha acima de `$teto` e lança o corte no extrato. Devolve o que saiu do
     * saldo. É o "a sobra de mais de um ciclo vence" do plano da Ficha: com o débito gastando o
     * crédito mais antigo primeiro, o que passa do teto na renovação é exatamente essa sobra.
     */
    public function aparaCreditoCampanha(User $user, float $teto, string $descricao, ?Model $source = null): float
    {
        $user = $user->accountOwner();
        $teto = round(max(0.0, $teto), 2);

        return DB::transaction(function () use ($user, $teto, $descricao, $source) {
            $fresh = User::lockForUpdate()->find($user->id);
            $restante = round((float) $fresh?->credito_campanha_restante, 2);

            if (! $fresh || $restante <= $teto) {
                return 0.0;
            }

            // Mesma identidade contábil da expiração: o excesso inteiro vai para `expirado`, e
            // `credits` perde só o que tem lastro.
            $excesso = round($restante - $teto, 2);
            $amount = round(min($excesso, (float) $fresh->credits), 2);
            $fresh->credito_campanha_restante = $teto;
            $fresh->credito_campanha_expirado = round((float) $fresh->credito_campanha_expirado + $excesso, 2);
            $fresh->credits = round(max(0, (float) $fresh->credits - $amount), 2);
            $fresh->save();

            $user->forceFill($fresh->only(['credits', 'credito_campanha_restante']));

            if ($amount > 0) {
                $this->logTransaction($user, -$amount, (float) $fresh->credits, 'credito_campanha_expiracao', $descricao, $source);
            }

            return $amount;
        });
    }

    public function expireTrialBalance(User $user): float
    {
        return DB::transaction(function () use ($user) {
            $freshUser = User::lockForUpdate()->find($user->id);

            if (! $freshUser || (float) $freshUser->trial_credits_remaining <= 0) {
                return 0.0;
            }

            // Dois relógios para o MESMO balde: o do trial antigo e o do bônus de qualificação.
            $trialVencido = $freshUser->trial_expires_at !== null && now()->gte($freshUser->trial_expires_at);
            $bonusVencido = $freshUser->bonus_expira_em !== null && now()->gte($freshUser->bonus_expira_em);

            if (! $trialVencido && ! $bonusVencido) {
                return 0.0;
            }

            $amount = round(min($freshUser->trial_credits_remaining, (float) $freshUser->credits), 2);

            if ($amount <= 0) {
                $freshUser->trial_credits_remaining = 0;
                $freshUser->save();

                return 0.0;
            }

            $freshUser->credits = round(max(0, (float) $freshUser->credits - $amount), 2);
            $freshUser->trial_credits_remaining = round(max(0, (float) $freshUser->trial_credits_remaining - $amount), 2);
            $freshUser->trial_credits_expired = round($freshUser->trial_credits_expired + $amount, 2);
            $freshUser->save();

            $user->credits = $freshUser->credits;
            $user->trial_credits_remaining = $freshUser->trial_credits_remaining;
            $user->trial_credits_expired = $freshUser->trial_credits_expired;

            $this->logTransaction(
                $user,
                -$amount,
                (float) $freshUser->credits,
                $trialVencido ? 'trial_expiration' : 'bonus_expiracao',
                $trialVencido
                    ? 'Expiração automática do saldo promocional restante do trial.'
                    : 'Expiração automática do bônus de saldo grátis.',
                null
            );

            return $amount;
        });
    }

    /**
     * Registra transacao no historico (valores em R$).
     *
     * `user_id` é o DONO (tenant key do caixa) e `actor_user_id` é quem apertou o botão. Só
     * com os dois a conta com equipe responde "quem gastou" — e é dessa coluna que a cota por
     * membro deriva o consumo, sem contador paralelo (`CotaMembroService`).
     */
    private function logTransaction(User $user, float $amount, float $balanceAfter, string $type, ?string $description = null, ?Model $source = null, float $valorCampanha = 0.0): SaldoTransacao
    {
        [$valorPromocional, $promocionalApos] = $this->ratearPromocional($user, $amount, $balanceAfter, $type, $source);

        $transacao = SaldoTransacao::create([
            'user_id' => $user->id,
            'amount' => round($amount, 2),
            'balance_after' => round($balanceAfter, 2),
            'type' => $type,
            'description' => $description,
            'source_type' => $source ? get_class($source) : null,
            'source_id' => $source?->id,
            'actor_user_id' => $ator = $this->atorDaTransacao($amount, $source),
            'valor_promocional' => $valorPromocional,
            'saldo_promocional_apos' => $promocionalApos,
        ] + ($valorCampanha > 0 ? ['valor_campanha' => round($valorCampanha, 2)] : []));

        $this->registrarNaTrilha($user, $ator, $amount, $type, $description);

        return $transacao;
    }

    /**
     * Quanto deste lançamento é saldo promocional, e quanto sobra de promocional depois dele.
     * Regra em `RateioPromocional`. Roda dentro do lock do usuário que todo chamador já segura,
     * então "a última linha" é de fato o estado anterior.
     *
     * Saldo sem rateio anterior — linha antiga ainda não reproduzida, ou saldo que nunca passou
     * pelo ledger — conta inteiro como promocional: pagamento no Mercado Pago sempre deixa linha,
     * e o erro, se houver, subestima a receita, nunca a infla.
     *
     * @return array{0: float, 1: float}
     */
    private function ratearPromocional(User $user, float $amount, float $balanceAfter, string $type, ?Model $source): array
    {
        $saldoAntes = round($balanceAfter - $amount, 2);
        $anterior = SaldoTransacao::where('user_id', $user->id)->orderByDesc('id')
            ->first(['saldo_promocional_apos']);
        $promocionalAntes = (float) ($anterior?->saldo_promocional_apos ?? max(0.0, $saldoAntes));

        $origem = null;
        if ($amount > 0 && $source !== null
            && \App\Support\Financeiro\TipoSaldo::natureza($type) === \App\Support\Financeiro\TipoSaldo::NATUREZA_ESTORNO) {
            $debitos = SaldoTransacao::where('user_id', $user->id)
                ->where('source_type', get_class($source))->where('source_id', $source->id)
                ->where('amount', '<', 0)
                ->selectRaw('coalesce(-sum(amount), 0) AS debitado, -sum(valor_promocional) AS promocional, count(*) - count(valor_promocional) AS sem_rateio')
                ->first();
            // Débito de origem sem rateio não diz a proporção: cai no "sem origem" (promocional).
            if ((float) $debitos->debitado > 0 && (int) $debitos->sem_rateio === 0) {
                $origem = ['debitado' => (float) $debitos->debitado, 'promocional' => (float) $debitos->promocional];
            }
        }

        $valor = \App\Support\Financeiro\RateioPromocional::ratear(
            $amount, $type, $source ? get_class($source) : null, $promocionalAntes, $saldoAntes, $origem,
        );

        return [$valor, \App\Support\Financeiro\RateioPromocional::saldoApos($promocionalAntes, $valor, $balanceAfter)];
    }

    /**
     * Espelha o movimento de caixa na trilha da conta, para o gestor ver consumo e navegação
     * na MESMA linha do tempo — quem quer entender "o que o Fulano fez ontem" não deveria
     * precisar cruzar duas telas.
     *
     * Espelho, não segunda fonte: o ledger (`credit_transactions`) continua sendo o dinheiro,
     * e é dele que a cota deriva. Por isso o estorno também vem parar aqui — trilha que mostra
     * a cobrança e esconde a devolução acusa o membro de um gasto que a conta não teve.
     *
     * Best-effort: nada aqui pode derrubar um débito que já aconteceu.
     */
    private function registrarNaTrilha(User $user, ?int $ator, float $amount, string $type, ?string $description): void
    {
        try {
            $accountId = app()->bound(\App\Support\AccountContext::class)
                ? app(\App\Support\AccountContext::class)->account()->id
                : \App\Models\AccountMember::where('user_id', $user->id)->value('account_id');

            if ($accountId === null) {
                return;
            }

            \App\Models\AccountActivityLog::create([
                'account_id' => $accountId,
                'actor_user_id' => $ator,
                'acao' => $amount < 0 ? \App\Support\TrilhaConta::CONSUMO : \App\Support\TrilhaConta::CREDITO,
                'detalhes' => array_filter([
                    'valor' => abs(round($amount, 2)),
                    'tipo' => $type,
                    'descricao' => $description,
                ], fn ($v) => $v !== null && $v !== ''),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao espelhar movimento de saldo na trilha da conta', ['erro' => $e->getMessage()]);
        }
    }

    /**
     * Quem responde por esta linha do ledger.
     *
     * Em requisição HTTP é o ator do `AccountContext`. Em job/scheduler não há ator — e é aí
     * que mora o estorno: a fonte falha depois, no worker, longe de quem pediu. Um crédito
     * sem ator devolveria dinheiro ao caixa sem devolver COTA a ninguém, e o membro pagaria
     * pela fonte que caiu. Por isso o crédito herda o ator do débito de mesma origem.
     */
    private function atorDaTransacao(float $amount, ?Model $source): ?int
    {
        if (app()->bound(\App\Support\AccountContext::class)) {
            return app(\App\Support\AccountContext::class)->actor()->id;
        }

        if ($amount <= 0 || $source === null) {
            return null;
        }

        return SaldoTransacao::where('source_type', get_class($source))
            ->where('source_id', $source->id)
            ->where('amount', '<', 0)
            ->whereNotNull('actor_user_id')
            ->latest('id')
            ->value('actor_user_id');
    }
}
