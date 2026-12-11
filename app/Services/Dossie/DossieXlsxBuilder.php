<?php

namespace App\Services\Dossie;

use App\Support\Documento;
use App\Support\Reports\ReportTheme;
use App\Support\Reports\XlsxReport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Workbook do dossiê (cliente OU participante — payloads idênticos de
 * DossieClienteBuilder/DossieParticipanteBuilder, mudando só o dono).
 * Espelha o PDF reports.dossie.* e segue o modelo de design aprovado no BI
 * (docs/produtos/bi/export-planilhas.md).
 */
class DossieXlsxBuilder
{
    /**
     * @param  array  $dados  payload do Dossie*Builder::montar()
     * @param  object  $dono  Cliente ou Participante (razao_social, documento, situacao_cadastral, uf)
     */
    public function download(array $dados, object $dono, string $filename): BinaryFileResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dossiexlsx');
        if ($tmp === false) {
            throw new \RuntimeException('Falha ao criar arquivo temporário para o XLSX.');
        }

        $this->gerarArquivo($dados, $dono, $tmp);

        return response()->download($tmp, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function gerarArquivo(array $dados, object $dono, string $path): void
    {
        $xlsx = XlsxReport::paraArquivo($path);

        $this->sheetResumo($xlsx, $dados, $dono);
        $docNum = Documento::normalizar((string) $dono->documento);
        $this->sheetCertidoes($xlsx, $dados['consulta'] ?? ['tem' => false], strlen($docNum) === 11);

        $xlsx->fechar();
    }

    private function sheetResumo(XlsxReport $xlsx, array $dados, object $dono): void
    {
        $score = $dados['score'] ?? [];
        $classificacao = $score['classificacao'] ?? null;
        $inconclusivo = $classificacao === 'inconclusivo';
        $naoAvaliado = $classificacao === null
            || $classificacao === 'nao_avaliado'
            || (($score['score_total'] ?? null) === null && ! $inconclusivo);
        $docNum = Documento::normalizar((string) $dono->documento);
        $isCpf = strlen($docNum) === 11;
        // Score de Risco por eixos (13/11/2026): CNPJ e CPF.
        $scoreRotulo = 'Score de risco';
        $scoreValor = $naoAvaliado
            ? 'Não avaliado'
            : ($inconclusivo ? 'Sem apontamentos no que foi consultado' : (int) $score['score_total']);
        $classificacaoValor = $naoAvaliado
            ? 'não avaliado'
            : app(\App\Services\RiskScoreService::class)->getLabelClassificacao((string) $classificacao);

        $xlsx->addSheet('Resumo')
            ->larguras(30, 44)
            ->tituloMarca(ReportTheme::brandName().', Dossiê')
            ->subtitulo(($dono->razao_social ?: '-').' · Gerado em '.($dados['gerado_em'] ?? ''))
            ->header(['Indicador', 'Valor'])
            ->linhaKV('Razão social', (string) ($dono->razao_social ?: '-'))
            ->linhaKV(strlen($docNum) === 11 ? 'CPF' : 'CNPJ', (string) $dono->documento)
            ->linhaKV('Situação cadastral', (string) ($dono->situacao_cadastral ?? '-'))
            ->linhaKV('UF', (string) ($dono->uf ?: '-'))
            ->linhaKV(
                $scoreRotulo,
                $scoreValor,
                XlsxReport::FMT_INT,
                ReportTheme::riscoHex($classificacao)
            )
            ->linhaKV('Classificação de risco', $classificacaoValor);

        foreach ((array) ($score['detalhamento'] ?? []) as $linhaEixo) {
            $xlsx->linhaKV(
                'Eixo '.$linhaEixo['label'],
                $linhaEixo['rotulo'].(! empty($linhaEixo['motivos']) ? ' - '.implode(' · ', array_slice($linhaEixo['motivos'], 0, 3)) : ''),
            );
        }
    }

    /** Certidões/fontes da última consulta — mesma tabularização do XLSX da consulta. */
    private function sheetCertidoes(XlsxReport $xlsx, array $consulta, bool $isCpf = false): void
    {
        $xlsx->addSheet('Certidões')
            ->larguras(24, 16, 70)
            ->tituloMarca('Regularidade: certidões e fontes consultadas')
            ->header(['Fonte', 'Situação', 'Detalhe']);

        if (empty($consulta['tem']) || empty($consulta['blocos'])) {
            $xlsx->vazio($isCpf
                ? 'Sem consulta de fontes para este documento.'
                : 'Sem consulta de certidões para este participante.');

            return;
        }

        foreach ($consulta['blocos'] as $bloco) {
            $detalhe = collect($bloco['itens'] ?? [])
                ->map(fn ($i) => ($i['label'] ?? '').': '.($i['valor'] ?? ''))
                ->implode(' · ');
            $hex = $bloco['badge']['hex'] ?? null;
            $xlsx->linha(
                [$bloco['titulo'] ?? '-', $bloco['badge']['label'] ?? '-', $detalhe],
                $hex ? [1 => $hex] : []
            );
        }
    }

}
