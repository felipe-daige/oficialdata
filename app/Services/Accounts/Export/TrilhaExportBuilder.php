<?php

namespace App\Services\Accounts\Export;

use App\Support\CsvExport;
use App\Support\HoraBr;
use App\Support\PdfReport;
use App\Support\Reports\ReportTheme;
use App\Support\Reports\XlsxReport;
use App\Support\TrilhaConta;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export da trilha da conta — CSV e XLSX a partir da MESMA query filtrada da tela.
 *
 * Um builder só para os dois formatos porque as colunas são as mesmas: um export de auditoria
 * que muda de conteúdo conforme a extensão é um export em que ninguém confia. O que muda é
 * apenas a embalagem (delimitador pt-BR e BOM no CSV; cores e larguras no XLSX).
 *
 * ⚠️ **O que sai aqui é MAIS do que a tela mostra.** A linha da tela é uma frase; o arquivo leva
 * método, rota, caminho cru, status, IP e user-agent. É de propósito: quem exporta trilha está
 * montando evidência, e evidência sem o dado técnico não sustenta conclusão nenhuma.
 *
 * Streaming por `cursor()`: a janela de 90 dias de uma conta movimentada tem dezenas de milhares
 * de linhas, e hidratar tudo em memória para exportar seria derrubar o pedido justamente na hora
 * em que ele importa. O `CsvExport` escreve em `php://temp`, que transborda para disco sozinho.
 */
final class TrilhaExportBuilder
{
    /**
     * Teto de linhas por arquivo. Existe para o export ser um ARQUIVO, não um dump — acima
     * disso a resposta é reduzir a janela ou filtrar por pessoa, que é o que o gestor quer
     * de fato. O aviso vai na última linha, para o arquivo nunca mentir por omissão.
     */
    public const LIMITE_LINHAS = 50000;

    /**
     * Teto do PDF, muito abaixo do das planilhas. O PDF é o formato de ENTREGA (anexo de
     * e-mail, peça de processo, resposta a titular), e um documento de milhares de páginas
     * não é entregue nem lido — quem precisa da janela inteira leva a planilha, que é o
     * formato de trabalho. Acima disso o arquivo diz, no corpo, que foi recortado.
     */
    public const LIMITE_LINHAS_PDF = 1500;

    /** @var list<string> */
    private const COLUNAS = [
        'Data e hora', 'Pessoa', 'E-mail', 'Tipo', 'Ação', 'Descrição',
        'Valor (R$)', 'Método', 'Caminho', 'Rota', 'Status HTTP', 'IP', 'Dispositivo',
    ];

    public function csv(Builder $query, string $filename): StreamedResponse
    {
        return CsvExport::download($filename, self::COLUNAS, $this->linhas($query));
    }

