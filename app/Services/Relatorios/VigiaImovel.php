<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Support\Relatorios\AgendaVigia;
use Carbon\CarbonImmutable;

/**
 * Vigia até a escritura (modo `vigia` do relatório do imóvel; spec local 2026-12-08-vigia-escritura-design.md).
 *
 * O início é o pipeline do R2 (matrícula, leitura, lotes do vendedor); a montagem vira a BASE e o pedido
 * fica `vigiando`, etapa `vigia`. Daí em diante {@see andar()} faz as rodadas semanais, a véspera e o PDF.
 *
 * Estado em `composicao.vigia`:
 * - `base` e `vistos`: por vendedor, `processos` (número CNJ em dígitos => dados) e `protestos` (chave =>
 *   dados com `quantidade`); e `atos` da matrícula. `vistos` é a união de tudo que já apareceu: nada
 *   dali vira alerta de novo.
 * - `rodadas[]`: `{n, data, situacao (base|ok|parcial), nao_conferidas}`; `alertas[]`: `{id, tipo,
 *   vendedor, texto, data}`, nunca com CPF/CNPJ.
 */
class VigiaImovel
{
    public function __construct(private ChavesVigia $chaves) {}

    public function iniciar(RelatorioPedido $pedido): void
    {
        $comp = (array) ($pedido->composicao ?? []);
        $opcoes = (array) ($comp['opcoes'] ?? []);

        $vendedores = [];
        $nao = [];
        foreach ((array) ($comp['pessoas'] ?? []) as $p) {
            if (($p['papel'] ?? null) !== 'vendedor') {
                continue;
            }
            $r = $this->consultaDaPessoa((array) ($p['lotes'] ?? []), $this->fontesDe($p));
            $vendedores[(int) ($p['indice'] ?? count($vendedores))] = ['nome' => (string) ($p['nome'] ?? ''), 'processos' => $r['processos'], 'protestos' => $r['protestos']];
            $nao = array_merge($nao, $r['nao_conferidas']);
        }

        $leitura = ! empty($comp['leitura_id']) ? MatriculaLeitura::find($comp['leitura_id']) : null;
        $base = ['vendedores' => $vendedores, 'atos' => $leitura?->concluida() ? $this->chaves->atos((array) $leitura->leitura) : []];

        $inicio = CarbonImmutable::parse($pedido->created_at ?? now())->utc();
        $vespera = AgendaVigia::vespera(CarbonImmutable::parse((string) $opcoes['escritura_em']));

        $comp['vigia'] = [
            'inicio_em' => $inicio->toIso8601String(),
            'escritura_em' => (string) $opcoes['escritura_em'],
            'vespera_em' => $vespera->toIso8601String(),
            'proxima_rodada' => AgendaVigia::proximaRodada($inicio, $vespera)?->toIso8601String(),
            'tentativas' => 0,
            'base' => $base,
            'vistos' => $base,
            'rodadas' => [['n' => 0, 'data' => now()->toIso8601String(), 'situacao' => 'base', 'nao_conferidas' => array_values(array_unique($nao))]],
            'alertas' => [],
            'seq' => 0,
        ];
        $pedido->update([
            'composicao' => $comp,
            'status' => RelatorioPedido::STATUS_VIGIANDO,
            'etapa' => RelatorioPedido::ETAPA_VIGIA,
            'etapa_iniciada_em' => now(),
            'erro' => null,
        ]);
    }

    /** Rodadas semanais, véspera e relatório final. */
    public function andar(RelatorioPedido $pedido): void {}

    /**
     * O que os lotes de uma pessoa trouxeram, já em chaves.
     *
     * @param  list<int>  $lotes
     * @param  list<string>  $fontes
     * @return array{processos: array<string, array<string, mixed>>, protestos: array<string, array<string, mixed>>, nao_conferidas: list<string>}
     */
    private function consultaDaPessoa(array $lotes, array $fontes): array
    {
        $dados = GerarRelatorioJob::dadosDosLotes($lotes);
        $processos = $this->chaves->processos($dados, $fontes);
        $protestos = in_array('protestos', $fontes, true) ? $this->chaves->protestos($dados) : ['chaves' => [], 'respondeu' => true];

        return [
            'processos' => $processos['chaves'],
            'protestos' => $protestos['chaves'],
            'nao_conferidas' => array_merge($processos['nao_responderam'], $protestos['respondeu'] ? [] : ['protestos']),
        ];
    }

    /** @return list<string> */
    private function fontesDe(array $pessoa): array
    {
        return array_values(array_unique(array_merge(...array_values(array_map(fn ($f) => (array) $f, (array) ($pessoa['fontes'] ?? []))) ?: [[]])));
    }
}
