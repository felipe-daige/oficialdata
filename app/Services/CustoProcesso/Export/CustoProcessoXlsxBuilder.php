<?php

namespace App\Services\CustoProcesso\Export;

use App\Support\HoraBr;
use App\Support\Reports\ReportTheme;
use App\Support\Reports\XlsxReport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Workbook do Cálculo de Custo de Processo. Mesmo modelo de design dos demais
 * exports do repo (docs/produtos/bi/export-planilhas.md).
 *
 * Três abas: "Custos" (linha a linha, com a conta aberta na coluna Memória),
 * "Resumo" (totais + parâmetros de período) e "Fluxo mensal" (quando o dinheiro
 * sai) — a terceira é o que separa "custa R$ 80 mil" de "custa R$ 80 mil, sendo
 * R$ 30 mil no primeiro mês".
 *
 * Valores saem em REAIS (float) porque a planilha precisa deles como número real
 * para o usuário somar/conferir; a divisão por 100 acontece só aqui, na borda.
 */
class CustoProcessoXlsxBuilder
{
    private const CATEGORIA_HEX = [
        'equipe' => ReportTheme::OUTRO,
        'escritorio' => ReportTheme::NEUTRO,
        'deslocamento' => ReportTheme::NEUTRO,
        'judicial' => ReportTheme::ALERTA,
        'outros' => ReportTheme::NEUTRO,
    ];

