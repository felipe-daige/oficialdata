<?php

namespace App\Services\Consultas;

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\EixoFranquia;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Cota mensal do plano: quanto sobra e quais células de um lote ela cobre (escada 2026-10).
 *
 * `alocar()` só DECIDE; `reservar()` grava e precisa rodar na mesma transação do débito do lote,
 * com a conta travada — dois lotes simultâneos não podem gastar a mesma última unidade.
 */
class FranquiaCota
{
    public function __construct(private readonly EntitlementService $ent) {}

    public function limite(User $user, string $eixo): ?int
    {
        return match ($eixo) {
            EixoFranquia::CONSULTAS => $this->ent->consultasInclusasDia($user) ?? $this->ent->consultasInclusasMes($user),
            EixoFranquia::CARTORIO => $this->ent->cartorioInclusoDia($user),
            EixoFranquia::CERTIDOES => $this->ent->certidoesInclusasMes($user),
            EixoFranquia::PROTESTO_DIVIDA => $this->ent->protestoDividaInclusoMes($user),
            EixoFranquia::LOCALIZACAO => $this->ent->localizacaoInclusasDia($user) ?? $this->ent->localizacaoInclusasMes($user),
            EixoFranquia::CREDITO => $this->ent->creditoInclusasMes($user),
            default => null,
        };
    }

