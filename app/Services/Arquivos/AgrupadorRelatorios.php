<?php

namespace App\Services\Arquivos;

use App\Models\RelatorioPedido;
use App\Services\Relatorios\RelatorioNoHistorico;
use Illuminate\Support\Collection;

/**
 * Na central de arquivos, um relatório é UM item: o PDF dele, com os comprovantes das consultas
 * que ele rodou num retrátil.
 *
 * Cada lote do relatório arquiva os próprios comprovantes (o PDF lê do disco para anexá-los), então
 * uma compra virava o PDF + N arquivos soltos, com o mesmo conteúdo duas vezes. Os arquivos
 * continuam todos no disco e na cota — o agrupamento é só da LISTAGEM; `resumo()` segue lendo a
 * lista plana de `ArquivoUsuarioService::listar()`.
 *
 * O PDF do relatório não se exclui por aqui: é o mesmo arquivo que `/app/relatorios` oferece para
 * baixar, e apagá-lo deixaria aquela tela com um botão quebrado.
 */
class AgrupadorRelatorios
{
    public function __construct(private RelatorioNoHistorico $relatorios) {}

    /**
     * @param  Collection<int, array<string, mixed>>  $arquivos  saída de `listar()`
     * @return Collection<int, array<string, mixed>>
     */
    public function agrupar(int $userId, Collection $arquivos): Collection
    {
        if ($arquivos->isEmpty()) {
            return $arquivos;
        }
        $pedidos = RelatorioPedido::where('user_id', $userId)->paraListagem()
            ->where(fn ($q) => $q->whereNotNull('arquivo_path')->orWhereRaw("lotes NOT IN ('{}'::jsonb, '[]'::jsonb)"))
            ->addSelect('lotes')->orderBy('id')->get()->keyBy('id');
        $pedidoPorLote = $this->relatorios->indexarPorLote($pedidos);
        $pedidoPorPdf = $pedidos
            ->filter(fn (RelatorioPedido $p) => filled($p->arquivo_path))
            ->keyBy('arquivo_path');

        if ($pedidoPorLote === [] && $pedidoPorPdf->isEmpty()) {
            return $arquivos;
        }

        $pdfs = [];
        $filhos = [];
        $soltos = [];
        foreach ($arquivos as $arquivo) {
            $loteId = $arquivo['origem_lote_id'] ?? null;
            if (isset($pedidoPorPdf[$arquivo['path'] ?? null])) {
                $pdfs[$pedidoPorPdf[$arquivo['path']]->id] = $arquivo;
            } elseif ($loteId !== null && isset($pedidoPorLote[$loteId])) {
                $filhos[$pedidoPorLote[$loteId]->id][] = $arquivo;
            } else {
                $soltos[] = $arquivo;
            }
        }

        $ator = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor() : auth()->user();
        foreach (array_unique(array_merge(array_keys($pdfs), array_keys($filhos))) as $pedidoId) {
            if (\App\Services\Relatorios\DossieJudicial::ehJudicial($pedidos[$pedidoId]) && ! $ator?->is_admin) {
                continue;
            }
            $soltos[] = $this->item($pedidos[$pedidoId], $pdfs[$pedidoId] ?? null, $filhos[$pedidoId] ?? []);
        }

        return collect($soltos)
            ->sortByDesc(fn (array $a) => $a['modificado_em']->timestamp)
            ->values();
    }

    /** @param list<array<string, mixed>> $filhos */
    private function item(RelatorioPedido $pedido, ?array $pdf, array $filhos): array
    {
        usort($filhos, fn ($a, $b) => strcmp((string) $a['nome'], (string) $b['nome']));
        $nomeAlvo = (string) (($pedido->dados_identificacao ?? [])['nome'] ?? $pedido->nome_informado ?? '');
        $grupo = [
            'id' => $pedido->id,
            'url' => '/app/relatorios',
            'filhos' => $filhos,
        ];

        if ($pdf !== null) {
            return array_merge($pdf, [
                'origem' => 'relatorio',
                'origem_label' => 'Relatório gerado pelo sistema',
                'origem_ref' => 'Relatório #'.$pedido->id,
                'historico_url' => '/app/relatorios',
                'dono_documento' => $pedido->documentoFormatado(),
                'dono_nome' => $nomeAlvo !== '' ? $nomeAlvo : null,
                'pode_excluir' => false,
                'relatorio' => $grupo,
            ]);
        }

        // Pedido sem PDF (em andamento, ou que falhou depois de consultar): os comprovantes ficam
        // sob um item que só agrupa — nada para baixar ainda.
        $maisRecente = collect($filhos)->max(fn (array $a) => $a['modificado_em']);
        $bytes = array_sum(array_column($filhos, 'tamanho_bytes'));

        return [
            'id' => 'relatorio-'.$pedido->id,
            'path' => null,
            'nome' => 'Relatório #'.$pedido->id.' · '.$pedido->rotuloStatus(),
            'nome_download' => null,
            'previewavel' => false,
            'baixavel' => false,
            'historico_url' => '/app/relatorios',
            'origem_ref' => 'Relatório #'.$pedido->id,
            'origem_lote_id' => null,
            'dono_documento' => $pedido->documentoFormatado(),
            'dono_nome' => $nomeAlvo !== '' ? $nomeAlvo : null,
            'origem' => 'relatorio',
            'origem_label' => 'Relatório gerado pelo sistema',
            'extensao' => 'PDF',
            'mime_type' => 'application/pdf',
            'tamanho_bytes' => $bytes,
            'tamanho_formatado' => app(ArquivoUsuarioService::class)->formatarBytes($bytes),
            'modificado_em' => $maisRecente,
            'pode_excluir' => false,
            'entrega' => false,
            'relatorio' => $grupo,
        ];
    }
}
