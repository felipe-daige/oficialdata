<?php

namespace App\Services\Correcao\Export;

use App\Support\HoraBr;
use App\Support\Reports\ReportTheme;
use App\Support\Reports\XlsxReport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Workbook da atualização de débito judicial. Substitui o `CalculoJudicialExport` do jusdock,
 * que dependia de Maatwebsite/Laravel-Excel — pacote inexistente neste repo.
 * Segue o mesmo modelo de design dos demais exports (docs/produtos/bi/export-planilhas.md).
 *
 * Duas abas: "Memória de Cálculo" (linha a linha, auditável) e "Resumo"
 * (totais + parâmetros usados, para conferir contra a sentença).
 *
 * Valores saem em REAIS (float) porque a planilha precisa deles como número
 * real para o usuário somar/conferir; a divisão por 100 acontece só aqui, na
 * borda de saída. O cálculo em si nunca deixa os centavos inteiros.
 */
class AtualizacaoJudicialXlsxBuilder
{
    private const TIPO_LABEL = [
        'debito' => 'Débito',
        'credito' => 'Crédito',
        'custas' => 'Custas',
        'despesas' => 'Despesas',
    ];

    /** Crédito abate o principal — destacado para não ser lido como débito. */
    private const TIPO_HEX = [
        'debito' => ReportTheme::OUTRO,
        'credito' => ReportTheme::OK,
        'custas' => ReportTheme::NEUTRO,
        'despesas' => ReportTheme::NEUTRO,
    ];

