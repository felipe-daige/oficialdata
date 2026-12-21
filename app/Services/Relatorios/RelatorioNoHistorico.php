<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;
use Illuminate\Support\Collection;

/**
 * Como um pedido de relatório aparece nas telas de histórico (consultas e arquivos): UMA entrada.
 *
 * O pedido abre um lote por etapa (identificação, certidões, processos, páginas extras), e cada
 * lote arquiva os próprios comprovantes. Sem este agrupamento, uma compra virava 3 a 6 linhas
 * soltas no histórico e dezenas de arquivos soltos na central — medido nos 3 primeiros pedidos
 * reais (2026-10-07).
 *
 * A linha que representa o pedido é a do PRIMEIRO lote dele: a paginação continua no SQL e a
 * posição na ordem cronológica é a de quando o relatório começou. Lote de relatório cujo pedido
 * não existe mais não é escondido — vira consulta comum, em vez de sumir.
 */
class RelatorioNoHistorico
{
    private const ORDEM = [
        RelatorioPedido::ETAPA_IDENTIFICACAO,
        RelatorioPedido::ETAPA_PRINCIPAL,
        RelatorioPedido::ETAPA_PROCESSOS,
        RelatorioPedido::ETAPA_MONTAGEM,
        'expansao',
    ];

    /** @var array<int, Collection<int, RelatorioPedido>> */
    private array $memo = [];

    public function __construct(private RelatorioPedidoService $pedidos) {}

    /**
     * Lotes que somem da listagem porque já estão dentro da linha do pedido.
     *
     * @return list<int>
     */
    public function lotesOcultos(int $userId): array
    {
        return $this->pedidosDe($userId)
            ->flatMap(fn (RelatorioPedido $p) => $this->judicialRestrito($p)
                ? $this->idsOrdenados($p) : array_slice($this->idsOrdenados($p), 1))
            ->values()
            ->all();
    }

    /**
     * Lote → pedido, para todo lote de todo relatório do usuário.
     *
     * @return array<int, RelatorioPedido>
     */
    public function pedidoPorLote(int $userId): array
    {
        return $this->indexarPorLote($this->pedidosDe($userId));
    }

    /** @param Collection<int, RelatorioPedido> $pedidos */
    public function indexarPorLote(Collection $pedidos): array
    {
        $mapa = [];
        foreach ($pedidos as $pedido) {
            foreach ($this->idsOrdenados($pedido) as $loteId) {
                $mapa[$loteId] = $pedido;
            }
        }

        return $mapa;
    }

    /**
     * Para os lotes de uma página: quais são linha de relatório, com o pedido e as etapas.
     *
     * @param  list<int>  $loteIds
     * @return array<int, array{pedido: array<string, mixed>, etapas: list<array{rotulo: string, lote_id: int}>}>
     */
    public function linhas(int $userId, array $loteIds): array
    {
        $linhas = [];
        foreach ($this->pedidosDe($userId) as $pedido) {
            if ($this->judicialRestrito($pedido)) {
                continue;
            }
            $etapas = $this->etapas($pedido);
            if ($etapas === [] || ! in_array($etapas[0]['lote_id'], $loteIds, true)) {
                continue;
            }

            $linhas[$etapas[0]['lote_id']] = [
                'pedido' => $this->pedidos->paraTela($pedido),
                'etapas' => $etapas,
            ];
        }

        return $linhas;
    }

    /** @return list<array{rotulo: string, lote_id: int}> */
    public function etapas(RelatorioPedido $pedido): array
    {
        $rotulos = $pedido->rotulosEtapas();
        $rotulos['expansao'] = 'Páginas extras';

        $etapas = [];
        $vistos = [];
        foreach (self::ORDEM as $etapa) {
            foreach ($pedido->lotesDa($etapa) as $loteId) {
                if (isset($vistos[$loteId])) {
                    continue;
                }
                $vistos[$loteId] = true;
                $etapas[] = ['rotulo' => $rotulos[$etapa], 'lote_id' => $loteId];
            }
        }

        return $etapas;
    }

    private function judicialRestrito(RelatorioPedido $pedido): bool
    {
        $ator = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor() : auth()->user();

        return DossieJudicial::ehJudicial($pedido) && ! $ator?->is_admin;
    }

    /** @return list<int> */
    private function idsOrdenados(RelatorioPedido $pedido): array
    {
        return array_column($this->etapas($pedido), 'lote_id');
    }

    /** @return Collection<int, RelatorioPedido> */
    public function pedidosDe(int $userId): Collection
    {
        return $this->memo[$userId] ??= RelatorioPedido::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->get();
    }
}
