<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\FonteRegistry;
use App\Support\Documento;

/** Estratégia R3: retoma o estado do mesmo pedido e não mantém worker bloqueado. */
class ExecutarRelatorioBens
{
    public function __construct(
        private ComposicaoBens $composicao,
        private LoteRelatorio $lotes,
        private AlvoRelatorio $alvos,
        private FonteRegistry $registry,
        private RelatorioPedidoService $pedidos,
    ) {}

    public function executar(RelatorioPedido $pedido): void
    {
        match ($pedido->etapa) {
            'principal' => $this->patrimonio($pedido),
            'processos' => $this->aprofundamento($pedido),
            'montagem' => app(MontarRelatorioBens::class)->gerar($pedido),
            default => null,
        };
    }

    /** Continua após o PDF: uma UF ainda na fila pode falhar sem pagar depois da montagem. */
    public function reconciliarUfs(RelatorioPedido $pedido): void
    {
        $pendente = false;
        foreach ((array) $pedido->ufs as $uf) {
            $this->pedidos->estornarUf($pedido, $uf);
            if (data_get($pedido->composicao, "estornos_ufs.{$uf}") !== null) {
                continue;
            }
            $origem = \App\Models\PesquisaPreviaPedido::where('referencia_tipo', 'consulta_lote')
                ->where('referencia_id', data_get($pedido->composicao, "lotes_ufs.{$uf}"))->where('uf', $uf)->first();
            if ($origem === null || (! $origem->debitou() && $origem->pago_em === null && (float) $origem->valor_pago <= 0)) {
                $pendente = true;
            }
        }
        if ($pendente && $pedido->estornado_em === null) {
            GerarRelatorioJob::dispatch($pedido->id)->delay(now()->addSeconds($pedido->created_at->lt(now()->subDay()) ? 3600 : 300));
        }
    }

    private function patrimonio(RelatorioPedido $pedido): void
    {
        $comp = (array) $pedido->composicao;
        if (! array_key_exists('base_propria', $comp)) {
            $comp['base_propria'] = app(BaseProprioBens::class)->buscar($pedido->documento, $pedido->todosLotes());
            $comp['principal'] = $this->composicao->patrimonio($pedido->tipo_pessoa, (array) $pedido->ufs);
            if (empty($pedido->dados_identificacao['nascimento_confirmado'])) {
                $comp['principal']['base'] = array_values(array_diff($comp['principal']['base'], ['bcb_valores_receber']));
                if ($pedido->tipo_pessoa === 'PF') {
                    $comp['nao_consultadas']['bcb_valores_receber'] = 'Data de nascimento não confirmada na Receita Federal.';
                }
            }
            $comp['indisponiveis'] = $this->composicao->indisponiveis();
            $pedido->update(['composicao' => $comp]);
        }
        foreach ($comp['principal'] as $uf => $fontes) {
            if (isset($comp['lotes_patrimonio'][$uf])) {
                continue;
            }
            $alvo = $this->alvos->montar($pedido, $uf === 'base' ? (string) ($pedido->dados_identificacao['uf'] ?? '') : $uf,
                ['birthdate' => $pedido->dados_identificacao['nascimento_iso'] ?? null]);
            $lote = $this->lotes->abrir($pedido, $alvo, $fontes, 'principal');
            $comp['lotes_patrimonio'][$uf] = $lote->id;
            if ($uf !== 'base') {
                $comp['lotes_ufs'][$uf] = $lote->id;
            }
            $pedido->update(['composicao' => $comp]);
        }
        if (! $this->lotes->fechados($pedido->lotesDa('principal')) && ! $this->estourou($pedido)) {
            $this->esperar($pedido);

            return;
        }
        foreach ((array) $pedido->ufs as $uf) {
            $this->pedidos->estornarUf($pedido, $uf);
        }
        if ($this->expandirSigef($pedido, $pedido->lotesDa('principal'), 'paginacao_alvo')) {
            $this->esperar($pedido);

            return;
        }
        $this->avancar($pedido, 'processos');
    }

    public function empresasSelecionadas(array $dados, int $limite): array
    {
        return collect((array) data_get($dados, 'participacao_societaria.participacoes', []))
            ->filter(fn ($e) => is_array($e) && in_array(mb_strtoupper((string) ($e['situacao_cadastral'] ?? '')), ['ATIVA', '2', '02'], true)
                && strlen(Documento::normalizar($e['cnpj'] ?? $e['documento'] ?? '') ?? '') === 14)
            ->sortByDesc(fn ($e) => (float) ($e['capital_social'] ?? 0))
            ->unique(fn ($e) => Documento::normalizar($e['cnpj'] ?? $e['documento']))
            ->take($limite)->values()->all();
    }