    /**
     * @param  array<string,mixed>  $memoria  saída de MotorAtualizacaoJudicial::calcular()
     * @param  array<string,mixed>  $form  payload do formulário
     */
    public function download(array $memoria, array $form, string $filename): BinaryFileResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'calcjud');
        if ($tmp === false) {
            throw new \RuntimeException('Falha ao criar arquivo temporário para o XLSX.');
        }

        $this->gerarArquivo($memoria, $form, $tmp);

        return response()->download($tmp, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string,mixed>  $memoria
     * @param  array<string,mixed>  $form
     */
    public function gerarArquivo(array $memoria, array $form, string $path): void
    {
        $xlsx = XlsxReport::paraArquivo($path);

        $this->sheetMemoria($xlsx, $memoria, $form);
        $this->sheetResumo($xlsx, $memoria, $form);
        if (collect($memoria['linhas'] ?? [])->contains(fn ($l) => ! empty($l['vencimento']))) {
            $xlsx->addSheet('Parcelas')->larguras(12, 16, 18, 18, 18, 18)
                ->tituloMarca(ReportTheme::brandName().' — Parcelas e vencimentos')
                ->subtitulo('Juros simples até cada vencimento, proporcionais aos dias; mês de 30 dias.')
                ->header(['Parcela', 'Vencimento', 'Valor original', 'Correção', 'Juros', 'A pagar']);
            foreach ($memoria['linhas'] as $i => $linha) {
                $xlsx->linha([$i + 1, $this->data($linha['vencimento']),
                    $this->reais($linha['valor_original_cents']), $this->reais($linha['correcao_cents']),
                    $this->reais($linha['juros_cents']), $this->reais($linha['subtotal_cents']),
                ], [], array_fill_keys([2, 3, 4, 5], XlsxReport::FMT_BRL));
            }
        }

        $xlsx->fechar();
    }

    /** @param array<string,mixed> $m */
    private function sheetMemoria(XlsxReport $xlsx, array $m, array $form): void
    {
        $xlsx->addSheet('Memória de Cálculo')
            ->larguras(12, 40, 14, 14, 16, 16, 16, 16, 16)
            ->tituloMarca(ReportTheme::brandName().' — Atualização de débito judicial'.($form['titulo'] ?? '' ? ' · '.$form['titulo'] : ''))
            ->subtitulo($this->subtitulo($m, $form))
            ->header(['Tipo', 'Descrição', 'Data base', 'Juros desde', 'Índice', 'Valor original', 'Correção', 'Valor corrigido', 'Juros']);

        $linhas = $m['linhas'] ?? [];
        if ($linhas === []) {
            $xlsx->vazio('Nenhum lançamento informado.');

            return;
        }

        $fmt = [
            5 => XlsxReport::FMT_BRL, 6 => XlsxReport::FMT_BRL,
            7 => XlsxReport::FMT_BRL, 8 => XlsxReport::FMT_BRL,
        ];

        foreach ($linhas as $l) {
            $tipo = (string) ($l['tipo'] ?? 'debito');
            $xlsx->linha([
                self::TIPO_LABEL[$tipo] ?? ucfirst($tipo),
                (string) ($l['descricao'] ?? ''),
                $this->data($l['data'] ?? null),
                $this->data($l['juros_desde'] ?? $l['data_inicio_juros'] ?? null),
                (string) ($l['indice_label'] ?? ''),
                $this->reais($l['valor_original_cents'] ?? 0),
                $this->reais($l['correcao_cents'] ?? 0),
                $this->reais($l['valor_corrigido_cents'] ?? 0),
                $this->reais($l['juros_cents'] ?? 0),
            ], [0 => self::TIPO_HEX[$tipo] ?? ReportTheme::OUTRO], $fmt);
        }

        $xlsx->totais([
            '', 'Totais', '', '', '',
            $this->reais(array_sum(array_column($linhas, 'valor_original_cents'))),
            $this->reais(array_sum(array_column($linhas, 'correcao_cents'))),
            $this->reais(array_sum(array_column($linhas, 'valor_corrigido_cents'))),
            $this->reais(array_sum(array_column($linhas, 'juros_cents'))),
        ], $fmt);
    }

    /** @param array<string,mixed> $m */
    private function sheetResumo(XlsxReport $xlsx, array $m, array $form): void
    {
        $xlsx->addSheet('Resumo')
            ->larguras(40, 28)
            ->tituloMarca('Resumo do cálculo')
            ->subtitulo($this->subtitulo($m, $form))
            ->header(['Item', 'Valor']);

        $xlsx->linhaKV('Regime aplicado', (string) ($m['regime_label'] ?? '—'))
            ->linhaKV('Base legal', (string) ($m['base_legal'] ?? '—'))
            ->linhaKV('Total de débitos (c/ juros)', $this->reais($m['total_debitos_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('Total de créditos (c/ juros)', $this->reais($m['total_creditos_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('Juros (débitos − créditos)', $this->reais($m['juros_total_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('Principal atualizado', $this->reais($m['principal_atualizado_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('Multa', $this->reais($m['multa_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('Custas e despesas', $this->reais($m['total_custas_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('TOTAL GERAL', $this->reais($m['total_geral_cents'] ?? 0), XlsxReport::FMT_BRL, ReportTheme::OUTRO);

        // Honorários ficam abaixo do total geral de propósito: são verbas
        // calculadas SOBRE o principal, não parcelas dentro dele.
        $xlsx->linhaKV('Honorários sucumbenciais', $this->reais($m['sucumbenciais_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('Honorários contratados', $this->reais($m['contratados_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('Honorários do cumprimento (art. 523)', $this->reais($m['cumprimento_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('TOTAL DEVIDO', $this->reais($m['total_devido_cents'] ?? ($m['total_geral_cents'] ?? 0)), XlsxReport::FMT_BRL, ReportTheme::OUTRO);

        if (! empty($m['defasado'])) {
            $xlsx->linhaKV(
                'Atenção — índice defasado',
                'Corrigido até '.($m['corrigido_ate'] ?? '—').' (mês-alvo ainda não publicado).',
                null,
                ReportTheme::ALERTA,
            );
        }

        foreach (($m['avisos'] ?? []) as $i => $aviso) {
            $xlsx->linhaKV('Aviso '.($i + 1), (string) $aviso, null, ReportTheme::ALERTA);
        }

        if (! empty($m['erro'])) {
            $xlsx->linhaKV('Erro', (string) $m['erro'], null, ReportTheme::IRREGULAR);
        }
    }

    /** @param array<string,mixed> $m */
    private function subtitulo(array $m, array $form): string
    {
        $partes = [];
        if (! empty($form['numero_processo'])) {
            $partes[] = 'Processo '.$form['numero_processo'];
        }
        if (! empty($form['data_correcao'])) {
            $partes[] = 'Corrigido até '.$this->data($form['data_correcao']);
        }
        $partes[] = (string) ($m['regime_label'] ?? '');
        $partes[] = 'Emitido em '.HoraBr::agora();

        return implode(' · ', array_filter($partes));
    }

    private function reais(int|string|null $cents): float
    {
        return round(((int) $cents) / 100, 2);
    }

    private function data(?string $iso): string
    {
        if (empty($iso)) {
            return '—';
        }

        return \Carbon\Carbon::parse($iso)->format('d/m/Y');
    }
}
