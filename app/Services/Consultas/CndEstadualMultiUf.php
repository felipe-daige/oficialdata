<?php

namespace App\Services\Consultas;

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Support\EscopoConsulta;
use App\Support\Uf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Separa a CND por UF sem alterar o endereço do alvo nem repetir as demais fontes. */
class CndEstadualMultiUf
{
    /**
     * Fontes cuja pergunta é "em quais estados?" e que por isso dividem o lote por UF.
     *
     * 🔴 Fonte única do seletor: o backend decide quem entra, e a tela LÊ esta lista
     * (`cnd-multiuf-chaves` no catálogo) em vez de repetir as chaves no JS. Quando as duas listas
     * eram escritas à mão, a própria ganhou o card antes do seletor — a UF vinha do endereço do
     * alvo, e um alvo de GO não tinha como pedir a CND de MT.
     *
     * A SELEÇÃO de UF é uma só por alvo (`cnd_estadual_ufs`) e vale para todas as fontes desta
     * lista que estiverem marcadas: o lote é fatiado por estado, e cada fatia leva as fontes
     * marcadas daquele estado. Duas listas de UF no mesmo alvo dariam dois recortes concorrentes
     * para a mesma pergunta.
     *
     * @var list<string>
     */
    public const CHAVES = ['cnd_estadual', 'cnd_estadual_propria'];

    public static function solicitada(array $fontes, array $alvos): bool
    {
        return array_intersect(self::CHAVES, $fontes) !== []
            && collect($alvos)->contains(fn ($a) => array_key_exists('cnd_estadual_ufs', $a));
    }

    public function grupos(array $fontes, array $alvos, Modo $modo): array
    {
        $entradas = [];
        $porUf = array_values(array_intersect(self::CHAVES, $fontes));
        $outras = array_values(array_diff($fontes, self::CHAVES));
        if ($outras !== []) {
            $entradas['outras'] = ['fontes' => $outras, 'alvos' => array_map(
                fn ($alvo) => ['_cnd_complemento_kit' => true] + $alvo, $alvos,
            )];
        }
        foreach ($alvos as $alvo) {
            $ufs = $alvo['cnd_estadual_ufs'] ?? [($alvo['uf'] ?? '')];
            foreach (array_unique(array_map([Uf::class, 'normalizar'], $ufs)) as $uf) {
                if (! Uf::valida($uf)) {
                    throw ValidationException::withMessages(['cnd_estadual_ufs' => 'Selecione ao menos uma UF válida para a CND Estadual.']);
                }
                $local = $alvo;
                $local['uf'] = $uf;
                $local[EscopoConsulta::CHAVE_ESCOLHIDOS] = array_values(array_unique([
                    ...($alvo[EscopoConsulta::CHAVE_ESCOLHIDOS] ?? []), 'uf',
                ]));
                $entradas[$uf]['fontes'] = $porUf;
                $entradas[$uf]['alvos'][] = $local;
            }
        }
        $grupos = [];
        foreach ($entradas as $uf => $entrada) {
            $matriz = app(AplicabilidadeMatriz::class)->montar($entrada['fontes'], collect($entrada['alvos']), $modo);
            if ($uf !== 'outras') {
                $linhas = $ordem = [];
                foreach ($entrada['alvos'] as $alvo) {
                    $chave = \App\Services\Consultas\Aplicabilidade\Matriz::chaveDe($alvo);
                    $aplicaveis = $matriz->fontesDe($alvo);
                    $exclusoes = $matriz->exclusoesDe($alvo);
                    // Uma fatia pode levar DUAS CNDs estaduais (revenda e própria), e elas não têm
                    // a mesma cobertura: a própria emite em 12 UFs, a paga em quase todas. Excluir
                    // em bloco — como fazia o `$aplicaveis = []` de quando havia uma fonte só —
                    // derrubaria a que funciona naquele estado junto com a que não funciona.
                    foreach ($porUf as $chaveCnd) {
                        if (! in_array($chaveCnd, $aplicaveis, true)) {
                            continue;
                        }
                        $registrada = app(FonteRegistry::class)->get($chaveCnd);
                        $fonte = $registrada === null ? null : app(CaminhoDiretoResolver::class)->efetiva($registrada, $alvo);
                        if ($fonte !== null && $fonte->aplicavelPara($alvo)) {
                            continue;
                        }
                        $aplicaveis = array_values(array_diff($aplicaveis, [$chaveCnd]));
                        $exclusoes[$chaveCnd] = ['motivo' => 'indisponivel', 'campos' => [], 'detalhe' => $fonte instanceof Contracts\FonteComDiagnostico
                            ? $fonte->motivoIndisponivel($alvo)
                            : \App\Support\NomeFonte::de($chaveCnd).' indisponível em '.$uf.'.'];
                    }
                    $linhas[$chave] = ['alvo' => $alvo, 'aplicaveis' => $aplicaveis, 'exclusoes' => $exclusoes];
                    $ordem[] = $chave;
                }
                $matriz = new \App\Services\Consultas\Aplicabilidade\Matriz($entrada['fontes'], $linhas, $ordem);
            }
            $grupos[$uf] = $matriz;
        }

        return $grupos;
    }

