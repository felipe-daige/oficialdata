<?php

namespace App\Services\Relatorios\Conhecer;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\RelatorioPedido;
use App\Services\Consultas\FonteRegistry;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\LoteRelatorio;
use App\Services\Relatorios\MontarRelatorio;

/**
 * As etapas do Conhecer depois da identificação: um lote principal, as buscas da base local e os processos no
 * Brasil todo, em dois lotes. A base local vem antes dos processos porque eles levam muito mais: dívidas, sanções
 * e sócios já ficam prontos na tela. Estado no pedido, nunca no job: o que já foi gravado não se repete, e nenhum
 * lote cobra.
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
        if ($this->consultar($pedido, RelatorioPedido::ETAPA_PRINCIPAL, fn () => array_values(array_unique([
            ...$this->composicao->principal($pedido->tipo_pessoa, $credito),
            ...array_keys((array) data_get($pedido->composicao, 'preco.credito_por_alvo.0', [])),
        ])))) {
            $this->avancar($pedido, RelatorioPedido::ETAPA_PROCESSOS);
        }
    }

    private function processos(RelatorioPedido $pedido): void
    {
        $this->buscasLocais($pedido);
        if (! $this->tribunais($pedido)) {
            $this->esperar($pedido);

            return;
        }
        if (! array_key_exists('paginacao', (array) $pedido->composicao)) {
            $paginacao = GerarRelatorioJob::expandirPaginas($pedido, $pedido->lotesDa(RelatorioPedido::ETAPA_PROCESSOS), $this->lotes, $this->registry,
                teto: (int) config('relatorios.conhecer.paginas_por_tribunal', 5), soSemCusto: true);
            $this->gravar($pedido->refresh(), ['paginacao' => $paginacao]);
        }
        if (! $this->lotes->fechados($pedido->lotesDa('expansao'))) {
            $this->esperar($pedido);

            return;
        }
        $this->avancar($pedido, RelatorioPedido::ETAPA_MONTAGEM);
    }

    /** Abre os lotes dos tribunais, quando houver vaga, e diz se todos fecharam. */
    private function tribunais(RelatorioPedido $pedido): bool
    {
        $uf = $this->uf($pedido);
        if (! array_key_exists('processos', (array) $pedido->composicao)) {
            $userId = (int) $pedido->user_id;
            $lista = $this->composicao->processos($uf, $pedido->tipo_pessoa, $userId);
            $this->gravar($pedido, [
                'processos' => $lista === [] ? [] : [ComposicaoConhecer::BRASIL => $lista],
                'processos_lotes' => $this->composicao->dividir($lista),
                'fora_do_alcance' => $this->composicao->foraDoAlcance($lista, $pedido->tipo_pessoa, $userId),
            ]);
        }
        // Pedido aberto antes do Brasil todo: um lote só, com os tribunais que ele já tinha.
        $partes = $pedido->composicao['processos_lotes'] ?? array_filter([array_merge(...array_values((array) $pedido->composicao['processos']))]);
        $ids = $pedido->lotesDa(RelatorioPedido::ETAPA_PROCESSOS);
        if ($ids === [] && $partes !== [] && ! $this->temVaga($pedido)) {
            return false;
        }
        // O que já está registrado não abre de novo: job morto entre um lote e outro retoma do segundo.
        $faltam = array_slice($partes, count($ids));
        foreach ($faltam as $fontes) {
            $this->lotes->abrir($pedido, $this->alvos->montar($pedido, $uf), $fontes, RelatorioPedido::ETAPA_PROCESSOS, fatiado: true,
                fila: (string) config('api.busca_nacional.fila', 'api-busca'), resumo: ['teto_custo' => (float) config('relatorios.conhecer.teto_tribunais', 3.00)]);
        }

        return $faltam === [] && $this->lotes->fechados($ids);
    }

    /**
     * Só alguns pedidos procuram processos ao mesmo tempo; os outros esperam sem lote aberto, porque o prazo do
     * lote conta da abertura.
     */
    private function temVaga(RelatorioPedido $pedido): bool
    {
        $rodando = RelatorioPedido::where('id', '!=', $pedido->id)->where('composicao->opcoes->modelo', 'conhecer')
            ->whereIn('status', RelatorioPedido::ABERTOS)->where('etapa', RelatorioPedido::ETAPA_PROCESSOS)->get(['id', 'lotes'])
            ->filter(fn (RelatorioPedido $p) => ConsultaLote::whereIn('id', $p->lotesDa(RelatorioPedido::ETAPA_PROCESSOS))->where('status', ConsultaLote::STATUS_PROCESSANDO)->exists());

        return $rodando->count() < max(1, (int) config('relatorios.conhecer.ao_mesmo_tempo', 2));
    }

    /** O estado mais provável: o da sede ou o do endereço achado na identificação. */
    private function uf(RelatorioPedido $pedido): string
    {
        return strtoupper((string) (data_get($pedido->dados_identificacao, 'uf') ?: data_get($pedido->ufs, 0, '')));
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
     * @param  \Closure(): list<string>  $fontes
     */
    private function consultar(RelatorioPedido $pedido, string $etapa, \Closure $fontes): bool
    {
        $uf = $this->uf($pedido);
        if (! array_key_exists($etapa, (array) $pedido->composicao)) {
            $lista = $fontes();
            $this->gravar($pedido, [
                $etapa => $lista === [] ? [] : [$uf => $lista],
                'indisponiveis' => array_values(array_unique(array_merge((array) data_get($pedido->composicao, 'indisponiveis', []), $this->composicao->indisponiveis()))),
            ]);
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
