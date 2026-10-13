<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/** R1 opcional: empresas diretas, sem recursão, crédito ou mistura com o alvo. */
class AprofundamentoEmpresas
{
    public function precificar(User $owner, array $ufs, int $quantidade): array
    {
        // Sede só será conhecida após identificar as participações. Reserva o maior custo
        // das sedes possíveis, mantendo a cobertura judicial exclusivamente nas UFs escolhidas.
        $custos = [];
        foreach (explode(',', 'AC,AL,AM,AP,BA,CE,DF,ES,GO,MA,MG,MS,MT,PA,PB,PE,PI,PR,RJ,RN,RO,RR,RS,SC,SE,SP,TO') as $uf) {
            $cotacao = app(RelatorioPedidoService::class)->precificar($owner, 'PJ', $ufs, $uf, 'essencial', conservador: true);
            // Empresas viram seções do mesmo PDF; a reserva de montagem/IA entra uma vez no pai.
            $reserva = data_get($cotacao, 'reserva_operacional.aplicada', false)
                ? (float) data_get($cotacao, 'reserva_operacional.total', 0) : 0;
            $custos[] = max(0, $cotacao['custo_estimado'] - $reserva);
        }
        $custo = max($custos);
        $bruto = (float) config('relatorios.aprofundamento.preco_empresa', 9.90);
        $total = $bruto;
        if (AcordoComercial::corporativoAssinado((int) $owner->id)) {
            $total = $custo;
        } elseif (($margem = app(EntitlementService::class)->margemAvulsa($owner)) !== null) {
            $total = $margem['tipo'] === 'desconto' ? $bruto * (1 - (float) $margem['valor'] / 100)
                : min($bruto, $custo * (1 + (float) $margem['valor'] / 100));
        }
        if (\App\Support\Planos\EscadaPlanos::ativa($owner)) {
            $desconto = (float) (\App\Support\Planos\EscadaPlanos::caps($owner)['desconto_relatorios_pct'] ?? 0);
            $total = max(round($bruto * (1 - $desconto / 100), 2), \App\Support\Planos\EscadaPlanos::comImpostos($custo));
        }

        $unitario = round(max($total, $custo), 2);

        return ['quantidade' => $quantidade, 'unitario' => $unitario, 'bruto' => round($bruto * $quantidade, 2),
            'total' => round($unitario * $quantidade, 2), 'custo_estimado' => round($custo * $quantidade, 2)];
    }

    public static function ids(RelatorioPedido $pedido): array
    {
        $ids = [];
        foreach ((array) data_get($pedido->composicao, 'aprofundamento.empresas', []) as $empresa) {
            foreach ((array) ($empresa['lotes'] ?? []) as $lotes) {
                $ids = array_merge($ids, $lotes);
            }
        }

        return array_values(array_unique($ids));
    }

    public function selecionar(array $dados, int $limite, string $alvo): array
    {
        return array_values(array_filter(app(ExecutarRelatorioBens::class)->empresasSelecionadas($dados, $limite + 1),
            fn ($e) => Documento::normalizar($e['cnpj'] ?? $e['documento'] ?? '') !== $alvo));
    }