    /** Unidades livres agora. Localização ilimitada = o que sobra do teto do DIA (São Paulo). */
    public function restante(User $user, string $eixo): int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null) {
            return 0;
        }
        if ($eixo === EixoFranquia::LOCALIZACAO && $this->ent->localizacaoIlimitada($user)) {
            $teto = (int) ($this->ent->localizacaoTetoDia($user) ?? 0);

            return max(0, $teto - $this->usado($conta->id, $eixo, self::inicioDoDia()));
        }
        $limite = $this->limite($user, $eixo);
        $desde = $this->janelaDiaria($user, $eixo) ? self::inicioDoDia() : self::inicioDoCiclo($user->accountOwner());

        return $limite === null ? 0 : max(0, $limite - $this->usado($conta->id, $eixo, $desde));
    }

    /**
     * A cota deste eixo zera à meia-noite de São Paulo (cota diária, 08/12/2026)? Cartório sempre;
     * consultas e localização quando o plano vende cota diária. O resto segue o ciclo da assinatura.
     * (O Ilimitado conta o dia por conta própria, em `restante()`.)
     */
    public function janelaDiaria(User $user, string $eixo): bool
    {
        return match ($eixo) {
            EixoFranquia::CARTORIO => true,
            EixoFranquia::CONSULTAS => $this->ent->consultasInclusasDia($user) !== null,
            EixoFranquia::LOCALIZACAO => $this->ent->localizacaoInclusasDia($user) !== null,
            default => false,
        };
    }

    /** Fotografia para orçamento; não aloca nem reserva unidades. */
    public function situacao(User $user, string $fonte): array
    {
        [$ordinarias, $investigativo, $cartorio, $diaria] = $this->modos($user);
        $eixo = EixoFranquia::de($fonte, $ordinarias, $investigativo, $cartorio, $diaria);
        $unidades = EixoFranquia::unidades($fonte, $ordinarias, $investigativo);
        $limite = $eixo === null ? null : $this->limite($user, $eixo);
        $restante = $eixo === null ? null : $this->restante($user, $eixo);
        $ilimitada = $eixo === EixoFranquia::LOCALIZACAO && $this->ent->localizacaoIlimitada($user);
        $owner = $user->accountOwner();
        $trial = $owner->hasActiveTrial() && \App\Support\TrialOferta::ehManual($owner->trial_source)
            && ! ($owner->subscription?->vigente() && $owner->subscription?->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO);

        return [
            'status' => match (true) {
                $eixo === null => 'fonte_fora_da_cota',
                ! $ilimitada && ($limite === null || $limite <= 0) => 'plano_sem_cota',
                $restante === 0 => 'esgotada',
                $restante < $unidades => 'insuficiente',
                default => 'disponivel',
            },
            'eixo' => $eixo,
            'limite' => $limite,
            'restante' => $restante,
            'unidades_necessarias' => $unidades,
            'origem' => $trial ? 'trial' : 'plano',
        ];
    }

    /** O Ilimitado bateu o uso justo do dia? Falso para qualquer outro plano. */
    public function usoJustoEsgotado(User $user): bool
    {
        return $this->ent->localizacaoIlimitada($user) && $this->restante($user, EixoFranquia::LOCALIZACAO) === 0;
    }

    /** Meia-noite de HOJE em São Paulo, em UTC — o ledger grava `now()` do Laravel (UTC). */
    public static function inicioDoDia(): CarbonInterface
    {
        return now('America/Sao_Paulo')->startOfDay()->utc();
    }

    /**
     * Reserva UMA célula fora de lote (tela de investigação). Devolve o id da linha do ledger para
     * o estorno, ou `null` quando a célula não cabe em cota nenhuma.
     */
    public function reservarUma(User $user, string $fonte, string $alvo, ?int $loteId = null): ?int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null) {
            return null;
        }

        return DB::transaction(function () use ($user, $conta, $fonte, $alvo, $loteId) {
            Account::whereKey($conta->id)->lockForUpdate()->first();
            [$ordinarias, $investigativo, $cartorio, $diaria] = $this->modos($user);
            $eixo = EixoFranquia::de($fonte, $ordinarias, $investigativo, $cartorio, $diaria);
            $unidades = EixoFranquia::unidades($fonte, $ordinarias, $investigativo);
            if ($eixo === null || $this->restante($user, $eixo) < $unidades) {
                return null;
            }

            return FranquiaConsumoRegistro::create([
                'account_id' => $conta->id, 'eixo' => $eixo, 'unidades' => $unidades,
                'fonte_chave' => $fonte, 'alvo_chave' => mb_substr($alvo, 0, 120),
                'consulta_lote_id' => $loteId, 'created_at' => now(),
            ])->id;
        });
    }

    /**
     * A busca processual nacional da API cabe na cota de consultas? Uma busca = 1 unidade, seja
     * qual for o número de tribunais (docs/plataforma/api/busca-processual-nacional.md §3).
     */
    public function cabeBusca(User $user): bool
    {
        return $this->buscaUsaCota($user) && $this->restante($user, EixoFranquia::CONSULTAS) >= 1;
    }

    /**
     * A busca nacional fica FORA da cota DIÁRIA (09/12/2026): uma busca passa por dezenas de
     * tribunais, e a unidade do dia (R$ 49 ÷ 300 ≈ R$ 0,16) não paga o TJBA PJe. Na cota mensal de
     * acordo a unidade vale reais, e a busca segue gastando uma.
     */
    public function buscaUsaCota(User $user): bool
    {
        return ! $this->janelaDiaria($user, EixoFranquia::CONSULTAS);
    }

    /**
     * Reserva a UMA unidade da busca nacional: uma linha só, com `fonte_chave` próprio — nunca a de
     * um tribunal, para o estorno por fonte (`estornarFontes`) não devolvê-la quando um tribunal
     * falha e os outros entregam. Quem a devolve é o fechamento da busca, se nada entregou.
     */
    public function reservarBusca(User $user, string $alvo, int $loteId): ?int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null) {
            return null;
        }

        return DB::transaction(function () use ($user, $conta, $alvo, $loteId) {
            Account::whereKey($conta->id)->lockForUpdate()->first();
            if (! $this->cabeBusca($user)) {
                return null;
            }

            return FranquiaConsumoRegistro::create([
                'account_id' => $conta->id, 'eixo' => EixoFranquia::CONSULTAS, 'unidades' => 1,
                'fonte_chave' => \App\Support\Api\PrecoBuscaNacional::CHAVE_COTA,
                'alvo_chave' => mb_substr($alvo, 0, 120),
                'consulta_lote_id' => $loteId, 'created_at' => now(),
            ])->id;
        });
    }

    public function estornarRegistro(?int $id): void
    {
        if ($id !== null) {
            FranquiaConsumoRegistro::whereKey($id)->whereNull('estornado_em')->update(['estornado_em' => now()]);
        }
    }

    /** @return array{0: bool, 1: bool, 2: bool, 3: bool} [escada ordinária, investigativo, cartório na cota, cota diária] */
    private function modos(User $user): array
    {
        $caps = \App\Support\Planos\EscadaPlanos::caps($user);

        return [
            \App\Support\Planos\EscadaPlanos::ativa($user),
            \App\Support\Planos\EscadaPlanos::investigativo($user),
            \App\Support\Planos\EscadaPlanos::cartorioNaCota($caps),
            \App\Support\Planos\EscadaPlanos::diaria($caps),
        ];
    }

    public function usado(int $accountId, string $eixo, CarbonInterface $desde): int
    {
        return (int) FranquiaConsumoRegistro::query()
            ->where('account_id', $accountId)
            ->where('eixo', $eixo)
            ->whereNull('estornado_em')
            ->where('created_at', '>=', $desde)
            ->sum('unidades');
    }

    /**
     * @param  list<array{alvo:string, fonte:string}>  $celulas  em ordem de prioridade
     * @return array<string, bool> `"{alvo}|{fonte}" => coberta`
     */
    public function alocar(User $user, array $celulas): array
    {
        $restante = [];
        foreach (EixoFranquia::TODOS as $eixo) {
            $restante[$eixo] = $this->restante($user, $eixo);
        }

        [$ordinarias, $investigativo, $cartorio, $diaria] = $this->modos($user);
        $resultado = [];
        // 1 busca = 1 da cota (10/11/2026): a primeira célula da busca do alvo decide pelo grupo.
        $buscas = [];
        foreach ($celulas as $celula) {
            $eixo = EixoFranquia::de($celula['fonte'], $ordinarias, $investigativo, $cartorio, $diaria);
            $unidades = EixoFranquia::unidades($celula['fonte'], $ordinarias, $investigativo);
            $busca = self::daBusca($celula['fonte'], $eixo) ? $celula['alvo'] : null;
            if ($busca !== null && array_key_exists($busca, $buscas)) {
                $resultado[$celula['alvo'].'|'.$celula['fonte']] = $buscas[$busca];

                continue;
            }
            $cabe = $eixo !== null && $restante[$eixo] >= $unidades;

            if ($cabe) {
                $restante[$eixo] -= $unidades;
            }
            if ($busca !== null) {
                $buscas[$busca] = $cabe;
            }

            $resultado[$celula['alvo'].'|'.$celula['fonte']] = $cabe;
        }

        return $resultado;
    }

    /**
     * A célula pertence à busca processual de preço único? Então ela e os outros tribunais do mesmo
     * alvo, no mesmo pedido, gastam UMA unidade (Felipe, 10/11/2026).
     */
    private static function daBusca(string $fonte, ?string $eixo): bool
    {
        return $eixo === EixoFranquia::CONSULTAS && \App\Support\Consultas\BuscaProcessual::abrange($fonte);
    }

    /**
     * Unidades que um conjunto de células cobertas consome — a busca processual do alvo conta 1.
     *
     * @param  list<array{alvo:string, fonte:string}>  $cobertas
     */
    public function unidades(User $user, array $cobertas): int
    {
        [$ordinarias, $investigativo, $cartorio, $diaria] = $this->modos($user);
        $buscas = [];
        $total = 0;
        foreach ($cobertas as $celula) {
            $eixo = EixoFranquia::de($celula['fonte'], $ordinarias, $investigativo, $cartorio, $diaria);
            if ($eixo === null) {
                continue;
            }
            if (self::daBusca($celula['fonte'], $eixo)) {
                if (isset($buscas[$celula['alvo']])) {
                    continue;
                }
                $buscas[$celula['alvo']] = true;
            }
            $total += EixoFranquia::unidades($celula['fonte'], $ordinarias, $investigativo);
        }

        return $total;
    }

    /**
     * Estorna a cota das fontes dadas, dentro das linhas já filtradas pelo chamador (lote + alvo, ou
     * ids de um pedido). Na busca processual a unidade é do GRUPO: se a linha que a carrega volta e
     * outro tribunal do mesmo alvo segue entregue, a unidade passa para ele — a cota só volta
     * quando a busca inteira falhou.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<FranquiaConsumoRegistro>  $linhas
     * @param  list<string>  $fontes
     */
    public function estornarFontes(\Illuminate\Database\Eloquent\Builder $linhas, array $fontes): void
    {
        if ($fontes === []) {
            return;
        }

        DB::transaction(function () use ($linhas, $fontes) {
            $vivas = (clone $linhas)->whereNull('estornado_em')->lockForUpdate()->get();
            $estornar = $vivas->whereIn('fonte_chave', $fontes);
            foreach ($estornar as $linha) {
                if ((int) $linha->unidades < 1 || ! self::daBusca((string) $linha->fonte_chave, $linha->eixo)) {
                    continue;
                }
                $herdeira = $vivas->first(fn (FranquiaConsumoRegistro $v) => $v->id !== $linha->id
                    && $v->alvo_chave === $linha->alvo_chave
                    && $v->consulta_lote_id === $linha->consulta_lote_id
                    && (int) $v->unidades === 0
                    && ! in_array($v->fonte_chave, $fontes, true)
                    && self::daBusca((string) $v->fonte_chave, $v->eixo));
                if ($herdeira !== null) {
                    $herdeira->update(['unidades' => $linha->unidades]);
                    $herdeira->unidades = $linha->unidades;
                    $linha->update(['unidades' => 0]);
                }
            }
            if ($estornar->isNotEmpty()) {
                FranquiaConsumoRegistro::whereIn('id', $estornar->pluck('id'))->update(['estornado_em' => now()]);
            }
        });
    }

    /** @param  list<array{alvo:string, fonte:string}>  $cobertas */
    public function reservar(User $user, int $loteId, array $cobertas): int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null || $cobertas === []) {
            return 0;
        }

        return DB::transaction(function () use ($user, $conta, $loteId, $cobertas) {
            Account::whereKey($conta->id)->lockForUpdate()->first();

            // Reconfere SOB a trava: `alocar()` rodou antes, sem lock, e outro lote pode ter
            // gastado as últimas unidades no meio. O ledger nunca passa do limite; a célula que
            // perdeu a corrida já saiu a R$ 0 no preço (vazamento limitado, aceito — ver plano).
            $restante = [];
            foreach (EixoFranquia::TODOS as $eixo) {
                $restante[$eixo] = $this->restante($user, $eixo);
            }

            [$ordinarias, $investigativo, $cartorio, $diaria] = $this->modos($user);
            $gravadas = 0;
            // Mesma regra do `alocar()`: os tribunais seguintes da busca do alvo gravam 0 unidade.
            $buscas = [];
            foreach ($cobertas as $celula) {
                $eixo = EixoFranquia::de($celula['fonte'], $ordinarias, $investigativo, $cartorio, $diaria);
                $unidades = EixoFranquia::unidades($celula['fonte'], $ordinarias, $investigativo);
                $busca = self::daBusca($celula['fonte'], $eixo) ? $celula['alvo'] : null;
                if ($busca !== null && array_key_exists($busca, $buscas)) {
                    if (! $buscas[$busca]) {
                        continue;
                    }
                    $unidades = 0;
                } else {
                    $cabe = $eixo !== null && $restante[$eixo] >= $unidades;
                    if ($busca !== null) {
                        $buscas[$busca] = $cabe;
                    }
                    if (! $cabe) {
                        continue;
                    }
                    $restante[$eixo] -= $unidades;
                }
                $gravadas++;

                FranquiaConsumoRegistro::create([
                    'account_id' => $conta->id,
                    'eixo' => $eixo,
                    'unidades' => $unidades,
                    'fonte_chave' => $celula['fonte'],
                    'alvo_chave' => $celula['alvo'],
                    'consulta_lote_id' => $loteId ?: null,
                    'created_at' => now(),
                ]);
            }

            return $gravadas;
        });
    }

    /**
     * Início do ciclo vigente — ancorado no dia da RENOVAÇÃO, não no dia 1º (movido de
     * `FranquiaConsumo::inicioDoCiclo`, que passa a delegar para cá).
     */
    public static function inicioDoCiclo(User $dono): CarbonInterface
    {
        if ($dono->hasActiveTrial() && \App\Support\TrialOferta::ehManual($dono->trial_source)) {
            return $dono->trial_started_at->copy();
        }
        $assinatura = $dono->subscription;

        // 🔴 `renova_em` é ÂNCORA (o dia do mês), não "fim do ciclo de um mês" (fix #3,
        // 2026-09-30): a anual grava `renova_em = +1 ano`, e `renova_em - 1 mês` punha o início
        // 11 meses à frente — `usado()` dava 0 para sempre, cota ilimitada. E um `renova_em` que
        // ficou no passado congelava o ciclo, acumulando uso de vários meses num só. Daqui, o
        // início é sempre o mês inteiro mais recente contado da âncora: ≤ agora < início + 1 mês.
        $ancora = ($assinatura?->renova_em ?? $assinatura?->iniciada_em)?->copy();

        if ($ancora === null) {
            return now()->startOfMonth();
        }

        $agora = now();
        // NoOverflow: âncora no dia 31 vira dia 28/30 nos meses curtos, sem pular para o seguinte.
        $mes = fn (int $k) => $ancora->copy()->addMonthsNoOverflow($k);

        $k = 0;
        while ($mes($k)->gt($agora)) {
            $k--;
        }
        while ($mes($k + 1)->lte($agora)) {
            $k++;
        }

        return $mes($k);
    }
}
