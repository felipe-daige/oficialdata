<?php

namespace App\Services\Relatorios\Conhecer;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\MontarRelatorio;

/**
 * As etapas do Conhecer depois da identificação: um lote principal, um de processos (sem depender de
 * certidão) e, na montagem, as buscas da base local. Estado no pedido, nunca no job: o que já foi
 * gravado não se repete, e nenhum lote cobra.
 */
class ExecutarRelatorioConhecer
{
    public function __construct(
        private ComposicaoConhecer $composicao,
        private LoteRelatorio $lotes,
        private AlvoRelatorio $alvos,
        private FonteRegistry $registry,
        private CadeiaSocietaria $cadeia,
        private ListasConhecer $listas,
    ) {}

    public function executar(RelatorioPedido $pedido): void
    {
        match ($pedido->etapa) {
            RelatorioPedido::ETAPA_PRINCIPAL => $this->principal($pedido),
            RelatorioPedido::ETAPA_PROCESSOS => $this->processos($pedido),
            RelatorioPedido::ETAPA_MONTAGEM => $this->montagem($pedido),
            default => null,
        };
    }

    private function principal(RelatorioPedido $pedido): void
    {
        $credito = (bool) data_get($pedido->composicao, 'opcoes.credito', false);
        if ($this->consultar($pedido, RelatorioPedido::ETAPA_PRINCIPAL, fn () => $this->composicao->principal($pedido->tipo_pessoa, $credito))) {
            $this->avancar($pedido, RelatorioPedido::ETAPA_PROCESSOS);
        }
    }

    private function processos(RelatorioPedido $pedido): void
    {
        if (! $this->consultar($pedido, RelatorioPedido::ETAPA_PROCESSOS, fn (string $uf) => $this->composicao->processos($uf, $pedido->tipo_pessoa))) {
            return;
        }
        if (! array_key_exists('paginacao', (array) $pedido->composicao)) {
            $paginacao = GerarRelatorioJob::expandirPaginas($pedido, $pedido->lotesDa(RelatorioPedido::ETAPA_PROCESSOS), $this->lotes, $this->registry);
            $this->gravar($pedido->refresh(), ['paginacao' => $paginacao]);
        }
        if (! $this->lotes->fechados($pedido->lotesDa('expansao'))) {
            $this->esperar($pedido);

            return;
        }
        $this->avancar($pedido, RelatorioPedido::ETAPA_MONTAGEM);
    }

    private function montagem(RelatorioPedido $pedido): void
    {
        $this->buscasLocais($pedido);
        app(MontarRelatorio::class)->gerar($pedido);
    }

    /**
     * Grava a composição da etapa, abre o lote e diz se ele fechou. Quem impede o segundo lote é o
     * lote já registrado no pedido, não a composição gravada: job morto entre as duas coisas retoma.
     *
     * @param  \Closure(string): list<string>  $fontes
     */
    private function consultar(RelatorioPedido $pedido, string $etapa, \Closure $fontes): bool
    {
        $uf = (string) data_get($pedido->ufs, 0, '');
        if (! array_key_exists($etapa, (array) $pedido->composicao)) {
            $lista = $fontes($uf);
            $this->gravar($pedido, [
                $etapa => $lista === [] ? [] : [$uf => $lista],
                'indisponiveis' => array_values(array_unique(array_merge((array) data_get($pedido->composicao, 'indisponiveis', []), $this->composicao->indisponiveis()))),
            ] + ($etapa === RelatorioPedido::ETAPA_PROCESSOS ? ['processos_motivo' => $lista === [] ? [] : [['uf' => $uf, 'tipo' => 'sempre']]] : []));
        }

        $lista = array_merge(...array_values((array) $pedido->composicao[$etapa]));
        $ids = $pedido->lotesDa($etapa);
        if ($ids === [] && $lista !== []) {
            $this->lotes->abrir($pedido, $this->alvos->montar($pedido, $uf), $lista, $etapa);
            $this->esperar($pedido);

            return false;
        }
        if (! $this->lotes->fechados($ids)) {
            $this->esperar($pedido);

            return false;
        }

        return true;
    }

    /** Listas do alvo, cadeia e sócios nas listas. O que falhar fica gravado como falha, nunca como limpo. */
    private function buscasLocais(RelatorioPedido $pedido): void
    {
        $pj = $pedido->tipo_pessoa === 'PJ';
        $nome = (string) (data_get($pedido->dados_identificacao, 'nome') ?? $pedido->nome_informado ?? '');

        $this->umaVez($pedido, 'listas',
            fn () => $this->listas->doAlvo($pedido->tipo_pessoa, $pedido->documento, $nome),
            ['_fontes_erro' => array_fill_keys(ComposicaoConhecer::BASE_LOCAL[$pedido->tipo_pessoa], ['origem' => 'interno', 'status' => 'erro'])]);
        $this->umaVez($pedido, 'listas_versoes', fn () => $this->listas->versoes(), []);

        if (! $pj) {
            return;
        }
        $this->umaVez($pedido, 'cadeia',
            fn () => $this->cadeia->montar($pedido->documento, $nome, (array) (GerarRelatorioJob::dadosDosLotes($pedido->todosLotes())['qsa'] ?? [])),
            ['pessoas' => [], 'empresas' => [], 'completa' => false, 'motivo' => 'A busca dos sócios não respondeu', 'cortada' => false,
                'consultado_em' => now()->toIso8601String(), 'falhou' => true]);
        $semBusca = ['achados' => [], 'sem_resposta' => ['pep', 'ofac', 'onu', 'ue', 'uk'], 'nao_procurados' => []];
        // Sem a cadeia não se sabe quem procurar: nenhuma lista foi vista.
        $this->umaVez($pedido, 'listas_socios', fn () => empty($pedido->composicao['cadeia']['falhou'])
            ? $this->listas->dosSocios($this->socios((array) $pedido->composicao['cadeia'])) : $semBusca, $semBusca);
    }

    /** @return list<array{nome: string, mascara: ?string, tipo: string}> as pessoas da cadeia e as empresas no caminho */
    private function socios(array $cadeia): array
    {
        return array_merge(
            array_map(fn (array $p) => ['nome' => $p['nome'], 'mascara' => $p['mascara'], 'tipo' => $p['tipo']], $cadeia['pessoas']),
            array_map(fn (array $e) => ['nome' => $e['nome'], 'mascara' => null, 'tipo' => 'PJ'], $cadeia['empresas']),
        );
    }

    private function umaVez(RelatorioPedido $pedido, string $chave, \Closure $busca, array $falha): void
    {
        if (array_key_exists($chave, (array) $pedido->composicao)) {
            return;
        }
        $this->gravar($pedido, [$chave => rescue($busca, $falha)]);
    }

    private function gravar(RelatorioPedido $pedido, array $dados): void
    {
        $pedido->update(['composicao' => array_replace((array) $pedido->composicao, $dados)]);
    }

    private function esperar(RelatorioPedido $pedido): void
    {
        GerarRelatorioJob::despachar($pedido)->delay(now()->addSeconds(max(1, (int) config('relatorios.espera_segundos', 15))));
    }

    private function avancar(RelatorioPedido $pedido, string $etapa): void
    {
        $pedido->update(['etapa' => $etapa, 'etapa_iniciada_em' => now(), 'erro' => null]);
        GerarRelatorioJob::despachar($pedido);
    }
}