    /**
     * @param  array<string,mixed>  $memoria  saída de MotorCustoProcesso::calcular()
     * @param  array<string,mixed>  $form  payload do formulário
     */
    public function download(array $memoria, array $form, string $filename): BinaryFileResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'custoproc');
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

        $this->sheetCustos($xlsx, $memoria, $form);
        $this->sheetResumo($xlsx, $memoria, $form);
        $this->sheetFluxo($xlsx, $memoria, $form);

        $xlsx->fechar();
    }

    /** @param array<string,mixed> $m */
    private function sheetCustos(XlsxReport $xlsx, array $m, array $form): void
    {
        $xlsx->addSheet('Custos')
            ->larguras(16, 34, 12, 44, 12, 14, 12, 10, 16)
            ->tituloMarca(ReportTheme::brandName().' — Custo de processo'.(($form['titulo'] ?? '') !== '' ? ' · '.$form['titulo'] : ''))
            ->subtitulo($this->subtitulo($m, $form))
            ->header(['Categoria', 'Descrição', 'Tipo', 'Memória do cálculo', 'Horas', 'Bruto', 'Alocação', 'Reemb.', 'Custo']);

        $linhas = $m['linhas'] ?? [];
        if ($linhas === []) {
            $xlsx->vazio('Nenhuma linha de custo informada.');

            return;
        }

        $fmt = [
            4 => XlsxReport::FMT_NUM,
            5 => XlsxReport::FMT_BRL,
            6 => XlsxReport::FMT_PCT,
            8 => XlsxReport::FMT_BRL,
        ];

        foreach ($linhas as $l) {
            $categoria = (string) ($l['categoria'] ?? 'outros');
            $xlsx->linha([
                (string) ($l['categoria_label'] ?? $categoria),
                (string) ($l['descricao'] ?? ''),
                (string) ($l['tipo_label'] ?? ''),
                (string) ($l['detalhe'] ?? ''),
                (float) ($l['horas_totais'] ?? 0),
                $this->reais($l['bruto_cents'] ?? 0),
                (float) ($l['alocacao_pct'] ?? 100),
                ! empty($l['reembolsavel']) ? 'Sim' : '—',
                $this->reais($l['total_cents'] ?? 0),
            ], [0 => self::CATEGORIA_HEX[$categoria] ?? ReportTheme::NEUTRO], $fmt);
        }

        $xlsx->totais([
            '', 'Total', '', '',
            (float) ($m['horas_totais'] ?? 0),
            '', '', '',
            $this->reais($m['total_cents'] ?? 0),
        ], $fmt);
    }

    /** @param array<string,mixed> $m */
    private function sheetResumo(XlsxReport $xlsx, array $m, array $form): void
    {
        $xlsx->addSheet('Resumo')
            ->larguras(44, 28)
            ->tituloMarca('Resumo do custo')
            ->subtitulo($this->subtitulo($m, $form))
            ->header(['Item', 'Valor']);

        $duracao = (int) ($m['duracao_meses'] ?? 0);

        $xlsx->linhaKV('Duração considerada', $duracao.' '.($duracao === 1 ? 'mês' : 'meses'))
            ->linhaKV('Dias úteis por mês', (int) ($m['dias_uteis_mes'] ?? 0), XlsxReport::FMT_INT)
            ->linhaKV('Semanas por mês', (float) ($m['semanas_mes'] ?? 0), XlsxReport::FMT_NUM)
            ->linhaKV('Horas de equipe no período', (float) ($m['horas_totais'] ?? 0), XlsxReport::FMT_NUM);

        foreach (($m['por_categoria'] ?? []) as $cat) {
            $xlsx->linhaKV(
                'Custo — '.$cat['label'],
                $this->reais($cat['total_cents']),
                XlsxReport::FMT_BRL,
                self::CATEGORIA_HEX[$cat['categoria']] ?? null,
            );
        }

        $xlsx->linhaKV('CUSTO TOTAL NO PERÍODO', $this->reais($m['total_cents'] ?? 0), XlsxReport::FMT_BRL, ReportTheme::OUTRO)
            ->linhaKV('Média por mês', $this->reais($m['media_mensal_cents'] ?? 0), XlsxReport::FMT_BRL);

        // Reembolsável fica ABAIXO do total de propósito: é recorte do que já foi
        // somado (sai do caixa e volta), não uma parcela adicional.
        $xlsx->linhaKV('Do total, reembolsável pelo cliente', $this->reais($m['total_reembolsavel_cents'] ?? 0), XlsxReport::FMT_BRL)
            ->linhaKV('CUSTO LÍQUIDO (não volta)', $this->reais($m['custo_liquido_cents'] ?? 0), XlsxReport::FMT_BRL, ReportTheme::OK);

        foreach (($m['avisos'] ?? []) as $i => $aviso) {
            $xlsx->linhaKV('Aviso '.($i + 1), (string) $aviso, null, ReportTheme::ALERTA);
        }
    }

    /** @param array<string,mixed> $m */
    private function sheetFluxo(XlsxReport $xlsx, array $m, array $form): void
    {
        $xlsx->addSheet('Fluxo mensal')
            ->larguras(14, 20, 20)
            ->tituloMarca('Quando o dinheiro sai')
            ->subtitulo($this->subtitulo($m, $form))
            ->header(['Mês', 'Custo no mês', 'Acumulado']);

        $fluxo = $m['fluxo_mensal'] ?? [];
        if ($fluxo === []) {
            $xlsx->vazio('Sem período definido.');

            return;
        }

        $fmt = [1 => XlsxReport::FMT_BRL, 2 => XlsxReport::FMT_BRL];

        foreach ($fluxo as $f) {
            $xlsx->linha([
                'Mês '.$f['mes'],
                $this->reais($f['total_cents']),
                $this->reais($f['acumulado_cents']),
            ], [], $fmt);
        }

        $xlsx->totais(['Total', $this->reais($m['total_cents'] ?? 0), ''], $fmt);
    }

    /** @param array<string,mixed> $m */
    private function subtitulo(array $m, array $form): string
    {
        $partes = [];
        if (! empty($form['numero_processo'])) {
            $partes[] = 'Processo '.$form['numero_processo'];
        }
        $duracao = (int) ($m['duracao_meses'] ?? 0);
        $partes[] = 'Período de '.$duracao.' '.($duracao === 1 ? 'mês' : 'meses');
        $partes[] = 'Estimativa — não é cobrança';
        $partes[] = 'Emitido em '.HoraBr::agora();

        return implode(' · ', array_filter($partes));
    }

    private function reais(int|string|null $cents): float
    {
        return round(((int) $cents) / 100, 2);
    }
}