    private function aprofundamento(RelatorioPedido $pedido): void
    {
        $comp = (array) $pedido->composicao;
        if (! isset($comp['aprofundamento'])) {
            $dados = GerarRelatorioJob::dadosDosLotes(array_merge($pedido->lotesDa('identificacao'), $pedido->lotesDa('principal')));
            $comp['empresas'] = $this->empresasSelecionadas($dados, 5 + (int) data_get($comp, 'opcoes.empresas_extras', 0));
            $parcelas = (array) data_get($dados, 'sigef_parcelas.parcelas', []);
            $comp['parcelas_detalhar'] = array_slice(array_values(array_unique(array_filter(array_column($parcelas, 'codigo_parcela')))), 0, (int) config('relatorios.bens.sigef_detalhes_max', 10));
            $comp['aprofundamento'] = true;
            $pedido->update(['composicao' => $comp]);
        }
        $fontesEmpresas = $this->composicao->empresas();
        foreach ($comp['empresas'] as $i => $empresa) {
            if (isset($comp['empresas'][$i]['lote'])) {
                continue;
            }
            $doc = Documento::normalizar($empresa['cnpj'] ?? $empresa['documento']);
            $alvo = $this->alvos->resolver(User::findOrFail($pedido->user_id), $doc, 'PJ', $empresa['razao_social'] ?? null, $pedido->finalidade);
            $alvo += ['documento' => $doc, 'cnpj' => $doc, 'cpf' => null, 'tipo_pessoa' => 'PJ', 'user_id' => $pedido->user_id,
                'nome' => $empresa['razao_social'] ?? '', 'razao_social' => $empresa['razao_social'] ?? '',
                'uf' => $empresa['uf'] ?? '', 'municipio' => $empresa['municipio'] ?? ''];
            $lote = $this->lotes->abrir($pedido, $alvo, $fontesEmpresas, 'processos');
            $comp['empresas'][$i]['lote'] = $lote->id;
            $pedido->update(['composicao' => $comp]);
        }
        $detalhes = $this->composicao->detalhesSigef();
        foreach ($comp['parcelas_detalhar'] as $codigo) {
            if (isset($comp['lotes_detalhes'][$codigo]) || $detalhes === []) {
                continue;
            }
            $lote = $this->lotes->abrir($pedido, $this->alvos->montar($pedido, '', ['parcela_codigo' => $codigo]), $detalhes, 'processos');
            $comp['lotes_detalhes'][$codigo] = $lote->id;
            $pedido->update(['composicao' => $comp]);
        }
        $comp['indisponiveis'] = array_values(array_unique(array_merge($comp['indisponiveis'] ?? [], $this->composicao->indisponiveis())));
        $pedido->update(['composicao' => $comp]);
        if (! $this->lotes->fechados($pedido->lotesDa('processos')) && ! $this->estourou($pedido)) {
            $this->esperar($pedido);

            return;
        }
        if ($this->expandirSigef($pedido, array_column($comp['empresas'], 'lote'), 'paginacao_empresas')) {
            $this->esperar($pedido);

            return;
        }
        $this->avancar($pedido, 'montagem');
    }

    /** A expansão modifica o resultado original; o PDF lê o lote de origem depois de concluída. */
    private function expandirSigef(RelatorioPedido $pedido, array $ids, string $marca): bool
    {
        $comp = (array) $pedido->composicao;
        if (! isset($comp[$marca])) {
            $comp[$marca] = [];
            $fonte = $this->registry->get('sigef_parcelas');
            foreach (ConsultaResultado::whereIn('consulta_lote_id', $ids)->get() as $resultado) {
                $total = (int) data_get($resultado->resultado_dados, 'sigef_parcelas.total_paginas', 1);
                if ($fonte instanceof FontePaginada && $total > 1) {
                    $ate = min($total, $fonte->paginaMaximaConsultavel() ?? $total);
                    $comp[$marca][$resultado->id] = ['total' => $total, 'ate' => $ate, 'restantes' => max(0, $total - $ate)];
                    if ($ate > 1) {
                        $this->lotes->expandir($pedido, $resultado, 'sigef_parcelas', range(2, $ate));
                    }
                }
            }
            $pedido->update(['composicao' => $comp]);
        }

        return ! $this->lotes->fechados($pedido->lotesDa('expansao')) && ! $this->estourou($pedido);
    }

    private function estourou(RelatorioPedido $pedido): bool
    {
        $min = (int) config('relatorios.bens.timeout_base_min', 30);
        if ($pedido->etapa === 'principal') {
            $min += count((array) $pedido->ufs) * (int) config('relatorios.bens.timeout_por_uf_min', 3);
        }

        return $pedido->etapa_iniciada_em?->lt(now()->subMinutes($min)) ?? false;
    }

    private function esperar(RelatorioPedido $pedido): void
    {
        GerarRelatorioJob::dispatch($pedido->id)->delay(now()->addSeconds((int) config('relatorios.espera_segundos', 15)));
    }

    private function avancar(RelatorioPedido $pedido, string $etapa): void
    {
        $pedido->update(['etapa' => $etapa, 'etapa_iniciada_em' => now()]);
        GerarRelatorioJob::dispatch($pedido->id);
    }
}
