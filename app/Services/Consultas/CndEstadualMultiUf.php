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
    public static function solicitada(array $fontes, array $alvos): bool
    {
        return in_array('cnd_estadual', $fontes, true)
            && collect($alvos)->contains(fn ($a) => array_key_exists('cnd_estadual_ufs', $a));
    }

    public function grupos(array $fontes, array $alvos, Modo $modo): array
    {
        $entradas = [];
        $outras = array_values(array_diff($fontes, ['cnd_estadual']));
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
                $entradas[$uf]['fontes'] = ['cnd_estadual'];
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
                    $fonte = app(CaminhoDiretoResolver::class)->efetiva(app(FonteRegistry::class)->get('cnd_estadual'), $alvo);
                    if (in_array('cnd_estadual', $aplicaveis, true) && ! $fonte->aplicavelPara($alvo)) {
                        $aplicaveis = [];
                        $exclusoes['cnd_estadual'] = ['motivo' => 'indisponivel', 'campos' => [], 'detalhe' => $fonte instanceof Contracts\FonteComDiagnostico
                            ? $fonte->motivoIndisponivel($alvo) : "CND Estadual indisponível em {$uf}."];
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
            'cota' => count($orcamento['cobertas']), 'quantidade' => count($precos)];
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
                    $opcoesUf['cap_gratuito_verificado'] = true;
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
