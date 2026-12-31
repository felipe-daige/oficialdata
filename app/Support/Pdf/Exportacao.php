<?php

namespace App\Support\Pdf;

use App\Support\HoraBr;
use App\Support\PdfReport;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Exportação: a lista de auditoria ou de trabalho de uma tela (trilha de atividade, consentimento LGPD,
 * alertas, acervo e processos). O chamador monta o recorte e as linhas; aqui saem o resumo por tipo, o
 * que pede atenção, os registros agrupados por dia, os avisos de recorte e a procedência.
 *
 * Tudo cabe numa folha em fluxo, num DOM só: sem a passada de contagem das partes, o tempo de 1.500 linhas
 * fica dentro de uma requisição, e a faixa do dia repetida no alto da página ganha ", Continuação".
 */
final class Exportacao
{
    /** Teto do PDF. A planilha da mesma tela leva até 50.000 linhas. */
    public const LIMITE = 1500;

    private const ATENCAO = 5;

    /** Linhas por trecho desenhado (ver Documento::parte). Mede-se no pico de memória: cerca de 0,2 MB por linha. */
    private const TRECHO = 250;

    private const CONECTIVOS = ['a', 'à', 'ao', 'as', 'com', 'da', 'das', 'de', 'do', 'dos', 'e', 'em', 'na', 'nas', 'no', 'nos', 'o', 'os', 'ou', 'para', 'pela', 'pelo', 'por', 'sem'];

    private const DIAS = ['Domingo', 'Segunda-Feira', 'Terça-Feira', 'Quarta-Feira', 'Quinta-Feira', 'Sexta-Feira', 'Sábado'];

    /** Largura de cada coluna em px. "O Que Aconteceu" fica com o resto dos 682. */
    private const LARGURAS = ['hora' => 56, 'quem' => 104, 'icone' => 22, 'valor' => 84, 'origem' => 112];

