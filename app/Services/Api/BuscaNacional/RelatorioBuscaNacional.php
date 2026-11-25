<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Support\MapaBrasil;
use App\Support\PdfReport;
use Barryvdh\DomPDF\PDF as DomPDF;

/**
 * Relatório da busca processual nacional em PDF e em planilha, do mesmo resultado que a tela mostra.
 *
 * O relatório genérico do lote virava 309 páginas e 342 MB no lote 1170 e estourava os 256 MB do site:
 * o cliente tentou baixar 4 vezes e nenhuma saiu (24/11/2026).
 */
class RelatorioBuscaNacional
{
    /** O PDF lista até aqui; acima, diz que a lista inteira está na planilha. Cabe nos 256 MB do site. */
    public const MAX_PROCESSOS_PDF = 4000;

    /**
     * Processos com classe e vara; os seguintes saem só com o número (a planilha traz todos).
     *
     * 1.000 desde 25/11/2026: o item passou a ter um campo por linha, e o custo do dompdf cresce com as
     * linhas. Pior caso medido (4.000 processos, 62 tribunais, 100 páginas anexas): 188 MB com 1.000,
     * estouro dos 256 MB com 2.000.
     */
    public const MAX_DETALHES_PDF = 1000;

    public function __construct(
        private readonly ResultadoBuscaNacional $resultado,
        private ?AlcanceBuscaNacional $alcance = null,
        private ?AnexosCeatBuscaNacional $anexos = null,
    ) {}

    /**
     * O PDF, com as certidões trabalhistas arquivadas no fim. A pasta dos JPEGs entra no chroot do
     * dompdf só aqui, e some ao fim da requisição ({@see AnexosCeatBuscaNacional}).
     */
    public function pdf(ConsultaLote $lote): DomPDF
    {
        $anexos = ($this->anexos ??= app(AnexosCeatBuscaNacional::class))->preparar($lote);
        $pdf = PdfReport::render('reports.busca-nacional', $this->dados($lote, $anexos['certidoes']) + ['anexosOmitidos' => $anexos['omitidas'] ?? 0]);

        if ($anexos['diretorio'] !== null) {
            $opcoes = $pdf->getDomPDF()->getOptions();
            $opcoes->setChroot([...(array) $opcoes->getChroot(), $anexos['diretorio']]);
        }

        return $pdf;
    }

    /** O mesmo relatório em HTML, sem os anexos: é o que os testes leem. */
    public function html(ConsultaLote $lote): string
    {
        return view('reports.busca-nacional', $this->dados($lote, []))->render();
    }

    /**
     * @param  list<array<string, mixed>>  $anexos
     * @return array<string, mixed>
     */
    private function dados(ConsultaLote $lote, array $anexos): array
    {
        $r = $this->resultado->montar($lote);
        $cortados = max(0, count($r['processos']) - self::MAX_PROCESSOS_PDF);

        return [
            'lote' => $lote,
            'r' => $r,
            'grupos' => $this->grupos($r, self::MAX_PROCESSOS_PDF, self::MAX_DETALHES_PDF),
            'cortados' => $cortados,
            'semDetalhe' => max(0, count(array_filter(array_slice($this->ordenados($r), 0, self::MAX_PROCESSOS_PDF), fn (array $p) => $p['classe'] !== null)) - self::MAX_DETALHES_PDF),
            'mapa' => MapaBrasil::pdfDataUri($r['ufs']),
            'rotulos' => MapaBrasil::rotulosPdf($r['ufs']),
            'emitente' => $lote->user?->name,
            'gerado_em' => now('America/Sao_Paulo')->format('d/m/Y H:i'),
            'alcance' => ($this->alcance ??= app(AlcanceBuscaNacional::class))->lacunas($lote),
            'anexos' => $anexos,
        ];
    }

    /**
     * Processos por tribunal, do que tem mais detalhe ao que só tem o número: classe, só a vara, só o número.
     *
     * @param  array<string, mixed>  $r
     * @return list<array<string, mixed>>
     */
    public function grupos(array $r, int $limite = PHP_INT_MAX, int $detalhes = PHP_INT_MAX): array
    {
        $por = [];
        foreach (array_slice($this->ordenados($r), 0, $limite) as $p) {
            $g = &$por[$p['sigla']];
            $g ??= ['classe' => [], 'orgao' => [], 'numero' => []];
            match (true) {
                $p['classe'] !== null && $detalhes-- > 0 => $g['classe'][] = $p,
                $p['orgao'] !== null => $g['orgao'][$p['orgao']][] = $p['numero'] ?? 'sem número',
                default => $g['numero'][] = $p['numero'] ?? 'sem número',
            };
            unset($g);
        }
        $grupos = [];
        foreach ($r['tribunais'] as $t) {
            if (isset($por[$t['sigla']])) {
                $grupos[] = ['tribunal' => $t] + $por[$t['sigla']];
            }
        }

        return $grupos;
    }

    /**
     * Na ordem dos tribunais da tela; dentro de cada um, do ano mais novo ao mais antigo.
     *
     * @param  array<string, mixed>  $r
     * @return list<array<string, mixed>>
     */
    public function ordenados(array $r): array
    {
        $ordem = array_flip(array_column($r['tribunais'], 'sigla'));
        $processos = $r['processos'];
        usort($processos, fn (array $a, array $b) => ($ordem[$a['sigla']] <=> $ordem[$b['sigla']])
            ?: ($b['ano'] <=> $a['ano']) ?: strcmp((string) $a['numero'], (string) $b['numero']));

        return $processos;
    }

    /** @return array{0: list<string>, 1: list<list<string>>} colunas e linhas da planilha, todos os processos */
    public function planilha(ConsultaLote $lote): array
    {
        $r = $this->resultado->montar($lote);
        $tribunais = array_column($r['tribunais'], null, 'sigla');

        return [
            ['Processo', 'Tribunal', 'Justiça', 'UF', 'Ano', 'Classe', 'Assunto', 'Vara ou órgão', 'Distribuição', 'No BNDT'],
            array_map(fn (array $p) => [
                (string) ($p['numero'] ?? ''), $p['sigla'], ResultadoBuscaNacional::ESFERAS[$tribunais[$p['sigla']]['esfera']] ?? '',
                (string) ($tribunais[$p['sigla']]['uf'] ?? ''), (string) ($p['ano'] ?? ''), (string) $p['classe'], (string) $p['assunto'],
                (string) $p['orgao'], (string) $p['distribuicao'], $p['bndt'] ? 'sim' : '',
            ], $this->ordenados($r)),
        ];
    }
}
