<?php

namespace App\Services\Accounts\Export;

use App\Models\AccountActivityLog;
use App\Support\CsvExport;
use App\Support\HoraBr;
use App\Support\Pdf\Exportacao;
use App\Support\Reports\ReportTheme;
use App\Support\Reports\XlsxReport;
use App\Support\TrilhaConta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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

    /** Ícone de cada grupo no PDF: cinza, nunca uma etiqueta colorida. */
    private const ICONES = [
        TrilhaConta::GRUPO_NAVEGACAO => 'olho',
        TrilhaConta::GRUPO_ARQUIVOS => 'baixar',
        TrilhaConta::GRUPO_CONSUMO => 'dinheiro',
        TrilhaConta::GRUPO_DADOS => 'documento',
        TrilhaConta::GRUPO_EQUIPE => 'pessoas',
    ];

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
            ->tituloMarca(ReportTheme::brandName().', Trilha de atividade · '.$conta)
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
     * PDF da trilha: MESMA query filtrada, colunas reduzidas e no máximo `Exportacao::LIMITE` registros.
     *
     * ⚠️ **O PDF leva MENOS colunas que CSV/XLSX, de propósito.** A4 retrato não comporta as 13 colunas
     * do arquivo de trabalho; ficam hora, pessoa, o que aconteceu, valor e origem, e a última página
     * diz onde estão método, rota, caminho, status e dispositivo. O tipo é um ícone cinza; só o que foi
     * barrado ganha cor, e os barrados abrem o documento em "Pedem Atenção".
     *
     * @param  array{janela: int, membro: int|null, grupo: string|null, desde: \DateTimeInterface}  $filtros
     */
    public function pdf(Builder $query, string $filename, string $conta, array $filtros, ?string $pessoa, string $geradoPor)
    {
        $porAcao = (clone $query)->selectRaw('acao, count(*) as total')->groupBy('acao')->pluck('total', 'acao');
        $total = (int) $porAcao->sum();
        $porGrupo = [];
        foreach ($porAcao as $acao => $n) {
            $porGrupo[TrilhaConta::grupo((string) $acao)] = ($porGrupo[TrilhaConta::grupo((string) $acao)] ?? 0) + (int) $n;
        }
        arsort($porGrupo);
        $barradas = [TrilhaConta::NEGADO, TrilhaConta::COTA_ESTOUROU];
        $totalBarrados = (int) $porAcao->only($barradas)->sum();
        $gasto = (float) (clone $query)->where('acao', TrilhaConta::CONSUMO)->sum(DB::raw("cast(detalhes->>'valor' as numeric)"));
        $linha = function (AccountActivityLog $log) use ($barradas): array {
            return Exportacao::quando($log->created_at) + [
                'quem' => trim(($log->ator?->name ?? 'Sistema').' '.($log->ator?->sobrenome ?? '')),
                'icone' => self::ICONES[TrilhaConta::grupo($log->acao)] ?? 'documento',
                'acao' => TrilhaConta::verbo($log->acao),
                'descricao' => TrilhaConta::objeto($log),
                'valor' => ($valor = TrilhaConta::valor($log)) === null ? null : number_format($valor, 2, ',', '.'),
                'origem' => (string) ($log->ip ?? ''),
                'alerta' => in_array($log->acao, $barradas, true),
            ];
        };
        $atencao = $totalBarrados === 0 ? [] : (clone $query)->whereIn('acao', $barradas)->with('ator')
            ->latest('created_at')->limit(5)->get()
            ->map(fn (AccountActivityLog $log) => ['quando' => HoraBr::de($log->created_at, 'd/m/Y H:i')] + $linha($log))->all();
        $periodo = HoraBr::de($filtros['desde'], 'd/m/Y').' a '.HoraBr::agora('d/m/Y');
        $tipos = $filtros['grupo'] === null ? 'Todos' : (TrilhaConta::GRUPOS[$filtros['grupo']]['label'] ?? $filtros['grupo']);
        $pessoas = $pessoa ?? 'Toda a Equipe, '.(clone $query)->distinct()->count('actor_user_id');
        $complemento = array_filter([
            $totalBarrados > 0 ? number_format($totalBarrados, 0, ',', '.').($totalBarrados === 1 ? ' barrado' : ' barrados') : null,
            $gasto > 0 ? 'R$ '.number_format($gasto, 2, ',', '.').' gastos' : null,
        ]);

        $pdf = Exportacao::pdf([
            'titulo' => 'Trilha de Atividade',
            'prefixo' => 'TR',
            'chave' => $conta.'|'.$filtros['janela'].'|'.$filtros['membro'].'|'.$filtros['grupo'],
            'recorte' => ['Conta' => $conta, 'Pessoas' => $pessoas, 'Período' => $periodo, 'Tipos' => $tipos],
            'lembrete' => ['Conta' => $conta, 'Período' => $periodo],
            'unidade' => ['Registro', 'Registros'],
            'colunas' => ['hora' => 'Hora', 'quem' => 'Pessoa', 'valor' => 'Valor em R$', 'origem' => 'Origem'],
            'complemento' => implode(', ', $complemento),
            'porTipo' => array_map(fn ($grupo, $n) => ['icone' => self::ICONES[$grupo], 'rotulo' => TrilhaConta::GRUPOS[$grupo]['label'], 'n' => $n],
                array_keys($porGrupo), $porGrupo),
            'atencao' => ['rotulo' => ['Barrado', 'Barrados'], 'total' => $totalBarrados, 'linhas' => $atencao],
            'inicio' => HoraBr::de($filtros['desde'], 'Y-m-d'),
            'restante' => 'estão na planilha desta tela',
            'nota' => 'Ficam só na planilha, por não caberem em A4: método, rota, caminho, status HTTP e dispositivo.',
            'procedencia' => ['Gerado por' => $geradoPor, 'Filtro' => ($pessoa ?? 'Toda a Equipe').', '.($filtros['grupo'] === null ? 'Todos os Tipos' : $tipos), 'Conta' => $conta],
        ], (clone $query)->with('ator')->orderByDesc('created_at')->orderByDesc('id')->limit(Exportacao::LIMITE)->get()->map($linha), $total);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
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