    /** Emoji não tem glyph nas fontes do PDF e sairia como lixo: cai antes de imprimir. */
    private const EMOJI = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]\s*/u';

    /** Identificadores que nunca quebram: e-mail, CPF, CNPJ (também o alfanumérico), número CNJ e IPv4. */
    private const IDENTIFICADOR = '~[\w.+-]+@[\w-]+(?:\.[\w-]+)+|\b\d{3}\.\d{3}\.\d{3}-\d{2}\b|\b[0-9A-Z]{2}\.[0-9A-Z]{3}\.[0-9A-Z]{3}/[0-9A-Z]{4}-\d{2}\b|\b\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}\b|\b(?:\d{1,3}\.){3}\d{1,3}\b~u';

    /**
     * @param  array<string, mixed>  $doc  titulo, prefixo (2 letras do Nº), chave (identifica o documento), recorte e
     *                                     lembrete (rótulo => valor), unidade ([singular, plural]), colunas (chave => rótulo:
     *                                     hora, quem, valor, origem), procedencia (rótulo => valor) e restante (onde fica o
     *                                     que não coube). Opcionais: rotuloTotal, complemento, porTipo (icone, rotulo, n),
     *                                     atencao (rotulo [singular, plural], total, linhas), avisos, inicio, nota, secoes,
     *                                     vazio, tipo (Conferencia), emitidoEm, larguras, quemMono e acaoLiteral (texto de terceiro,
     *                                     como a movimentação do tribunal, sai sem Title Case).
     * @param  iterable<array<string, mixed>>  $linhas  Do mais recente ao mais antigo: dia (Y-m-d), hora, quem, icone, acao,
     *                                                  descricao, valor, origem, alerta. O que passa do teto é ignorado.
     * @param  int  $total  Registros do recorte, inclusive os que ficam fora do PDF.
     */
    public static function pdf(array $doc, iterable $linhas, int $total, ?string $senha = null): string
    {
        $colunas = $doc['colunas'];
        $quemMono = $doc['quemMono'] ?? false;
        $larguras = array_intersect_key(($doc['larguras'] ?? []) + self::LARGURAS, $colunas + ['icone' => true]);
        $larguras['acao'] = 682 - array_sum($larguras);
        // Até duas linhas da descrição na coluna; o que passa vira uma linha de detalhe embaixo.
        $caberia = (int) (($larguras['acao'] - 16) / 6.4) * 2;
        $hash = hash_init('sha256');
        $dias = [];
        $impressas = 0;
        foreach ($linhas as $linha) {
            if ($impressas === self::LIMITE) {
                break;
            }
            $impressas++;
            $linha += ['hora' => '', 'quem' => '', 'icone' => '', 'descricao' => '', 'valor' => null, 'origem' => '', 'alerta' => false];
            hash_update($hash, json_encode($linha, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
            $linha['acao'] = ($doc['acaoLiteral'] ?? false) ? (string) $linha['acao'] : self::titulo((string) $linha['acao']);
            $descricao = trim((string) preg_replace('/\s+/u', ' ', (string) $linha['descricao']));
            $linha['detalhes'] = [];
            if (mb_strlen($descricao) > $caberia) {
                // Teor longo desce em pedaços: uma linha da tabela nunca passa de uma página.
                $linha['detalhes'] = array_map(self::junto(...), explode("\n", wordwrap($descricao, 1200, "\n")));
                $descricao = '';
            }
            $linha['descricao'] = self::junto($descricao);
            $origem = (string) $linha['origem'];
            if (isset($colunas['origem']) && mb_strlen($origem) > 15) {
                // O IPv6 não cabe na coluna e não pode quebrar: desce inteiro para a linha de detalhe.
                $linha['detalhes'][] = 'Origem: <span class="origem">'.e($origem).'</span>';
                $origem = '';
            } elseif ($origem === '') {
                $origem = '-';
            }
            // Células já prontas: a linha é o que mais se repete no documento, e o dompdf cobra por nó.
            $linha['antes'] = array_map(static fn ($coluna) => [$coluna === 'hora' || $quemMono ? 'hora' : '', (string) $linha[$coluna]],
                array_keys(array_intersect_key($colunas, ['hora' => 1, 'quem' => 1])));
            $linha['depois'] = array_map(static fn ($coluna) => $coluna === 'valor'
                ? ['valor-rs'.($linha['valor'] === null ? ' vazio-rs' : ''), $linha['valor'] ?? '-']
                : ['origem', $origem], array_keys(array_intersect_key($colunas, ['valor' => 1, 'origem' => 1])));
            $linha['classe'] = trim(($linha['alerta'] ? 'alerta' : '').($linha['detalhes'] ? ' comdetalhe' : ''));
            $dias[$linha['dia']][] = $linha;
        }
        $sha256 = hash_final($hash);
        $chave = PdfReport::hashDocumento($doc['prefixo'], $doc['chave'], $total, $sha256);
        $unidade = $doc['unidade'];
        $quantos = static fn (int $n, array $nomes) => number_format($n, 0, ',', '.').' '.($n === 1 ? $nomes[0] : $nomes[1]);
        $grupos = [];
        foreach ($dias as $dia => $doDia) {
            $data = CarbonImmutable::createFromFormat('!Y-m-d', $dia);
            $grupos[] = ['chave' => $dia, 'rotulo' => self::DIAS[$data->dayOfWeek].', '.$data->format('d/m/Y'),
                'n' => $quantos(count($doDia), $unidade), 'linhas' => $doDia];
        }
        $avisos = $doc['avisos'] ?? [];
        $fim = null;
        if ($impressas > 0 && $impressas < $total) {
            $de = self::periodo(array_key_last($dias), array_key_first($dias));
            array_unshift($avisos, ['rotuloRessalva' => 'Recortado', 'texto' => 'Aqui vão os '.number_format($impressas, 0, ',', '.')
                .' mais recentes, '.$de.'. Os '.number_format($total, 0, ',', '.').' '.$doc['restante'].'.']);
            $anteriores = isset($doc['inicio']) ? ', '.self::periodo($doc['inicio'], array_key_last($dias)) : '';
            $fim = 'Os '.$quantos($total - $impressas, [mb_strtolower($unidade[0]), mb_strtolower($unidade[1])])
                .' anteriores'.$anteriores.', '.$doc['restante'].'.';
        }
        $atencao = $doc['atencao'] ?? null;
        if ($atencao && $atencao['linhas']) {
            $atencao['linhas'] = array_map(static fn ($l) => ['acao' => ($doc['acaoLiteral'] ?? false) ? (string) $l['acao'] : self::titulo((string) $l['acao']),
                'descricao' => self::junto(Str::limit((string) ($l['descricao'] ?? ''), 140)).(mb_strlen((string) ($l['origem'] ?? '')) > 15
                    ? '<br>Origem: <span class="origem">'.e($l['origem']).'</span>' : ''),
                'origem' => mb_strlen((string) ($l['origem'] ?? '')) > 15 ? '' : ($l['origem'] ?? '')] + $l,
                array_slice($atencao['linhas'], 0, self::ATENCAO));
            $nota = $quantos($atencao['total'], $atencao['rotulo']);
            $atencao['nota'] = $atencao['total'] > count($atencao['linhas']) ? count($atencao['linhas']).' de '.$nota : $nota;
        } else {
            $atencao = null;
        }
        $porTipo = array_map(static fn ($tipo) => ['rotulo' => self::titulo((string) $tipo['rotulo'])] + $tipo, $doc['porTipo'] ?? []);
        if (count($porTipo) > 5) {
            $outros = array_sum(array_column(array_slice($porTipo, 4), 'n'));
            $porTipo = [...array_slice($porTipo, 0, 4), ['icone' => 'lista', 'rotulo' => 'Outros', 'n' => $outros]];
        }

        // Trechos de até TRECHO linhas, cortados de preferência na troca de dia: só um trecho fica na memória por vez.
        $trechos = [[]];
        $noTrecho = 0;
        foreach ($grupos as $grupo) {
            $resto = $grupo['linhas'];
            while ($resto) {
                if (count($resto) > self::TRECHO - $noTrecho && $noTrecho >= self::TRECHO / 2) {
                    $trechos[] = [];
                    $noTrecho = 0;
                }
                $parte = array_splice($resto, 0, self::TRECHO - $noTrecho);
                $trechos[array_key_last($trechos)][] = ['linhas' => $parte] + $grupo;
                $noTrecho += count($parte);
                if ($resto) {
                    $trechos[] = [];
                    $noTrecho = 0;
                }
            }
        }
        $ultimo = array_key_last($trechos);

        return Documento::render('pdf.exportacao.index', [
            'paginas' => [['fluxo' => true, 'trechos' => array_map(static fn ($doTrecho, $i) => [
                'grupos' => $doTrecho, 'primeiro' => $i === 0, 'ultimo' => $i === $ultimo,
            ], $trechos, array_keys($trechos))]],
            'estilos' => 'pdf.exportacao._estilos',
            'titulo' => $doc['titulo'],
            'numero' => $doc['prefixo'].'-'.implode('-', str_split(substr($chave, 0, 8), 4)),
            'lembrete' => $doc['lembrete'],
            'recorte' => $doc['recorte'],
            'identificadores' => array_keys(array_filter($doc['recorte'], static fn ($valor) => preg_match(self::IDENTIFICADOR, (string) $valor, $achado) === 1
                && $achado[0] === (string) $valor)),
            'rotuloTotal' => $doc['rotuloTotal'] ?? 'Registros no Período',
            'totalImpresso' => $quantos($total, $unidade),
            'complemento' => $doc['complemento'] ?? '',
            'porTipo' => $porTipo,
            'maiorTipo' => max([1, ...array_column($porTipo, 'n')]),
            'avisos' => $avisos,
            'atencao' => $atencao,
            'colunas' => $colunas,
            'larguras' => $larguras,
            'vazio' => $doc['vazio'] ?? 'Nenhum Registro no Período',
            'fim' => $fim,
            'nota' => $doc['nota'] ?? null,
            'secoes' => array_map(static function (array $secao): array {
                $secao['itens'] = array_map(static fn (array $item) => array_map(
                    static fn ($valor) => is_string($valor) ? (string) preg_replace(self::EMOJI, '', $valor) : $valor, $item), $secao['itens']);

                return $secao;
            }, $doc['secoes'] ?? []),
            'prova' => [
                'camposProcedencia' => $doc['procedencia'] + [mb_convert_case($unidade[1], MB_CASE_TITLE).' Neste PDF' => number_format($impressas, 0, ',', '.')
                    .' de '.number_format($total, 0, ',', '.')],
                'sha256' => $sha256,
                'rotuloSha' => 'Impressão Digital dos Registros',
                'tipo' => $doc['tipo'] ?? 'doc',
                'hashDocumento' => $chave,
            ],
            'emitidoEm' => $doc['emitidoEm'] ?? now(),
        ], senha: $senha);
    }

    /** Dia e hora de São Paulo de um instante guardado em UTC. Data sem hora fica no próprio dia. */
    public static function quando(?DateTimeInterface $instante, bool $comHora = true): array
    {
        if ($instante === null) {
            return ['dia' => '0001-01-01', 'hora' => ''];
        }
        $local = $comHora ? CarbonImmutable::instance($instante)->setTimezone(HoraBr::FUSO) : CarbonImmutable::instance($instante);

        return ['dia' => $local->format('Y-m-d'), 'hora' => $comHora ? $local->format('H:i') : ''];
    }

    /** "de 24/11 a 22/12/2026", com o ano só no fim quando é o mesmo. */
    private static function periodo(string $de, string $ate): string
    {
        [$de, $ate] = [CarbonImmutable::createFromFormat('!Y-m-d', $de), CarbonImmutable::createFromFormat('!Y-m-d', $ate)];
        if ($de->isSameDay($ate)) {
            return 'em '.$ate->format('d/m/Y');
        }

        return 'de '.$de->format($de->year === $ate->year ? 'd/m' : 'd/m/Y').' a '.$ate->format('d/m/Y');
    }

    /** "Acesso negado" vira "Acesso Negado". Sigla e palavra já maiúscula ficam como estão; conectivo, em minúscula. */
    private static function titulo(string $texto): string
    {
        return (string) preg_replace_callback('/(?<=\s)\p{Ll}[\p{Ll}\p{M}]*/u', static fn ($m) => in_array($m[0], self::CONECTIVOS, true)
            ? $m[0] : mb_strtoupper(mb_substr($m[0], 0, 1)).mb_substr($m[0], 1), Str::ucfirst($texto));
    }

    /** Texto escapado com cada identificador preso numa linha só. */
    private static function junto(string $texto): string
    {
        return (string) preg_replace_callback(self::IDENTIFICADOR, static fn ($m) => '<span class="junto">'.$m[0].'</span>', e(preg_replace(self::EMOJI, '', $texto)));
    }
}