    /**
     * @param  array{janela: int, membro: int|null, grupo: string|null}  $filtros
     */
    public function xlsx(Builder $query, string $filename, string $conta, array $filtros, ?string $pessoa): BinaryFileResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'trilha');

        if ($tmp === false) {
            throw new \RuntimeException('Falha ao criar arquivo temporário para o XLSX.');
        }

        $xlsx = XlsxReport::paraArquivo($tmp);
        $xlsx->addSheet('Trilha')
            ->larguras(18, 26, 30, 14, 18, 52, 12, 10, 40, 30, 12, 16, 40)
            ->tituloMarca(ReportTheme::brandName().' — Trilha de atividade · '.$conta)
            ->subtitulo(sprintf(
                'Gerado em %s · últimos %d dia(s) · %s · %s',
                HoraBr::agora(),
                $filtros['janela'],
                $pessoa ?? 'toda a equipe',
                $filtros['grupo'] === null
                    ? 'todos os tipos'
                    : (TrilhaConta::GRUPOS[$filtros['grupo']]['label'] ?? $filtros['grupo'])
            ))
            ->header(self::COLUNAS);

        $vazio = true;
        foreach ($this->linhas($query) as $linha) {
            $vazio = false;
            $xlsx->linha(
                $linha,
                // Só o TIPO recebe cor: pintar a linha inteira num relatório de 13 colunas
                // transforma evidência em cartaz. O vermelho é reservado ao que foi barrado.
                [3 => $this->hexDaLinha($linha)],
                [6 => XlsxReport::FMT_BRL],
            );
        }

        if ($vazio) {
            $xlsx->vazio('Nenhum registro no período com estes filtros.');
        }

        $xlsx->fechar();

        return response()->download($tmp, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * PDF da trilha — MESMA query filtrada, colunas reduzidas.
     *
     * ⚠️ **O PDF leva MENOS colunas que CSV/XLSX, de propósito.** A4 retrato não comporta as 13
     * colunas do arquivo de trabalho sem virar sopa de letras, então aqui ficam as sete que
     * contam a história (quando, quem, tipo, ação, o quê, quanto, de onde) e o rodapé avisa
     * onde estão método, rota, caminho, status e dispositivo. Um relatório ilegível não
     * sustenta conclusão nenhuma — que é a mesma razão de o XLSX pintar só a coluna do tipo.
     *
     * @param  array{janela: int, membro: int|null, grupo: string|null}  $filtros
     */
    public function pdf(Builder $query, string $filename, string $conta, array $filtros, ?string $pessoa)
    {
        $total = (clone $query)->count();

        $linhas = [];
        foreach ((clone $query)->with('ator')->orderByDesc('created_at')->limit(self::LIMITE_LINHAS_PDF)->cursor() as $log) {
            $detalhes = is_array($log->detalhes) ? $log->detalhes : [];
            $grupo = TrilhaConta::grupo($log->acao);

            $linhas[] = [
                'quando' => $log->created_at?->format('d/m/Y H:i') ?? '',
                'pessoa' => trim(($log->ator?->name ?? 'Sistema').' '.($log->ator?->sobrenome ?? '')),
                'tipo' => TrilhaConta::GRUPOS[$grupo]['label'] ?? '',
                'hex' => TrilhaConta::GRUPOS[$grupo]['hex'] ?? ReportTheme::NEUTRO,
                'acao' => TrilhaConta::verbo($log->acao),
                // Só o que foi BARRADO puxa vermelho: pintar mais que isso transforma
                // evidência em cartaz (mesma regra do XLSX).
                'acao_hex' => in_array($log->acao, [TrilhaConta::NEGADO, TrilhaConta::COTA_ESTOUROU], true)
                    ? ReportTheme::IRREGULAR
                    : '#374151',
                'descricao' => TrilhaConta::objeto($log),
                'valor' => TrilhaConta::valor($log),
                'ip' => (string) ($log->ip ?? ''),
            ];
        }

        return PdfReport::render('reports.trilha-atividade', [
            'conta' => $conta,
            'pessoa' => $pessoa,
            'janela' => $filtros['janela'],
            'grupoLabel' => $filtros['grupo'] === null
                ? 'Todos os tipos'
                : (TrilhaConta::GRUPOS[$filtros['grupo']]['label'] ?? $filtros['grupo']),
            'linhas' => $linhas,
            'total' => $total,
            'truncado' => $total > count($linhas),
            'gerado_em' => HoraBr::agora(),
        ])->download($filename);
    }

    /**
     * Linhas do arquivo, uma por registro da trilha.
     *
     * @return \Generator<int, array<int, string|float|null>>
     */
    private function linhas(Builder $query): \Generator
    {
        $enviadas = 0;

        foreach ($query->with('ator')->orderByDesc('created_at')->cursor() as $log) {
            if ($enviadas >= self::LIMITE_LINHAS) {
                yield [
                    '', '', '', 'AVISO', '',
                    'Export truncado em '.number_format(self::LIMITE_LINHAS, 0, ',', '.')
                        .' linhas. Reduza o período ou filtre por pessoa para levar o restante.',
                    null, '', '', '', '', '', '',
                ];

                return;
            }

            $enviadas++;
            $detalhes = is_array($log->detalhes) ? $log->detalhes : [];

            yield [
                $log->created_at?->format('d/m/Y H:i:s') ?? '',
                trim(($log->ator?->name ?? 'Sistema').' '.($log->ator?->sobrenome ?? '')),
                $log->ator?->email ?? '',
                TrilhaConta::GRUPOS[TrilhaConta::grupo($log->acao)]['label'] ?? '',
                TrilhaConta::verbo($log->acao),
                TrilhaConta::objeto($log),
                TrilhaConta::valor($log),
                (string) ($detalhes['metodo'] ?? ''),
                (string) ($detalhes['caminho'] ?? ''),
                (string) ($detalhes['rota'] ?? ''),
                (string) ($detalhes['status'] ?? ''),
                (string) ($log->ip ?? ''),
                (string) ($detalhes['agente'] ?? ''),
            ];
        }
    }

    /** @param array<int, string|float|null> $linha */
    private function hexDaLinha(array $linha): string
    {
        return in_array($linha[4], [
            TrilhaConta::verbo(TrilhaConta::NEGADO),
            TrilhaConta::verbo(TrilhaConta::COTA_ESTOUROU),
        ], true) ? ReportTheme::IRREGULAR : ReportTheme::NEUTRO;
    }
}