    /** Um único pool de cota para todas as UFs; usa o mesmo preço/franquia do executor. */
    public function cotar(User $user, array $grupos, callable $precificar): array
    {
        $precos = $alvos = $donos = $linhas = [];
        foreach ($grupos as $uf => $matriz) {
            $linhas[$uf] = ['uf' => $uf, 'total' => 0.0, 'cota' => 0, 'exclusoes' => $matriz->motivosDoBloqueio(), 'executa' => ! $matriz->vazia()];
            foreach ($matriz->alvosComFonte() as $alvo) {
                $i = count($precos);
                $precos[$i] = $precificar($matriz->fontesDe($alvo), $alvo);
                $alvos[$i] = $alvo;
                $donos[$i] = $uf;
            }
        }
        if ($precos === []) {
            throw ValidationException::withMessages(['cnd_estadual_ufs' => implode(' ', array_merge(...array_column($linhas, 'exclusoes')))]);
        }
        $orcamento = app(ExecutarLoteAvulsoService::class)->aplicarFranquia($user, $precos, alvos: $alvos);
        // Volume do mês (07/12/2026): posições na ordem das UFs, a mesma em que os lotes saem.
        $orcamento['precos_por_alvo'] = app(ExecutarLoteAvulsoService::class)
            ->aplicarVolume($user, $orcamento['precos_por_alvo'], $orcamento['cobertas'], $alvos)['precos_por_alvo'];
        foreach ($orcamento['precos_por_alvo'] as $i => $preco) {
            $linhas[$donos[$i]]['total'] += $preco['total'];
        }
        foreach ($orcamento['cobertas'] as $celula) {
            $linhas[$donos[(int) $celula['alvo']]]['cota']++;
        }
        foreach ($linhas as &$linha) {
            $linha['total'] = round($linha['total'], 2);
        }
        unset($linha);

        return ['total' => round(array_sum(array_column($linhas, 'total')), 2), 'linhas' => $linhas,
            'cota' => count($orcamento['cobertas']), 'quantidade' => count($precos),
            'unidades' => app(FranquiaCota::class)->unidadesPorEixo($user, $orcamento['cobertas'])];
    }

    /** Conta travada; lotes, débito, reservas e jobs database fazem commit juntos. */
    public function executar(User $user, array $grupos, array $opcoes, callable $precificar): array
    {
        $grupoId = hash('sha256', $user->id.':'.$opcoes['tab_id']);

        return Cache::lock('consulta:cnd-multiuf:'.$grupoId, 180)->block(3, function () use ($user, $grupos, $opcoes, $precificar, $grupoId) {
            return DB::transaction(function () use ($user, $grupos, $opcoes, $precificar, $grupoId) {
                $conta = $user->accountOwner()->ownedAccount;
                if ($conta) {
                    Account::whereKey($conta->id)->lockForUpdate()->firstOrFail();
                }
                $existente = ConsultaLote::where('user_id', $user->id)->where('resultado_resumo->cnd_multiuf->grupo', $grupoId)->orderBy('id')->first();
                if ($existente) {
                    return ['lote' => $existente, 'custo_total' => ConsultaLote::where('user_id', $user->id)
                        ->where('resultado_resumo->cnd_multiuf->grupo', $grupoId)->sum('creditos_cobrados'), 'recorrencia' => null, 'etapas' => []];
                }
                $cotacao = $this->cotar($user, $grupos, $precificar);
                if (! isset($opcoes['total_confirmado']) || (int) round($opcoes['total_confirmado'] * 100) !== (int) round($cotacao['total'] * 100)) {
                    throw ValidationException::withMessages(['cotacao' => 'O valor mudou. Confira novamente antes de confirmar.']);
                }
                $saldo = app(\App\Services\SaldoService::class);
                if (! $saldo->hasEnough($user, $cotacao['total'])) {
                    throw new Exceptions\SaldoInsuficiente($cotacao['total'], (float) $saldo->getBalance($user));
                }
                // O cap também é agregado: dividir em UFs não amplia a gratuidade disponível.
                if ($cotacao['total'] <= 0) {
                    $cap = app(\App\Services\PricingCatalogService::class)->gratuitoCapStatus($user, $cotacao['quantidade']);
                    if ($cap['bloqueado']) {
                        throw new Exceptions\CapGratuitoAtingido($cap);
                    }
                }
                $primeira = null;
                foreach ($grupos as $uf => $matriz) {
                    if ($matriz->vazia()) {
                        continue;
                    }
                    $opcoesUf = $opcoes;
                    $opcoesUf['tab_id'] = $uf === 'outras' ? $opcoes['tab_id'] : substr(hash('sha256', $grupoId.':'.$uf), 0, 36);
                    $opcoesUf['total_confirmado'] = $cotacao['linhas'][$uf]['total'];
                    // Só o pedido todo grátis já passou pelo cap. No pago, a parte grátis (o
                    // cadastro em `outras`) conta no executor, como qualquer lote misto.
                    $opcoesUf['cap_gratuito_verificado'] = $cotacao['total'] <= 0;
                    // `alvos`: cliente não entra no pivot do lote, e a rede precisa desenhar a UF
                    // antes de o job criar a linha de resultado (lote 994).
                    $opcoesUf['cnd_multiuf'] = ['grupo' => $grupoId, 'uf' => $uf, 'linhas' => array_values($cotacao['linhas']),
                        'alvos' => array_map([\App\Services\Consultas\Aplicabilidade\Matriz::class, 'chaveDe'], $matriz->alvosComFonte())];
                    $execucao = app(ExecutarLoteAvulsoService::class)->executar($user, $matriz, $opcoesUf);
                    $primeira ??= $execucao;
                }
                $primeira['custo_total'] = $cotacao['total'];

                return $primeira;
            });
        });
    }
}
