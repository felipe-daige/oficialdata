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
            EixoFranquia::ESPECIAIS => $this->ent->especiaisInclusasMes($user),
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
        if ($eixo === EixoFranquia::ESPECIAIS && $this->tetoDoTrialAtingido($user)) {
            return 0;
        }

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

    /**
     * Unidades livres de todos os eixos, para alocar vários conjuntos com uma leitura só.
     *
     * @return array<string, int>
     */
    public function restantes(User $user): array
    {
        $restante = [];
        foreach (EixoFranquia::TODOS as $eixo) {
            $restante[$eixo] = $this->restante($user, $eixo);
        }

        return $restante;
    }

    /** O teto diário de um plano com uso justo foi atingido? */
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

    private function consumosAtivos(int $accountId): \Illuminate\Database\Eloquent\Builder
    {
        return FranquiaConsumoRegistro::query()->where('account_id', $accountId)->whereNull('estornado_em');
    }

    /**
     * Soma os medidores em uma leitura, com o início de cada janela definido pelo plano.
     *
     * @param  array<string, CarbonInterface>  $inicios
     * @return array<string, int>
     */
    public function usadosPorEixo(int $accountId, array $inicios): array
    {
        if (! $inicios) {
            return [];
        }

        return $this->consumosAtivos($accountId)
            ->where(function ($janelas) use ($inicios) {
                foreach ($inicios as $eixo => $inicio) {
                    $janelas->orWhere(fn ($q) => $q->where('eixo', $eixo)->where('created_at', '>=', $inicio));
                }
            })
            ->groupBy('eixo')->selectRaw('eixo, sum(unidades) as total')
            ->pluck('total', 'eixo')->map(fn ($total) => (int) $total)->all();
    }

    public function usado(int $accountId, string $eixo, CarbonInterface $desde): int
    {
        return (int) $this->consumosAtivos($accountId)
            ->where('eixo', $eixo)
            ->where('created_at', '>=', $desde)
            ->sum('unidades');
    }

    /**
     * @param  list<array{alvo:string, fonte:string}>  $celulas  em ordem de prioridade
     * @return array<string, bool> `"{alvo}|{fonte}" => coberta`
     */
    public function alocar(User $user, array $celulas, ?array $restante = null): array
    {
        // `$restante` já lido: a vitrine de kits aloca um kit por vez e leria as mesmas cotas a
        // cada card (`restantes()`). Cópia local, então quem passa não vê o desconto.
        $restante ??= $this->restantes($user);

        [$ordinarias, $investigativo, $cartorio, $diaria] = $this->modos($user);
        $verba = $this->verbaEspeciaisTrial($user);
        $resultado = [];
        $blocos = [];
        foreach ($celulas as $celula) {
            $eixo = EixoFranquia::de($celula['fonte'], $ordinarias, $investigativo, $cartorio, $diaria);
            $unidades = EixoFranquia::unidades($celula['fonte'], $ordinarias, $investigativo);
            $bloco = self::blocoDaBusca($celula, $eixo, $blocos);
            if ($bloco !== null && $bloco['cabe'] !== null) {
                $resultado[$celula['alvo'].'|'.$celula['fonte']] = $bloco['cabe'];

                continue;
            }
            $cabe = $eixo !== null && $restante[$eixo] >= $unidades && self::cabeNaVerba($eixo, $celula['fonte'], $unidades, $verba);

            if ($cabe) {
                $restante[$eixo] -= $unidades;
            }
            if ($bloco !== null) {
                $blocos[$celula['alvo']]['cabe'] = $cabe;
            }

            $resultado[$celula['alvo'].'|'.$celula['fonte']] = $cabe;
        }

        return $resultado;
    }

    /**
     * Teto de CUSTO NOSSO das especiais no trial manual (Felipe, 16/12/2026): o teste tem as 75 do
     * Escritório, mas ao somar `planos.cota_diaria.teto_custo_especiais_trial` (R$ 30) de custo de
     * provedor elas travam, e o card mostra "Limite do teste". Custo estimado pelo ledger (unidades ×
     * custo da fonte), na hora da reserva, sem esperar o provedor. Localização custa 0 (ponte fixa).
     * `null` fora do trial manual.
     */
    public function verbaEspeciaisTrial(User $user): ?float
    {
        $dono = $user->accountOwner();
        $teto = config('planos.cota_diaria.teto_custo_especiais_trial');
        $conta = $dono->ownedAccount;
        if (! is_numeric($teto) || $conta === null || ! $dono->hasActiveTrial() || ! \App\Support\TrialOferta::ehManual($dono->trial_source)
            || ($dono->subscription?->vigente() && $dono->subscription?->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO)) {
            return null;
        }
        $gasto = FranquiaConsumoRegistro::where('account_id', $conta->id)->where('eixo', EixoFranquia::ESPECIAIS)
            ->whereNull('estornado_em')->where('created_at', '>=', self::inicioDoCiclo($dono))
            ->get(['fonte_chave', 'unidades'])
            ->sum(fn (FranquiaConsumoRegistro $r) => (int) $r->unidades * self::custoEspecial((string) $r->fonte_chave));

        return round((float) $teto - $gasto, 2);
    }

    public function tetoDoTrialAtingido(User $user): bool
    {
        $verba = $this->verbaEspeciaisTrial($user);

        return $verba !== null && $verba <= 0.0;
    }

    private static function custoEspecial(string $chave): float
    {
        return (float) (config("advocacia.custo_maximo.{$chave}") ?? \App\Support\Consultas\CustoFonte::de($chave) ?? 0.0);
    }

    /** Especial do trial entra enquanto ainda há verba; a última pode passar um pouco do teto. */
    private static function cabeNaVerba(?string $eixo, string $fonte, int $unidades, ?float &$verba): bool
    {
        if ($eixo !== EixoFranquia::ESPECIAIS || $verba === null) {
            return true;
        }
        if ($verba <= 0.0) {
            return false;
        }
        $verba -= $unidades * self::custoEspecial($fonte);

        return true;
    }

    /** Quantos tribunais do mesmo alvo, no mesmo pedido, cabem em 1 consulta da cota (Felipe, 16/12/2026). */
    public static function tribunaisPorConsulta(): int
    {
        return max(1, (int) config('planos.cota_diaria.tribunais_por_consulta', 5));
    }

    /**
     * Em que pé está o bloco de tribunais desta célula: `null` = a célula não é da busca processual;
     * `cabe` nulo = ela abre um bloco novo e é quem paga a unidade; senão segue a decisão do bloco.
     *
     * @param  array{alvo:string, fonte:string}  $celula
     * @param  array<string, array{n:int, cabe:?bool}>  $blocos  estado por alvo, atualizado aqui
     * @return array{n:int, cabe:?bool}|null
     */
    private static function blocoDaBusca(array $celula, ?string $eixo, array &$blocos): ?array
    {
        if (! self::daBusca($celula['fonte'], $eixo)) {
            return null;
        }
        $n = $blocos[$celula['alvo']]['n'] ?? 0;
        $cabe = $n % self::tribunaisPorConsulta() === 0 ? null : $blocos[$celula['alvo']]['cabe'];

        return $blocos[$celula['alvo']] = ['n' => $n + 1, 'cabe' => $cabe];
    }

    /**
     * A célula pertence à busca processual de preço único? Então ela e os outros tribunais do mesmo
     * alvo, no mesmo pedido, gastam 1 unidade a cada {@see tribunaisPorConsulta}. Era UMA unidade para
     * qualquer quantidade (10/11/2026), e os 47 tribunais da cota saíam por 1 consulta.
     */
    private static function daBusca(string $fonte, ?string $eixo): bool
    {
        return $eixo === EixoFranquia::CONSULTAS && \App\Support\Consultas\BuscaProcessual::abrange($fonte);
    }

    /**
     * Unidades que um conjunto de células cobertas consome; a busca processual do alvo conta por bloco.
     *
     * @param  list<array{alvo:string, fonte:string}>  $cobertas
     */
    public function unidades(User $user, array $cobertas): int
    {
        return array_sum($this->unidadesPorEixo($user, $cobertas));
    }

    /** @return array<string, int> Consumo do pedido por cota, já agrupado por bloco e por alvo. */
    public function unidadesPorEixo(User $user, array $cobertas): array
    {
        if ($cobertas === []) {
            return [];
        }
        [$ordinarias, $investigativo, $cartorio, $diaria] = $this->modos($user);
        $blocos = [];
        $total = [];
        foreach ($cobertas as $celula) {
            $eixo = EixoFranquia::de($celula['fonte'], $ordinarias, $investigativo, $cartorio, $diaria);
            if ($eixo === null) {
                continue;
            }
            $bloco = self::blocoDaBusca($celula, $eixo, $blocos);
            if ($bloco !== null) {
                if ($bloco['cabe'] !== null) {
                    continue;
                }
                $blocos[$celula['alvo']]['cabe'] = true;
            }
            $total[$eixo] = ($total[$eixo] ?? 0) + EixoFranquia::unidades($celula['fonte'], $ordinarias, $investigativo);
        }

        return $total;
    }

    /**
     * Estorna a cota das fontes dadas, dentro das linhas já filtradas pelo chamador (lote + alvo, ou
     * ids de um pedido). Na busca processual a unidade é do BLOCO: depois do estorno, os tribunais que
     * seguem entregues somam 1 unidade a cada {@see tribunaisPorConsulta}, nunca mais do que já
     * somavam. A linha que carregava a unidade e caiu a passa para uma que ficou.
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
            $buscas = $vivas->filter(fn (FranquiaConsumoRegistro $v) => self::daBusca((string) $v->fonte_chave, $v->eixo))
                ->groupBy(fn (FranquiaConsumoRegistro $v) => $v->consulta_lote_id.'|'.$v->alvo_chave);
            foreach ($buscas as $linhasDaBusca) {
                [$caem, $ficam] = $linhasDaBusca->partition(fn ($v) => in_array($v->fonte_chave, $fontes, true));
                if ($caem->isEmpty()) {
                    continue;
                }
                $antes = (int) $linhasDaBusca->sum('unidades');
                $peso = max(1, (int) $linhasDaBusca->max('unidades'));
                $depois = min($antes, $peso * (int) ceil($ficam->count() / self::tribunaisPorConsulta()));
                self::distribuir($ficam->sortByDesc('unidades')->values(), $depois, $peso);
                self::distribuir($caem->sortByDesc('unidades')->values(), $antes - $depois, $peso);
            }
            if ($estornar->isNotEmpty()) {
                FranquiaConsumoRegistro::whereIn('id', $estornar->pluck('id'))->update(['estornado_em' => now()]);
            }
        });
    }

    /**
     * Reescreve as unidades das linhas, na ordem recebida, até somar `$total`.
     *
     * @param  \Illuminate\Support\Collection<int, FranquiaConsumoRegistro>  $linhas
     */
    private static function distribuir(\Illuminate\Support\Collection $linhas, int $total, int $peso): void
    {
        foreach ($linhas as $linha) {
            $unidades = min($peso, max(0, $total));
            $total -= $unidades;
            if ((int) $linha->unidades !== $unidades) {
                $linha->update(['unidades' => $unidades]);
            }
        }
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
            $verba = $this->verbaEspeciaisTrial($user);

            [$ordinarias, $investigativo, $cartorio, $diaria] = $this->modos($user);
            $gravadas = 0;
            // Mesma regra do `alocar()`: os tribunais seguintes do bloco do alvo gravam 0 unidade.
            $blocos = [];
            foreach ($cobertas as $celula) {
                $eixo = EixoFranquia::de($celula['fonte'], $ordinarias, $investigativo, $cartorio, $diaria);
                $unidades = EixoFranquia::unidades($celula['fonte'], $ordinarias, $investigativo);
                $bloco = self::blocoDaBusca($celula, $eixo, $blocos);
                if ($bloco !== null && $bloco['cabe'] !== null) {
                    if (! $bloco['cabe']) {
                        continue;
                    }
                    $unidades = 0;
                } else {
                    $cabe = $eixo !== null && $restante[$eixo] >= $unidades && self::cabeNaVerba($eixo, $celula['fonte'], $unidades, $verba);
                    if ($bloco !== null) {
                        $blocos[$celula['alvo']]['cabe'] = $cabe;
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