    /** Retomável: usa o mesmo pedido e lotes a R$ 0; nenhum pedido filho no histórico. */
    public function executar(RelatorioPedido $pedido): bool
    {
        $limite = (int) data_get($pedido->composicao, 'opcoes.aprofundar_empresas', 0);
        if ($limite === 0 || ! in_array($pedido->tipo, ['essencial', 'completo'], true)) {
            return true;
        }
        $comp = (array) $pedido->composicao;
        if (! isset($comp['aprofundamento'])) {
            $dados = GerarRelatorioJob::dadosDosLotes($pedido->lotesDa('identificacao'));
            $empresas = array_slice($this->selecionar($dados, $limite, $pedido->documento), 0, $limite);
            $comp['aprofundamento'] = ['iniciado_em' => now()->toIso8601String(), 'empresas' => $empresas];
            $pedido->update(['composicao' => $comp]);
        }
        $lotes = app(LoteRelatorio::class);
        $composicao = app(ComposicaoEssencial::class);
        $alvos = app(AlvoRelatorio::class);
        $registry = app(FonteRegistry::class);
        $expirou = now()->diffInMinutes(\Carbon\Carbon::parse($comp['aprofundamento']['iniciado_em']), true)
            >= (int) config('relatorios.etapa_timeout_min', 30);
        $pendente = false;
        foreach ($comp['aprofundamento']['empresas'] as $i => &$empresa) {
            $documento = Documento::normalizar($empresa['cnpj'] ?? $empresa['documento']);
            $etapa = 'empresa-'.$i;
            if (empty($empresa['lotes'])) {
                $alvo = $alvos->resolver(User::findOrFail($pedido->user_id), $documento, 'PJ', $empresa['razao_social'] ?? null, $pedido->finalidade);
                $contexto = clone $pedido;
                $contexto->documento = $documento;
                $contexto->tipo_pessoa = 'PJ';
                $contexto->alvo_tipo = $alvo['tipo'];
                $contexto->alvo_id = $alvo['id'];
                $contexto->dados_identificacao = ['nome' => $empresa['razao_social'] ?? '', 'uf' => $empresa['uf'] ?? null,
                    'municipio' => $empresa['municipio'] ?? null, 'situacao' => $empresa['situacao_cadastral'] ?? null];
                $ufs = (array) $pedido->ufs ?: [$empresa['uf'] ?? 'SP'];
                $principal = $composicao->principal('PJ', $empresa['uf'] ?? 'SP', $ufs);
                $processos = [];
                $federais = [];
                foreach ($ufs as $uf) {
                    $novasFederais = array_values(array_diff($composicao->processosFederais($uf, 'PJ'), $federais));
                    $federais = array_values(array_unique(array_merge($federais, $novasFederais)));
                    $processos[$uf] = array_values(array_unique(array_merge($composicao->processosDaUf($uf, 'PJ'), $novasFederais)));
                }
                $empresa['indisponiveis'] = $composicao->indisponiveis();
                $empresa['principal'] = $principal;
                $empresa['processos'] = $processos;
                $empresa['lotes'] = ['principal' => [], 'processos' => [], 'expansao' => []];
                foreach ($principal as $uf => $fontes) {
                    $empresa['lotes']['principal'][] = $lotes->abrir($pedido, $alvos->montar($contexto, $uf), array_values(array_unique(array_merge($uf === array_key_first($principal) ? ['cadastro'] : [], $fontes))), $etapa)->id;
                }
                foreach (array_filter($processos) as $uf => $fontes) {
                    $empresa['lotes']['processos'][] = $lotes->abrir($pedido, $alvos->montar($contexto, $uf), $fontes, $etapa)->id;
                }
                $comp['aprofundamento']['empresas'][$i] = $empresa;
                $pedido->update(['composicao' => $comp]);
            }
            $ids = array_merge(...array_values($empresa['lotes']));
            if (! $lotes->fechados($ids) && ! $expirou) {
                $pendente = true;

                continue;
            }
            if (! isset($empresa['paginacao']) && ! $expirou) {
                $antes = $pedido->lotesDa('expansao');
                $empresa['paginacao'] = GerarRelatorioJob::expandirPaginas($pedido, $empresa['lotes']['processos'], $lotes, $registry);
                $empresa['lotes']['expansao'] = array_values(array_diff($pedido->lotesDa('expansao'), $antes));
                $comp['aprofundamento']['empresas'][$i] = $empresa;
                $pedido->update(['composicao' => $comp]);
            }
            if (! $lotes->fechados($empresa['lotes']['expansao']) && ! $expirou) {
                $pendente = true;
            }
        }
        unset($empresa);
        if ($pendente) {
            return false;
        }
        $this->devolverNaoEncontradas($pedido, count($comp['aprofundamento']['empresas']));

        return true;
    }

    private function devolverNaoEncontradas(RelatorioPedido $pedido, int $encontradas): void
    {
        DB::transaction(function () use ($pedido, $encontradas) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $comp = (array) $linha->composicao;
            if (isset($comp['estornos_parciais']['empresas']) || $linha->estornado_em !== null) {
                return;
            }
            $qtd = (int) data_get($comp, 'opcoes.aprofundar_empresas', 0);
            $valor = round(max(0, $qtd - $encontradas) * (float) data_get($comp, 'preco.aprofundamento.unitario', 0), 2);
            if ($valor > 0) {
                app(SaldoService::class)->add(User::findOrFail($linha->user_id), $valor,
                    type: RelatorioPedidoService::TIPO_ESTORNO, description: 'Estorno de empresas não encontradas — relatório #'.$linha->id, source: $linha);
            }
            $comp['estornos_parciais']['empresas'] = $valor;
            $linha->update(['composicao' => $comp]);
        });
        $pedido->refresh();
    }
}
