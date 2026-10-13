<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Services\Consultas\FonteRegistry;

/**
 * Estratégia R4 depois da identificação: crédito e certidões → processos (SEMPRE, §4.3) → montagem.
 * Estado no pedido, nunca no job: cada passo se re-agenda sem segurar worker.
 */
class ExecutarRelatorioInquilino
{
    public function __construct(
        private ComposicaoInquilino $composicao,
        private LoteRelatorio $lotes,
        private AlvoRelatorio $alvos,
        private LeitorResultados $leitor,
        private FonteRegistry $registry,
    ) {}

    public function executar(RelatorioPedido $pedido): void
    {
        match ($pedido->etapa) {
            RelatorioPedido::ETAPA_PRINCIPAL => $this->principal($pedido),
            RelatorioPedido::ETAPA_PROCESSOS => $this->processos($pedido),
            RelatorioPedido::ETAPA_MONTAGEM => app(MontarRelatorioInquilino::class)->gerar($pedido),
            default => null,
        };
    }

    private function principal(RelatorioPedido $pedido): void
    {
        $comp = (array) ($pedido->composicao ?? []);
        if (! array_key_exists('principal', $comp)) {
            $comp['principal'] = $this->composicao->principal($pedido->tipo_pessoa, (array) $pedido->ufs);
            $comp['indisponiveis'] = $this->composicao->indisponiveis();
            $comp['ufs_sem_cobertura'] = $this->composicao->ufsSemCobertura((array) $pedido->ufs, $pedido->tipo_pessoa);
            $pedido->update(['composicao' => $comp]);
            foreach ($comp['principal'] as $uf => $fontes) {
                $this->lotes->abrir($pedido, $this->alvos->montar($pedido, (string) $uf), $fontes, RelatorioPedido::ETAPA_PRINCIPAL);
            }
            $this->esperar($pedido);

            return;
        }

        if (! $this->lotes->fechados($pedido->lotesDa(RelatorioPedido::ETAPA_PRINCIPAL)) && ! $this->estourou($pedido)) {
            $this->esperar($pedido);

            return;
        }
        $this->avancar($pedido, RelatorioPedido::ETAPA_PROCESSOS);
    }

    private function processos(RelatorioPedido $pedido): void
    {
        $comp = (array) ($pedido->composicao ?? []);
        if (! array_key_exists('processos', $comp)) {
            $mapa = $this->composicao->processos($pedido->tipo_pessoa, (array) $pedido->ufs);
            // O R4 consulta processos em toda UF do pedido, sem depender de certidão (spec R4).
            $motivo = array_map(fn (string $uf) => ['uf' => $uf, 'tipo' => 'sempre'], array_keys($mapa));
            $dados = GerarRelatorioJob::dadosDosLotes($pedido->lotesDa(RelatorioPedido::ETAPA_PRINCIPAL));
            if ($this->leitor->situacao($dados, 'protestos_resumo') === LeitorResultados::POSITIVA
                && ($datas = $this->composicao->protestosComDatas($pedido->tipo_pessoa)) !== null) {
                $uf = array_key_first($mapa) ?? (string) ((array) $pedido->ufs)[0];
                $mapa[$uf] = array_values(array_unique(array_merge($mapa[$uf] ?? [], [$datas])));
                $motivo[] = ['uf' => $uf, 'tipo' => 'protestos', 'fontes' => ['protestos_resumo'], 'situacoes' => [LeitorResultados::POSITIVA]];
            }
            $comp['processos'] = $mapa;
            $comp['processos_motivo'] = $motivo;
            $pedido->update(['composicao' => $comp]);
            foreach ($mapa as $uf => $fontes) {
                $this->lotes->abrir($pedido, $this->alvos->montar($pedido, (string) $uf), $fontes, RelatorioPedido::ETAPA_PROCESSOS);
            }
            $mapa === [] ? $this->avancar($pedido, RelatorioPedido::ETAPA_MONTAGEM) : $this->esperar($pedido);

            return;
        }

        $ids = $pedido->lotesDa(RelatorioPedido::ETAPA_PROCESSOS);
        if (! $this->lotes->fechados($ids) && ! $this->estourou($pedido)) {
            $this->esperar($pedido);

            return;
        }
        if (! array_key_exists('paginacao', $comp)) {
            $comp['paginacao'] = GerarRelatorioJob::expandirPaginas($pedido, $ids, $this->lotes, $this->registry);
            $pedido->refresh();
            $pedido->update(['composicao' => array_merge((array) $pedido->composicao, ['paginacao' => $comp['paginacao']])]);
            if ($pedido->lotesDa('expansao') !== []) {
                $this->esperar($pedido);

                return;
            }
        }
        if (! $this->lotes->fechados($pedido->lotesDa('expansao')) && ! $this->estourou($pedido)) {
            $this->esperar($pedido);

            return;
        }
        $this->avancar($pedido, RelatorioPedido::ETAPA_MONTAGEM);
    }

    private function estourou(RelatorioPedido $pedido): bool
    {
        return $pedido->etapa_iniciada_em?->lt(now()->subMinutes(max(1, (int) config('relatorios.etapa_timeout_min', 30)))) ?? false;
    }

    private function esperar(RelatorioPedido $pedido): void
    {
        GerarRelatorioJob::dispatch($pedido->id)->delay(now()->addSeconds(max(1, (int) config('relatorios.espera_segundos', 15))));
    }

    private function avancar(RelatorioPedido $pedido, string $etapa): void
    {
        $pedido->update(['etapa' => $etapa, 'etapa_iniciada_em' => now(), 'erro' => null]);
        GerarRelatorioJob::dispatch($pedido->id);
    }
}
