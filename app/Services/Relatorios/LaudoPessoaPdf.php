<?php

namespace App\Services\Relatorios;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\LaudoPessoa;
use App\Support\Reports\MarcaPdf;
use App\Support\Reports\ParecerPdf;

/**
 * O PDF da consulta avulsa de pessoa vendida pela Ficha do Imóvel: o laudo na frente ({@see LaudoPessoa}) e, atrás, o
 * documento original do órgão, inteiro e sem marca. Substituiu o PDF genérico do lote em 15/12/2026.
 */
class LaudoPessoaPdf
{
    public function __construct(
        private LeitorResultados $leitor,
        private MontarRelatorioImovel $montar,
        private ResultadoBuscaNacional $nacional,
        private ComprovantesOficiais $comprovantes,
    ) {}

    /**
     * Os bytes do PDF, ou null quando era para ir um original e ele não pôde ser juntado: aí quem chama entrega o original
     * sozinho, porque a certidão é o que o cliente comprou.
     *
     * @param  array<string, mixed>  $dados  `resultado_dados` do alvo
     * @param  list<string>  $chaves
     */
    public function gerar(ConsultaLote $lote, string $doc, array $dados, array $chaves, MarcaPdf $marca): ?string
    {
        $r = ConsultaResultado::with(['cliente', 'participante'])->where('consulta_lote_id', $lote->id)->first();
        $alvo = $r?->cliente ?? $r?->participante;
        $documento = (string) ($alvo->documento ?? '');
        $nome = trim((string) ($alvo->nome ?? '')) ?: trim((string) ($alvo->razao_social ?? ''));
        $empresa = strlen($documento) === 14;
        // Tudo o que os órgãos emitiram, sempre (Felipe, 16/12/2026). Na busca nacional entram também as certidões sem processo.
        $anexos = $this->comprovantes->dosDados($dados, $chaves, (int) $lote->user_id);
        if ($anexos !== [] && ! AnexosPdf::disponivel()) {
            return null;
        }
        $linhas = array_values($this->montar->linhas(['' => $chaves], $dados));

        $blocos = fn () => array_combine($chaves, array_map(fn ($c) => (array) $this->leitor->bloco($dados, $c), $chaves));
        $laudo = match ($doc) {
            'dividas', 'sancoes' => LaudoPessoa::registros($doc, $linhas, $blocos()),
            'processos' => LaudoPessoa::processos($this->processos($lote, $dados, $chaves, $documento, $nome), $empresa, count($anexos)),
            'protestos' => LaudoPessoa::protestos($linhas[0], (array) $this->leitor->bloco($dados, $chaves[0]),
                $this->montar->protestos($linhas, $dados), $empresa),
            default => LaudoPessoa::certidoes($doc, $linhas, $blocos(), $empresa, count($anexos)),
        };

        $paginas = array_sum(array_column($anexos, 'paginas'));
        $principal = ParecerPdf::render('reports.relatorio.pessoa', $laudo + [
            'comCapa' => false, 'laudo' => true, 'corResumo' => '#10422E', 'marcaDagua' => false, 'direitaSoMarca' => true,
            'consulta' => LaudoPessoa::CONSULTAS[$doc] ?? 'Consulta da pessoa',
            // Sem nome no cadastro, o título é o documento.
            'nomePessoa' => $nome, 'rotuloDocumento' => $empresa ? 'CNPJ' : 'CPF', 'documento' => Documento::formatar($documento) ?? $documento,
            'emitidoEm' => HoraBr::agora(), 'hashDoc' => PdfReport::hashDocumento('lote', $lote->id, optional($lote->updated_at)->timestamp),
            'marcaPdf' => $marca,
        ], (int) $paginas);
        if ($anexos === []) {
            return $principal;
        }
        $pdf = AnexosPdf::juntar($principal, array_column($anexos, 'caminho'));

        // Laudo que promete o original e não o traz inteiro não sai. Na busca nacional o laudo vale por si.
        return $doc !== 'processos' && AnexosPdf::contar($pdf) < AnexosPdf::contar($principal) + $paginas ? null : $pdf;
    }

    /**
     * A busca consolidada (sem processo repetido entre tribunais) com o lado da pessoa e o valor da ação em cada processo.
     *
     * @param  list<string>  $chaves
     * @return array<string, mixed>
     */
    private function processos(ConsultaLote $lote, array $dados, array $chaves, string $documento, string $nome): array
    {
        // A consolidação lê o plano da busca no próprio lote; o da Ficha guarda as fontes em `documento_parceiro`.
        $busca = clone $lote;
        $busca->resultado_resumo = array_replace((array) $lote->resultado_resumo, ['busca_nacional' => ['fontes' => $chaves, 'precos' => [], 'documento' => $documento]]);
        $r = $this->nacional->montar($busca);

        $brutos = [];
        foreach ($chaves as $chave) {
            $recurso = preg_match('/segundo_grau|_g2$|_(stj|tst|tse|stf)$/', $chave) === 1;
            foreach ($this->leitor->registros($dados, $chave) as $reg) {
                $reg = (array) $reg;
                $numero = preg_replace('/\D/', '', (string) ($reg['processo'] ?? $reg['numero'] ?? $reg['numero_processo'] ?? ''));
                if ($numero !== '') {
                    $brutos[$numero][] = [$reg, $recurso];
                }
            }
        }
        $r['processos'] = array_map(function (array $p) use ($brutos, $nome) {
            $papeis = [];
            $valor = null;
            foreach ($brutos[preg_replace('/\D/', '', (string) $p['numero'])] ?? [] as [$reg, $recurso]) {
                $papeis[] = LaudoPessoa::papel($reg, $nome, $recurso);
                $valor ??= $reg['valor_acao'] ?? $reg['valor_causa'] ?? null;
            }
            // Dois tribunais que dizem lados diferentes não dizem nenhum.
            $papeis = array_values(array_unique(array_filter($papeis)));

            return $p + ['papel' => count($papeis) === 1 ? $papeis[0] : null, 'valor' => is_scalar($valor) ? $valor : null];
        }, (array) $r['processos']);

        return $r;
    }
}
