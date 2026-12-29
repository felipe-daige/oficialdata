<?php

namespace App\Services\Relatorios\Conhecer;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Services\Relatorios\LeitorResultados;
use App\Support\Documento\Conferencia;
use App\Support\HoraBr;
use App\Support\Pdf\Documento as DocumentoPdf;
use App\Support\Pdf\TextoComprovante;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

/**
 * O PDF do Conhecer: três páginas de leitura, a do detalhe quando há o que detalhar e um comprovante por fonte
 * que respondeu. Lista pública não emite certidão: no lugar dela entra o registro da nossa busca.
 *
 * As folhas fixas são montadas em blocos de altura conhecida, com o texto medido antes: conteúdo que passa da
 * página faria o motor recusar o PDF inteiro. Só o detalhe e a relação de pessoas correm livres.
 */
class PdfConhecer
{
    public const VISTA = 'reports.relatorio.conhecer';

    private const LARGURA = 682;

    private const INICIO = 58;

    private const FIM = 1002;

    private const VAO = 18;

    public const MAX_PROCESSOS = 10;

    private const MAX_ACHADOS = 30;

    private const LINHA_FONTE = 38;

    /** Colunas do quadro de listas: título => [fontes do pedido, lista em que os sócios foram procurados]. */
    private const QUADRO = [
        'Federais' => [['ceis', 'cnep', 'cepim', 'leniencia', 'ceaf', 'improbidade'], null],
        'TCU' => [['tcu_cni_inidoneo', 'tcu_cni_inabilitado', 'tcu_contas_irregulares'], null],
        'Trabalho' => [['sit_trabalho_escravo'], null],
        'EUA' => [['ofac_sancoes'], 'ofac'],
        'ONU' => [['onu_sancoes'], 'onu'],
        'Europa' => [['ue_sancoes'], 'ue'],
        'R. Unido' => [['uk_sancoes'], 'uk'],
        'Offshore' => [['icij_offshore_leaks'], null],
        'Político' => [['pep_cgu'], 'pep'],
    ];

    private const JA_CERTO = ['identidade' => 'Cadastro Regular', 'vinculos' => 'Vínculos Identificados', 'dividas' => 'Nenhuma Dívida Encontrada',
        'processos' => 'Nenhum Processo Encontrado', 'trabalhista' => 'Nenhuma Dívida Trabalhista', 'integridade' => 'Nenhuma Sanção Encontrada'];

    public function __construct(private ResultadoConhecer $resultado, private LeitorResultados $leitor, private AchadosConhecer $achados) {}

    public function gerar(RelatorioPedido $pedido): string
    {
        $dados = $this->dados($pedido);
        $dir = sys_get_temp_dir().'/conhecer-'.bin2hex(random_bytes(8));
        File::makeDirectory($dir, 0700);
        try {
            // Um comprovante que não abre não pode derrubar o relatório: ele sai do índice e a fonte fica Sem Comprovante.
            $dados['anexos'] = array_filter(array_map(function (array $a) use ($dir) {
                $caminho = AnexosPdf::aceito($a['caminho'], $dir, $a['limite']);
                try {
                    $paginas = $caminho !== null ? AnexosPdf::paginas($caminho) : null;
                } catch (ProcessTimedOutException) {
                    $paginas = null;
                }

                return $paginas ? ['caminho' => $caminho, 'paginas' => $paginas] + $a : null;
            }, $dados['anexos']));

            $folhas = $this->folhas($pedido, $dados);
            $arquivos = array_values(array_unique(array_column($dados['anexos'], 'caminho')));

            return DocumentoPdf::render(self::VISTA, [
                'paginas' => $folhas,
                'estilos' => 'reports.relatorio._conhecer-estilos',
                'titulo' => $pedido->tipo_pessoa === 'PJ' ? 'Conhecer Empresa' : 'Conhecer Pessoa',
                'nome' => $this->nome($dados['resultado']['alvo']['nome']),
                'provas' => $this->provas($dados),
            ], anexos: $arquivos);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * @return array{resultado: array<string, mixed>, registros: array<string, array<string, mixed>>, anexos: array<string, array{caminho: string, limite: ?int}>}
     *                                                                                                                                                             `registros` e `anexos` por chave de fonte
     */
    public function dados(RelatorioPedido $pedido): array
    {
        $resultado = $this->resultado->montar($pedido);
        $lotes = GerarRelatorioJob::dadosDosLotes($pedido->todosLotes());
        $anexos = [];
        foreach (AnexosPdf::disponivel() ? $resultado['fontes'] : [] as $f) {
            $caminho = AnexosPdf::caminho($this->leitor->comprovante($lotes, $f['chave']), (int) $pedido->user_id);
            if ($caminho !== null && $this->respondeu($f)) {
                $anexos[$f['chave']] = ['caminho' => $caminho, 'limite' => config('relatorios.anexos.limite_paginas.'.$f['chave'])];
            }
        }
        $nomes = $this->nomesNasListas($pedido, $resultado);
        $resultado['fontes'] = array_map(fn (array $f) => $this->comOsSocios($f, $nomes), $resultado['fontes']);
        // As contas são das linhas que o índice mostra, já com a resposta sobre os sócios.
        $resultado['totais'] = ['responderam' => count(array_filter($resultado['fontes'], fn (array $f) => $f['visual'] !== 'sem')), 'total' => count($resultado['fontes'])];

        return ['resultado' => $resultado, 'registros' => $this->registros($pedido, $resultado, $nomes), 'anexos' => $anexos, 'nomes' => $nomes, 'lotes' => $lotes];
    }

    // ── Listas ──────────────────────────────────────────────────────────────────────────────────

    private function respondeu(array $fonte): bool
    {
        return in_array($fonte['situacao'], [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA], true);
    }

    /** O tom da fonte no desenho. Resposta sem peso de restrição pede conferência; cinza é só de quem não respondeu. */
    private function visual(array $fonte): string
    {
        return match (true) {
            ! $this->respondeu($fonte) => 'sem',
            $fonte['tom'] === 'restricao' => 'parar',
            in_array($fonte['tom'], ['alerta', 'neutro'], true) => 'conferir',
            default => 'ok',
        };
    }

    /** @return array<string, string> lista => fonte */
    private static function listas(): array
    {
        return AchadosConhecer::LISTAS + ['mte_escravo' => 'sit_trabalho_escravo'];
    }

    /** A lista fala do alvo e dos sócios: no índice vale o pior dos dois, como no registro. `proprio` é só o alvo. */
    private function comOsSocios(array $f, array $nomes): array
    {
        $f += ['visual' => $this->visual($f)];
        $f['proprio'] = $f['visual'];
        $respostas = array_values(array_filter(array_map(fn (array $n) => $n['listas'][array_search($f['chave'], self::listas(), true)] ?? null, $nomes)));
        if ($respostas !== []) {
            $pior = $this->pior($respostas);
            if ($pior['tom'] === 'sem' && $this->respondeu($f)) {
                $f['motivo'] ??= $pior['rotulo'] === 'Não Procurado' ? 'Faltam dados de algum sócio para procurar nesta lista.' : 'A lista não respondeu sobre os sócios.';
            }
            [$f['visual'], $f['rotulo']] = [$pior['tom'], self::resultadoDaLista($pior)];
        }

        return $f;
    }

    private static function resultadoDaLista(array $pior): string
    {
        return $pior['tom'] === 'ok' ? 'Nada Consta' : $pior['rotulo'];
    }

    /**
     * Cada nome procurado e o que cada lista disse dele. O alvo primeiro; depois, na empresa, sócios,
     * administradores e as empresas do caminho. Lista que não vale para o nome não entra.
     *
     * @return list<array{nome: string, papel: string, tipo: string, alvo: bool, mascara: ?string, listas: array<string, array{tom: string, rotulo: string}>}>
     */
    private function nomesNasListas(RelatorioPedido $pedido, array $r): array
    {
        $fontes = array_column($r['fontes'], null, 'chave');
        $listas = [];
        foreach (self::listas() as $lista => $chave) {
            // Empresa não entra na lista de cargos públicos: a linha dela no resultado é dos sócios.
            if (isset($fontes[$chave]) && ($lista !== 'pep' || $pedido->tipo_pessoa === 'PF')) {
                $f = $fontes[$chave];
                $listas[$lista] = ['tom' => $this->visual($f), 'rotulo' => $f['rotulo'] === 'Nada Consta' ? 'Não Está na Lista' : $f['rotulo']];
            }
        }
        $nomes = [['nome' => $r['alvo']['nome'], 'papel' => $pedido->tipo_pessoa === 'PJ' ? 'Empresa Consultada' : 'Pessoa Consultada', 'tipo' => $pedido->tipo_pessoa,
            'alvo' => true, 'mascara' => null, 'listas' => $listas]];
        $cadeia = $r['cadeia'];
        if ($cadeia === null || $cadeia['falhou']) {
            return $nomes;
        }

        $socios = (array) data_get($pedido->composicao, 'listas_socios') + ['achados' => [], 'sem_resposta' => array_keys(AchadosConhecer::LISTAS), 'nao_procurados' => []];
        $achados = $naoProcurados = [];
        foreach ($socios['achados'] as $a) {
            $achados[$a['nome']][$a['lista']] = true;
        }
        foreach ($socios['nao_procurados'] as $a) {
            $naoProcurados[$a['nome']][$a['lista']] = true;
        }
        // A chave é o nome como a busca o usou: o do resultado passou pela limpeza do texto, e um nome trocado
        // faria o achado sumir do quadro.
        $usado = fn (string $grupo, int $i, string $nome) => trim((string) data_get($pedido->composicao, "cadeia.{$grupo}.{$i}.nome", $nome));
        $todos = [
            ...array_map(fn (array $p, int $i) => [$p['nome'], $p['qualificacao'] ?? 'Sócio', $p['tipo'] ?? 'PF', $p['mascara'] ?? null, $usado('pessoas', $i, $p['nome'])], $cadeia['pessoas'], array_keys($cadeia['pessoas'])),
            ...array_map(fn (array $e, int $i) => [$e['nome'], 'Empresa Sócia', 'PJ', null, $usado('empresas', $i, $e['nome'])], $cadeia['empresas'], array_keys($cadeia['empresas'])),
        ];
        foreach ($todos as [$nome, $papel, $tipo, $mascara, $chave]) {
            $listas = [];
            foreach (['ofac', 'onu', 'ue', 'uk', 'pep'] as $lista) {
                if ($lista === 'pep' && $tipo === 'PJ') {
                    continue;
                }
                $listas[$lista] = match (true) {
                    isset($achados[$chave][$lista]) => ['tom' => 'conferir', 'rotulo' => $lista === 'pep' ? 'Possível Cargo Público' : 'Nome Parecido'],
                    isset($naoProcurados[$chave][$lista]) => ['tom' => 'sem', 'rotulo' => 'Não Procurado'],
                    in_array($lista, $socios['sem_resposta'], true) => ['tom' => 'sem', 'rotulo' => 'Sem Resposta'],
                    default => ['tom' => 'ok', 'rotulo' => 'Não Está na Lista'],
                };
            }
            $nomes[] = ['nome' => $nome, 'papel' => $papel, 'tipo' => $tipo, 'alvo' => false, 'mascara' => $mascara, 'listas' => $listas];
        }

        return $nomes;
    }

    /** @param  non-empty-list<array{tom: string, rotulo: string}>  $respostas */
    private function pior(array $respostas): array
    {
        $ordem = ['parar' => 0, 'conferir' => 1, 'sem' => 2, 'ok' => 3];
        usort($respostas, fn (array $a, array $b) => $ordem[$a['tom']] <=> $ordem[$b['tom']]);

        return $respostas[0];
    }

    /**
     * O registro da nossa busca, por lista. O alvo só entra na que fomos nós que procuramos: na revenda a busca é de
     * outro. Os sócios são sempre procurados na nossa base. Lista em que ninguém foi procurado não tem registro.
     */
    private function registros(RelatorioPedido $pedido, array $r, array $nomes): array
    {
        $registros = [];
        foreach ($r['fontes'] as $f) {
            $lista = array_search($f['chave'], self::listas(), true);
            if ($lista === false) {
                continue;
            }
            $nossa = $this->achados->naBaseLocal($f['chave']);
            $procurados = array_filter(array_map(fn (array $n) => ! $n['alvo'] || $nossa ? ($n['listas'][$lista] ?? null) : null, $nomes));
            if (array_filter($procurados, fn (array $x) => ! in_array($x['rotulo'], ['Sem Resposta', 'Não Consultado', 'Sem Conclusão', 'Não Procurado'], true)) === []) {
                continue;
            }
            $doAlvo = isset($procurados[0]) ? HoraBr::de($f['em'], 'd/m/Y \à\s H:i') : null;
            $dosSocios = array_diff_key($procurados, [0 => 0]) !== [] ? HoraBr::de($r['cadeia']['montada_em'] ?? null, 'd/m/Y \à\s H:i') : null;
            $pior = $this->pior(array_values($procurados));
            $registros[$f['chave']] = [
                'nome' => $f['nome'],
                'coluna' => array_search([$f['chave']], array_map(fn (array $c) => $c[0], self::QUADRO), true),
                'visual' => $pior['tom'],
                'resultado' => self::resultadoDaLista($pior),
                'em' => $doAlvo ?? $dosSocios ?? 'Não Informada',
                'emSocios' => $doAlvo !== null && $dosSocios !== null && $dosSocios !== $doAlvo ? (substr($dosSocios, 0, 10) === substr($doAlvo, 0, 10) ? substr($dosSocios, 11) : 'em '.$dosSocios) : null,
                'versao' => ($nossa ? $f['versao'] : null) ?? AchadosConhecer::versaoLegivel(data_get($pedido->composicao, "listas_versoes.{$lista}")) ?? 'Não Informada',
                'publica' => $this->publica($lista),
                'arquivos' => implode(', ', array_keys((array) config("listas_publicas.origens.{$lista}"))),
                'site' => (string) config("listas_publicas.sites.{$lista}"),
                'nomes' => $procurados,
            ];
        }

        return $registros;
    }

    private function publica(string $lista): string
    {
        return ['ofac' => 'Tesouro dos Estados Unidos (OFAC)', 'onu' => 'Conselho de Segurança da ONU', 'icij' => 'Consórcio Internacional de Jornalistas (ICIJ)',
            'mte_escravo' => 'Ministério do Trabalho e Emprego', 'pep' => 'Controladoria-Geral da União (CGU)', 'ue' => 'União Europeia', 'uk' => 'Governo do Reino Unido'][$lista];
    }

    /** Onde está a prova de cada fonte: `registro` se ela está na tabela das buscas, `depois` as páginas de anexo antes dela. */
    private function provas(array $dados): array
    {
        $provas = array_map(fn () => ['registro' => true], $dados['registros']);
        $depois = 0;
        $vistos = [];
        foreach ($dados['anexos'] as $chave => $a) {
            if (! isset($vistos[$a['caminho']])) {
                $vistos[$a['caminho']] = $depois;
                $depois += $a['paginas'];
            }
            $provas[$chave]['depois'] = $vistos[$a['caminho']];
        }

        return $provas;
    }

    // ── Folhas ──────────────────────────────────────────────────────────────────────────────────

    private function folhas(RelatorioPedido $pedido, array $dados): array
    {
        $r = $dados['resultado'];
        $processos = $this->processos($r['achados']);
        $cadeia = $this->cadeia($pedido, $dados);
        $confirmar = $this->confirmar($r, $dados['nomes']);
        $outros = array_values(array_filter($r['achados'], fn (array $a) => ! array_key_exists('lado', $a) && ! in_array($a['chave'], ['cadeia', $confirmar['chave'] ?? null], true)));
        $temCredito = ($r['credito']['score']['registros'] ?? []) !== [];

        $folhas = [['tipo' => 'capa']];

        // Página 2: situação, quem manda, listas, nome a confirmar; crédito e linha do tempo se couberem.
        $y = self::INICIO;
        $blocos = [];
        $por = function (string $tipo, int $altura, array $d) use (&$y, &$blocos) {
            $blocos[] = ['tipo' => $tipo, 'topo' => $y, 'altura' => $altura, 'd' => $d];
            $y += $altura + self::VAO;
        };
        $por('resumo', 66, ['campos' => $this->resumo($pedido, $dados['lotes'], $r)]);
        $por('cadeia', $cadeia['altura'], $cadeia);
        $reserva = $confirmar !== null ? 140 + self::VAO : 0;
        $credito = $r['credito'] !== null ? $this->credito($pedido, $r['credito']) : null;
        $cabem = fn (int $reserva) => min(8, intdiv(self::FIM - $y - $reserva - 122, 40));
        // Com muitos nomes, o quadro cede lugar ao crédito: todos estão nos registros.
        $comCredito = $cabem($reserva + ($credito['altura'] ?? 0) + self::VAO);
        $linhas = max(2, $credito !== null && $comCredito >= 4 ? $comCredito : $cabem($reserva));
        $quadro = $this->quadro($dados, $linhas);
        $por('quadro', 122 + 40 * count($quadro['linhas']), $quadro);
        if ($confirmar !== null) {
            $por('confirmar', 140, $confirmar);
        }
        if ($credito !== null && $y + $credito['altura'] <= self::FIM) {
            $por('credito', $credito['altura'], $credito);
            $credito = null;
        }
        $tempo = $this->tempo($r['linha_do_tempo']);
        if ($tempo !== null && $y + 128 <= self::FIM) {
            $por('tempo', 128, $tempo);
        }
        $folhas[] = ['tipo' => 'blocos', 'blocos' => $blocos];

        // Página 3 em diante: processos e fontes. O que não cabe desce para outra folha.
        $y = self::INICIO;
        $blocos = [];
        $virar = function () use (&$y, &$blocos, &$folhas) {
            $folhas[] = ['tipo' => 'blocos', 'blocos' => $blocos];
            [$y, $blocos] = [self::INICIO, []];
        };
        if ($credito !== null) {
            $por('credito', $credito['altura'], $credito);
        }
        $resumo = $this->resumoDosProcessos($r, $processos);
        $por('processos', $resumo['altura'], $resumo);
        $fontes = $r['fontes'];
        $titulo = "{$r['totais']['responderam']} de {$r['totais']['total']} Fontes Responderam";
        while ($fontes !== []) {
            $cabem = intdiv(self::FIM - $y - 34, self::LINHA_FONTE);
            if ($cabem < min(3, (int) ceil(count($fontes) / 2))) {
                $virar();

                continue;
            }
            $parte = array_splice($fontes, 0, $cabem * 2);
            $por('fontes', 34 + self::LINHA_FONTE * (int) ceil(count($parte) / 2), ['titulo' => $titulo, 'fontes' => $parte]);
            $titulo = 'Fontes, Continuação';
        }
        $avisos = $this->avisos($r['fontes']);
        if (($devolvido = self::devolvido($pedido)) !== null) {
            $avisos[] = ['nome' => 'Valor Devolvido', 'texto' => "{$devolvido} voltou para o seu saldo pelo que não foi entregue."];
        }
        $titulo = 'O Que Faltou e Por Quê';
        while ($avisos !== []) {
            // A última linha pode encostar no rodapé: uma folha inteira para um aviso só seria pior.
            $cabem = intdiv(self::FIM + 12 - $y - 30, 38);
            if ($cabem < 1) {
                $virar();

                continue;
            }
            $parte = array_splice($avisos, 0, $cabem);
            $por('avisos', 30 + 38 * count($parte), ['titulo' => $titulo, 'avisos' => $parte]);
            $titulo = 'O Que Faltou, Continuação';
        }
        $virar();
        // Nome a conferir que não coube no quadro ganha folha própria; os outros estão nos registros.
        foreach (array_chunk($quadro['resto'], 20) as $i => $linhasDoQuadro) {
            $folhas[] = ['tipo' => 'blocos', 'blocos' => [['tipo' => 'quadro', 'topo' => self::INICIO, 'altura' => 122 + 40 * count($linhasDoQuadro),
                'd' => ['titulo' => 'Nomes Para Confirmar, Continuação', 'linhas' => $linhasDoQuadro, 'fora' => 0, 'resto' => []] + $quadro]]] + ($i === 0 ? ['parte' => 'quadro'] : []);
        }

        if ($processos !== [] || $outros !== [] || $temCredito) {
            $folhas[] = ['tipo' => 'detalhe', 'fluxo' => true, 'parte' => 'detalhe',
                'processos' => array_slice($processos, 0, self::MAX_PROCESSOS), 'totalProcessos' => count($processos),
                'outros' => array_slice($outros, 0, self::MAX_ACHADOS), 'totalOutros' => count($outros),
                'registrosCredito' => array_slice($r['credito']['score']['registros'] ?? [], 0, 20), 'totalCredito' => count($r['credito']['score']['registros'] ?? [])];
        }
        if ($cadeia['cortou']) {
            $folhas[] = ['tipo' => 'pessoas', 'fluxo' => true, 'parte' => 'pessoas', 'cadeia' => $r['cadeia'], 'empresas' => $r['empresas'], 'vias' => $this->vias($r['cadeia'])];
        }

        if ($dados['registros'] !== []) {
            $folhas[] = ['tipo' => 'registro', 'fluxo' => true, 'parte' => 'registro', 'registros' => $dados['registros'], 'nomes' => array_map(
                fn (array $n) => ['documento' => $n['alvo'] ? $r['alvo']['documento'] : $n['mascara']] + $n, $dados['nomes'])];
        }

        $folhas[0]['capa'] = $this->capa($pedido, $r, $this->ondeEsta($r, $folhas, $processos, $confirmar));

        return $folhas;
    }

    /** Toda fonte sem resposta, com o motivo. As de mesmo motivo dividem a linha enquanto os nomes couberem. */
    private function avisos(array $fontes): array
    {
        $avisos = $aberta = [];
        foreach ($fontes as $f) {
            $texto = $f['motivo'] ?? ($f['visual'] === 'sem' ? 'A fonte não respondeu no momento da consulta.' : null);
            if (blank($texto)) {
                continue;
            }
            $texto = DesenhoConhecer::cabe($texto, 350, 13.33, linhas: 2);
            $i = $aberta[$texto] ?? null;
            $juntos = $i !== null ? "{$avisos[$i]['nome']}; {$f['nome']}" : '';
            if ($i !== null && DesenhoConhecer::linhas($juntos, 296, 13.33, 'SemiBold') <= 2) {
                $avisos[$i]['nome'] = $juntos;

                continue;
            }
            $avisos[] = ['nome' => $f['nome'], 'texto' => $texto];
            $aberta[$texto] = array_key_last($avisos);
        }

        return $avisos;
    }

    /**
     * Onde ler mais de cada passo: `partes` são nomes de `$paginaDe`, `paginas` são folhas fixas já conhecidas e
     * `cortou` diz que nem tudo coube no detalhe.
     *
     * @return array<string, array{partes: list<string>, paginas: list<int>, cortou: bool}>
     */
    private function ondeEsta(array $r, array $folhas, array $processos, ?array $confirmar): array
    {
        $doBloco = [];
        foreach ($folhas as $i => $folha) {
            foreach ($folha['blocos'] ?? [] as $bloco) {
                $doBloco[$bloco['tipo']] ??= $i + 1;
            }
        }
        $detalhe = collect($folhas)->firstWhere('tipo', 'detalhe') ?? ['processos' => [], 'outros' => []];
        $noDetalhe = array_flip([...array_column($detalhe['processos'], 'chave'), ...array_column($detalhe['outros'], 'chave')]);
        // O mesmo processo em duas fontes tem um cartão só.
        $numero = fn (array $a) => preg_replace('/\D/', '', array_column($a['campos'], 1, 0)['Número']) ?: $a['chave'];
        $cartao = array_column(array_map(fn (array $p) => [$numero($p), $p['chave']], $processos), 1, 0);
        $porChave = array_column($r['achados'], null, 'chave');

        $onde = [];
        foreach ($r['tarefas'] as $t) {
            $partes = $paginas = [];
            $cortou = false;
            foreach ($t['achados'] as $chave) {
                $chave = array_key_exists('lado', $porChave[$chave]) ? $cartao[$numero($porChave[$chave])] : $chave;
                match (true) {
                    $chave === 'cadeia' => $paginas[] = $doBloco['cadeia'],
                    $chave === ($confirmar['chave'] ?? null) => $paginas[] = $doBloco['confirmar'],
                    isset($noDetalhe[$chave]) => $partes[] = 'achado:'.$chave,
                    default => $cortou = true,
                };
            }
            if ($t['chave'] === 'credito') {
                $paginas[] = $doBloco['credito'];
            }
            if ($t['chave'] === 'falta') {
                $paginas[] = $doBloco['avisos'] ?? $doBloco['fontes'];
            }
            $onde[$t['chave']] = ['partes' => $partes, 'paginas' => $paginas, 'cortou' => $cortou];
        }

        return $onde;
    }

    /** Por qual empresa se chega a cada sócia: o caminho das pessoas passa por elas. @return array<string, string> */
    private function vias(?array $cadeia): array
    {
        $vias = [];
        foreach ($cadeia['pessoas'] ?? [] as $p) {
            $caminho = array_slice(array_values((array) ($p['caminho'] ?? [])), 1);
            foreach ($caminho as $i => $nome) {
                $vias[$nome] ??= $i === 0 ? 'Direto' : implode(' > ', array_map(TextoComprovante::nome(...), array_slice($caminho, 0, $i)));
            }
        }
        foreach ($cadeia['empresas'] ?? [] as $e) {
            $vias[$e['nome']] ??= (int) ($e['nivel'] ?? 1) <= 1 ? 'Direto' : AchadosConhecer::VAZIO;
        }

        return $vias;
    }

    /** O texto do passo com as páginas dentro: "2 processos em TJSP, com detalhes na Pág. 4. O que depende de quem lê." */
    public static function passo(array $t, array $paginaDe, int $px): string
    {
        $paginas = array_values(array_unique([...$t['onde']['paginas'], ...array_map(fn (string $p) => $paginaDe[$p] ?? 0, $t['onde']['partes'])]));
        sort($paginas);
        $lugar = match (count($paginas)) {
            0 => '',
            1 => "na Pág. {$paginas[0]}",
            2 => "nas Págs. {$paginas[0]} e {$paginas[1]}",
            default => "a partir da Pág. {$paginas[0]}",
        };
        $lugar = $lugar === '' ? '' : ', '.($t['onde']['cortou'] ? 'parte deles' : 'com detalhes').' '.$lugar;

        return DesenhoConhecer::cabe($t['texto'].$lugar.'.'.($t['acao'] !== null ? ' '.$t['acao'] : ''), 610, $px, linhas: 2);
    }

    private function capa(RelatorioPedido $pedido, array $r, array $onde): array
    {
        $nome = $this->nome($r['alvo']['nome']);
        // O nome sai sempre inteiro: o comprido só fica menor.
        [$px, $entre] = DesenhoConhecer::linhas($nome, 440, 22, 'Bold') <= 2 ? [22, 26] : [16, 20];
        $topo = max(48, DesenhoConhecer::linhas($nome, 440, $px, 'Bold') * $entre + 20) + 18;
        $frase = DesenhoConhecer::linhas($r['resposta']['frase'], 520, 16);
        $faixa = 100 + 21 * $frase;

        $partes = array_column($r['partes'], null, 'chave');
        $daFonte = array_column($r['fontes'], 'parte', 'chave') + ['cadastro' => 'identidade', 'razao' => 'identidade', 'cadeia' => 'vinculos', 'falencia' => 'processos', 'socios' => 'integridade', 'credito' => 'dividas'];
        // A página do passo só existe depois de medir as folhas: a view a encaixa entre o que achamos e a ação.
        $tarefas = array_map(fn (array $t) => ['parte' => $daFonte[$t['chave']] ?? 'trabalhista', 'titulo' => DesenhoConhecer::cabe($t['titulo'], 560, 16, 'SemiBold'),
            'texto' => $t['texto'], 'acao' => $t['acao'], 'onde' => $onde[$t['chave']]], $r['tarefas']);
        $rodape = self::FIM - 100;
        // Com muitas tarefas, a linha delas aperta para as seis perguntas respirarem.
        $linha = count($tarefas) > 3 ? 52 : 60;
        $lista = $tarefas === [] ? 0 : 32 + $linha * count($tarefas);

        $figura = DesenhoConhecer::FIGURA[$pedido->tipo_pessoa];
        $y = $topo + $faixa + 6;
        $escala = min(1, ($rodape - 12 - $lista - $y) / $figura['altura']);
        $altura = (int) floor($figura['altura'] * $escala);
        $perguntas = array_map(function (array $p, int $i) use ($figura, $escala) {
            $px = $escala > .85 && DesenhoConhecer::linhas($p['resposta'], 330, 18, 'Bold') === 1 ? 18 : 16;

            return ['px' => $px, 'resposta' => DesenhoConhecer::cabe($p['resposta'], 330, $px, 'Bold'), 'meio' => ($figura['centro'] + $figura['passo'] * $i) * $escala,
                'pagina' => in_array($p['chave'], ['identidade', 'vinculos', 'integridade'], true) ? 2 : 3] + $p;
        }, $r['partes'], array_keys($r['partes']));

        $yLista = $y + $altura + 4;
        $certos = [];
        foreach (array_filter($partes, fn (array $p) => $p['tom'] === 'ok') as $chave => $p) {
            $n = count($p['fontes']);
            $certos[] = ['titulo' => self::JA_CERTO[$chave], 'texto' => $chave === 'vinculos' ? $p['resposta'] : ($n === 1 ? '1 Fonte Consultada' : "{$n} Fontes Consultadas")];
        }
        $yCertos = $yLista + ($lista > 0 ? $lista + 12 : 0);
        $certos = array_slice($certos, 0, 2 * max(0, intdiv($rodape - 12 - $yCertos - 32, 46)));

        return ['nome' => $nome, 'px' => $px, 'entre' => $entre, 'documento' => ($pedido->tipo_pessoa === 'PJ' ? 'CNPJ ' : 'CPF ').$r['alvo']['documento'],
            'pergunta' => $r['pergunta'], 'resposta' => $r['resposta'], 'visual' => ['nada' => 'ok', 'conferir' => 'conferir', 'falta' => 'sem', 'parar' => 'parar'][$r['resposta']['codigo']],
            'yFaixa' => $topo, 'faixa' => $faixa, 'yFigura' => $y, 'figura' => DesenhoConhecer::figura($pedido->tipo_pessoa, array_column($r['partes'], 'tom')),
            'larguraFigura' => $figura['largura'] * $escala, 'alturaFigura' => $altura, 'perguntas' => $perguntas, 'tarefas' => $tarefas, 'linha' => $linha, 'yLista' => $yLista, 'certos' => $certos,
            'yCertos' => $yCertos, 'yRodape' => $rodape, 'totais' => $r['totais'], 'url' => Conferencia::url('rel', PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento))];
    }

    private function resumo(RelatorioPedido $pedido, array $lotes, array $r): array
    {
        $situacao = DesenhoConhecer::cabe($r['partes'][0]['resposta'], 150, 15, 'Bold');
        if ($pedido->tipo_pessoa === 'PF') {
            $nascimento = TextoComprovante::data($pedido->dados_identificacao['nascimento_iso'] ?? null);
            $atuais = count(array_filter($r['empresas'], fn (array $e) => ! $e['encerrada']));

            return ['Situação do CPF' => $situacao, 'Nascimento' => $nascimento ?? 'Não Informado',
                'Idade' => empty($pedido->dados_identificacao['nascimento_confirmado']) ? 'Não Confirmada' : $r['alvo']['resumo'], 'Empresas Atuais' => (string) $atuais];
        }
        $atividade = collect((array) ($lotes['cnaes'] ?? []))->firstWhere('principal', true)['descricao'] ?? null;

        return ['Situação' => $situacao, 'Aberta em' => TextoComprovante::data($lotes['data_inicio_atividade'] ?? $pedido->dados_identificacao['data_inicio_atividade'] ?? null) ?? 'Não Informado',
            'Atividade' => DesenhoConhecer::cabe((string) ($atividade ?? 'Não Informada'), 150, 15, 'Bold'), 'Capital' => TextoComprovante::reais($lotes['capital_social'] ?? null) ?? 'Não Informado'];
    }

    // ── Quem manda ──────────────────────────────────────────────────────────────────────────────

    private function cadeia(RelatorioPedido $pedido, array $dados): array
    {
        $r = $dados['resultado'];
        $pf = $pedido->tipo_pessoa === 'PF';
        $c = $r['cadeia'];
        $alvo = trim($r['alvo']['nome']);
        $aConfirmar = [];
        foreach ($dados['nomes'] as $n) {
            $aConfirmar[$n['nome']] = in_array('conferir', array_column($n['listas'], 'tom'), true);
        }

        $nos = [];
        foreach ($pf ? $r['empresas'] : [] as $e) {
            $nos[] = ['nome' => $e['nome'], 'papel' => $e['encerrada'] ? 'Encerrada' : ($e['qualificacao'] ?? 'Sócio'), 'tipo' => 'PJ', 'nivel' => 1, 'pai' => $alvo, 'atencao' => false, 'documento' => $e['cnpj']];
        }
        $pais = [];
        foreach ($c['pessoas'] ?? [] as $p) {
            $caminho = array_values((array) ($p['caminho'] ?? []));
            foreach ($caminho as $i => $passo) {
                $pais[$passo] ??= $i > 0 ? $caminho[$i - 1] : null;
            }
        }
        foreach ($c['empresas'] ?? [] as $e) {
            $nos[] = ['nome' => $e['nome'], 'papel' => 'Empresa Sócia', 'tipo' => 'PJ', 'nivel' => max(1, (int) ($e['nivel'] ?? 1)), 'pai' => $pais[$e['nome']] ?? $alvo, 'atencao' => $aConfirmar[$e['nome']] ?? false];
        }
        foreach ($c['pessoas'] ?? [] as $p) {
            $caminho = (array) ($p['caminho'] ?? []);
            $nos[] = ['nome' => $p['nome'], 'papel' => $p['qualificacao'] ?? 'Sócio', 'tipo' => $p['tipo'] ?? 'PF', 'nivel' => max(1, (int) ($p['nivel'] ?? 1)), 'pai' => end($caminho) ?: $alvo,
                'atencao' => $aConfirmar[$p['nome']] ?? false, 'documento' => $p['mascara'] ?? null];
        }
        // Nome a confirmar nunca fica de fora do desenho por falta de lugar.
        usort($nos, fn (array $a, array $b) => $b['atencao'] <=> $a['atencao']);

        $desenho = $this->desenharNos($nos, ['nome' => $alvo, 'tipo' => $pedido->tipo_pessoa]);
        $avisos = [];
        if (! $pf) {
            $avisos[] = $c['aviso'];
            if ($c['falhou']) {
                $avisos[] = 'A busca dos sócios não respondeu. Peça o contrato social.';
            } elseif (! $c['completa']) {
                $avisos[] = 'Falta confirmar: '.rtrim((string) ($c['motivo'] ?? 'a cadeia não foi fechada'), '.').'.'.($c['cortada'] ? ' Há mais sócios do que os mostrados aqui.' : '');
            }
        }
        $avisos = array_map(fn (string $t) => DesenhoConhecer::cabe($t, 670, 13, linhas: 2), $avisos);
        $alturaAvisos = array_sum(array_map(fn (string $t) => 17 * DesenhoConhecer::linhas($t, 670, 13), $avisos)) + ($avisos === [] ? 0 : 6);
        $vazio = $nos === [] ? ($pf ? ($r['partes'][1]['tom'] === 'ok' ? 'Nenhuma Empresa Encontrada' : 'A Busca de Empresas Não Respondeu') : 'Nenhum Sócio Informado') : null;

        return ['titulo' => $pf ? 'Empresas Desta Pessoa' : 'Quem Manda na Empresa', 'vazio' => $vazio, 'avisos' => $avisos, 'desenho' => $desenho,
            'alturaDesenho' => $vazio !== null ? 26 : $desenho['altura'], 'altura' => 30 + ($vazio !== null ? 26 : $desenho['altura']) + $alturaAvisos, 'cortou' => $desenho['fora'] > 0 || max([1, ...array_column($nos, 'nivel')]) > 1];
    }

    /** Um nível só: o alvo em cima e os outros embaixo. Mais de um: colunas da esquerda para a direita. */
    private function desenharNos(array $nos, array $alvo): array
    {
        $niveis = $nos === [] ? 1 : min(4, max(array_column($nos, 'nivel')));
        $emPe = $niveis === 1;
        $porNivel = [];
        foreach ($nos as $no) {
            $porNivel[min(4, $no['nivel'])][] = $no;
        }
        $limite = $emPe ? 5 : 3;
        $fora = 0;
        $colunas = [];
        foreach ($porNivel as $nivel => $grupo) {
            if (count($grupo) > $limite) {
                $sobra = count($grupo) - $limite + 1;
                $fora += $sobra;
                $grupo = [...array_slice($grupo, 0, $limite - 1), ['nome' => 'Mais '.$sobra, 'papel' => null, 'tipo' => 'mais', 'nivel' => $nivel, 'pai' => null, 'atencao' => false, 'sobra' => $sobra]];
            }
            $colunas[$nivel] = $grupo;
        }
        $linhas = $colunas === [] ? 1 : max(array_map('count', $colunas));
        $altura = $emPe ? 206 : 100 * max(2, $linhas);
        $larguraCol = $emPe ? self::LARGURA / max(1, count($colunas[1] ?? [1])) : self::LARGURA / ($niveis + 1);

        $pos = [$alvo['nome'] => $emPe ? [self::LARGURA / 2, 20] : [$larguraCol / 2, $altura / 2 - 24]];
        $saida = [['nome' => $alvo['nome'], 'papel' => $alvo['tipo'] === 'PJ' ? 'Empresa Consultada' : 'Pessoa Consultada', 'tipo' => $alvo['tipo'], 'atencao' => false, 'x' => $pos[$alvo['nome']][0], 'y' => $pos[$alvo['nome']][1],
            'largura' => $emPe ? 500 : $larguraCol, 'linhas' => $emPe ? 1 : 2]];
        foreach ($colunas as $nivel => $grupo) {
            foreach ($grupo as $i => $no) {
                $xy = $emPe ? [$larguraCol * ($i + .5), 122] : [$larguraCol * ($nivel + .5), $altura * ($i + .5) / count($grupo) - 24];
                $pos[$no['nome']] ??= $xy;
                $saida[] = $no + ['x' => $xy[0], 'y' => $xy[1], 'largura' => $larguraCol, 'linhas' => 2];
            }
        }
        $ligacoes = [];
        foreach (array_slice($saida, 1) as $no) {
            [$px, $py] = $pos[$no['pai'] ?? ''] ?? $pos[$alvo['nome']];
            if ($no['tipo'] === 'mais' && ! $emPe) {
                continue;
            }
            $ligacoes[] = $emPe ? [$px, 78, $no['x'], 96] : [$px + 27, $py, $no['x'] - 27, $no['y']];
        }

        return ['altura' => (int) $altura, 'fora' => $fora, 'linhas' => DesenhoConhecer::ligacoes(self::LARGURA, (int) $altura, $ligacoes), 'nos' => array_map(fn (array $n) => [
            'sigla' => $n['tipo'] === 'mais' ? '+'.$n['sobra'] : $this->sigla($n['nome']),
            'nome' => $n['tipo'] === 'mais' ? null : DesenhoConhecer::cabe($this->nome($n['nome']), $n['largura'] - 12, 13, 'SemiBold', $n['linhas']),
            'papel' => $n['papel'] === null ? null : DesenhoConhecer::cabe($n['atencao'] ? 'Confirmar Nome' : $n['papel'], $n['largura'] - 8, 12),
            // Nas colunas não há altura para o documento: ele está na relação completa.
            'documento' => $emPe ? ($n['documento'] ?? null) : null,
        ] + $n, $saida)];
    }

    // ── Listas e nome a confirmar ───────────────────────────────────────────────────────────────

    private function quadro(array $dados, int $limite): array
    {
        $fontes = array_column($dados['resultado']['fontes'], null, 'chave');
        $linhas = [];
        foreach ($dados['nomes'] as $n) {
            $celulas = [];
            foreach (self::QUADRO as $titulo => [$chaves, $lista]) {
                if (! $n['alvo']) {
                    $celulas[$titulo] = $n['listas'][$lista]['tom'] ?? null;

                    continue;
                }
                $doAlvo = array_values(array_intersect_key($fontes, array_flip($chaves)));
                // A linha dos sócios na lista de cargos não é da empresa.
                $doAlvo = $n['tipo'] === 'PJ' && $lista === 'pep' ? [] : $doAlvo;
                $celulas[$titulo] = $doAlvo === [] ? null : $this->pior(array_map(fn (array $f) => ['tom' => $f['proprio'], 'rotulo' => ''], $doAlvo))['tom'];
            }
            // O pior tom manda; a quantidade só desempata.
            $peso = array_sum(array_map(fn (?string $t) => ['parar' => 10000, 'conferir' => 100, 'sem' => 1][$t ?? ''] ?? 0, $celulas));
            $linhas[] = ['nome' => DesenhoConhecer::cabe($this->nome($n['nome']), 148, 13, 'SemiBold'), 'papel' => DesenhoConhecer::cabe($n['papel'], 148, 12), 'sigla' => $this->sigla($n['nome']),
                'tipo' => $n['tipo'], 'atencao' => ! $n['alvo'] && in_array('conferir', $celulas, true), 'celulas' => $celulas, 'peso' => $n['alvo'] ? PHP_INT_MAX : $peso];
        }
        usort($linhas, fn (array $a, array $b) => $b['peso'] <=> $a['peso']);
        $tons = array_merge(...array_map(fn (array $l) => array_values($l['celulas']), $linhas));
        $cortadas = array_slice($linhas, $limite);
        $resto = array_values(array_filter($cortadas, fn (array $l) => $l['atencao']));
        $linhas = array_slice($linhas, 0, $limite);
        // O título acompanha o pior quadradinho; nome parecido nunca vira sanção.
        $titulo = match (true) {
            in_array('parar', $tons, true) => 'Consta em Lista de Sanção',
            in_array('conferir', $tons, true) => 'Há Nome Para Confirmar nas Listas',
            in_array('sem', $tons, true) => 'Faltou Resposta em Alguma Lista',
            default => 'Nenhum Nome em Lista de Sanção',
        };

        return ['titulo' => $titulo, 'colunas' => array_map(fn (array $c) => $c[0][0], self::QUADRO), 'linhas' => $linhas, 'fora' => count($cortadas) - count($resto), 'resto' => $resto];
    }

    private function confirmar(array $r, array $nomes): ?array
    {
        $achados = array_values(array_filter($r['achados'], fn (array $a) => $a['tipo'] === 'nome'));
        if ($achados === []) {
            return null;
        }
        $campos = array_column($achados[0]['campos'], 1, 0);
        $veio = fn (string ...$rotulos) => implode(', ', array_filter(array_map(fn (string $x) => ($campos[$x] ?? AchadosConhecer::VAZIO) === AchadosConhecer::VAZIO ? null : $campos[$x], $rotulos)));
        $cargo = $achados[0]['titulo'] === 'Possível Cargo Público';
        $pessoa = collect($nomes)->firstWhere('nome', $campos['Nome Pesquisado']);
        $doAlvo = $pessoa['alvo'] ?? true;
        $curto = fn (string $t, string $peso = 'Regular', int $px = 14) => DesenhoConhecer::cabe($t, 262, $px, $peso);
        $periodo = $veio('Início') !== '' ? 'De '.$veio('Início').($veio('Fim') !== '' ? ' até '.$veio('Fim') : '') : '';

        return [
            'chave' => $achados[0]['chave'],
            'titulo' => $cargo ? 'Falta Confirmar o Cargo Público' : 'Falta Confirmar Se É o Mesmo Nome',
            'mais' => count($achados) - 1,
            'proximo' => isset($achados[1]) ? 'achado:'.$achados[1]['chave'] : null,
            'esquerda' => ['rotulo' => $doAlvo ? 'Consultado' : 'Sócio', 'nome' => $curto($this->nome($campos['Nome Pesquisado']), 'Bold', 16),
                'documento' => $doAlvo ? $r['alvo']['documento'] : ($pessoa['mascara'] ?? null), 'texto' => $curto($doAlvo ? $r['alvo']['resumo'] : $pessoa['papel'])],
            'direita' => ['rotulo' => $curto('Lista Oficial, '.($cargo ? 'CGU' : $this->fonteDoNome($achados[0]['detalhe'])), 'SemiBold', 13), 'nome' => $curto($this->nome($campos['Nome na Lista']), 'Bold', 16),
                'texto' => $curto($cargo ? ($veio('Função', 'Órgão') ?: 'Cargo não informado') : ($veio('País') !== '' ? 'País: '.$veio('País') : 'País não informado')),
                'outro' => $curto($cargo ? ($periodo ?: 'Período não informado') : ($veio('Nascimento') !== '' ? 'Nascimento: '.$veio('Nascimento') : 'Nascimento não informado'))],
        ];
    }

    private function fonteDoNome(string $detalhe): string
    {
        return trim((string) substr((string) strrchr($detalhe, ','), 1));
    }

    // ── Processos, crédito, tempo e decisão ─────────────────────────────────────────────────────

    /** O mesmo número em dois sistemas é um processo só. @return list<array<string, mixed>> */
    private function processos(array $achados): array
    {
        $processos = [];
        foreach ($achados as $a) {
            if (! array_key_exists('lado', $a)) {
                continue;
            }
            $campos = array_column($a['campos'], 1, 0);
            $numero = preg_replace('/\D/', '', $campos['Número']) ?: $a['chave'];
            $processos[$numero] ??= $a + ['mapa' => $campos];
        }

        return array_values($processos);
    }

    private function resumoDosProcessos(array $r, array $processos): array
    {
        $parte = collect($r['partes'])->firstWhere('chave', 'processos');
        $titulo = $parte['tom'] === 'ok' && $processos === [] ? 'Nenhum Processo Encontrado' : 'Está Sendo Processada? '.$parte['resposta'];
        if ($processos === []) {
            return ['titulo' => $titulo, 'altura' => 52, 'processos' => [], 'texto' => $parte['tom'] === 'sem' ? 'Sem a resposta dos tribunais, não dá para dizer que não há processo.'
                : ($parte['tom'] === 'ok' ? 'Nenhum tribunal consultado trouxe processo com este documento.' : 'O detalhe está na página seguinte.')];
        }
        $anos = [];
        $valores = ['cobrada' => 0, 'autora' => 0];
        foreach ($processos as $p) {
            $lado = $p['lado'] ?? 'outro';
            if (preg_match('/(\d{4})$/', $p['mapa']['Início'], $m)) {
                $anos[(int) $m[1]][$lado] = ($anos[(int) $m[1]][$lado] ?? 0) + 1;
            }
            if (isset($valores[$lado])) {
                $valores[$lado] += (int) TextoComprovante::centavos($p['mapa']['Valor']);
            }
        }
        $barras = [];
        if ($anos !== []) {
            $ultimo = max(array_keys($anos));
            $maior = max(array_map('array_sum', array_intersect_key($anos, array_flip(range($ultimo - 4, $ultimo)))));
            foreach (range($ultimo - 4, $ultimo) as $ano) {
                $barras[$ano] = ['total' => array_sum($anos[$ano] ?? []), 'pedacos' => array_map(fn (int $n) => max(3, (int) round(84 * $n / $maior)), $anos[$ano] ?? [])];
            }
        }
        $foraDosAnos = count($processos) - array_sum(array_column($barras, 'total'));
        $soma = array_sum($valores);

        return ['titulo' => DesenhoConhecer::cabe($titulo, 670, 18, 'Bold'), 'altura' => $soma > 0 ? 226 : 186, 'barras' => $barras, 'primeiro' => 'achado:'.$processos[0]['chave'], 'foraDosAnos' => $foraDosAnos,
            'processos' => array_map(fn (array $p) => ['lado' => $p['lado'], 'titulo' => DesenhoConhecer::cabe(implode(', ', array_filter([['cobrada' => 'Ré', 'autora' => 'Autora'][$p['lado'] ?? ''] ?? null,
                $p['mapa']['Classe'] !== AchadosConhecer::VAZIO ? $p['mapa']['Classe'] : 'Processo'])), 220, 14, 'SemiBold'), 'numero' => DesenhoConhecer::cabe($p['mapa']['Número'], 220, 13),
                'inicio' => $p['mapa']['Início'] !== AchadosConhecer::VAZIO ? $p['mapa']['Início'] : 'Sem Data', 'valor' => $p['mapa']['Valor'] !== AchadosConhecer::VAZIO ? $p['mapa']['Valor'] : 'Sem Valor'], array_slice($processos, 0, 3)),
            // Fatia pequena ainda precisa de lugar para o texto dela.
            'fatias' => $soma === 0 ? [] : array_map(fn (int $v) => ['valor' => TextoComprovante::reais($v / 100), 'parte' => $v === $soma ? 100 : max(28, min(72, (int) round(100 * $v / $soma)))], array_filter($valores))];
    }

    private function credito(RelatorioPedido $pedido, array $c): array
    {
        $s = $c['score'];
        $entregue = isset($s['score']) || in_array($s['situacao'], [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA], true);

        return ['entregue' => $entregue, 'altura' => $entregue ? 126 : 76, 'score' => is_numeric($s['score'] ?? null) ? (int) $s['score'] : null, 'faixa' => $s['score_faixa'] ?? null,
            // O CreditoRelatorio escreve para o R1; aqui a frase é curta.
            'negativacoes' => match ($s['situacao']) {
                LeitorResultados::POSITIVA => ($n = count($s['registros'])) > 0 ? ($n === 1 ? '1 Registro' : "{$n} Registros") : 'Há Registros',
                LeitorResultados::NEGATIVA => 'Nenhum Registro',
                default => 'Não Informado',
            },
            'valor' => TextoComprovante::reais($s['valor_total'] ?? null) ?? 'Não Informado',
            'renda' => TextoComprovante::reais($c['renda']['renda_presumida'] ?? null),
            'em' => HoraBr::de($s['em'], 'd/m/Y \à\s H:i'),
            'devolvido' => self::devolvido($pedido)];
    }

    /**
     * O que voltou para o saldo pelo que não foi entregue, a parte do bloco e a do crédito. Pedido isento registra
     * o acerto sem devolver nada: só o que voltou de verdade é dito.
     */
    public static function devolvido(RelatorioPedido $pedido): ?string
    {
        $valor = (float) data_get($pedido->composicao, 'estornos_parciais.cobertura', 0) + (float) data_get($pedido->composicao, 'estornos_parciais.credito', 0);

        return $valor > 0 && ! $pedido->isento() ? TextoComprovante::reais($valor) : null;
    }

    /** Um ponto por ano: o começo e os cinco mais recentes. */
    private function tempo(array $fatos): ?array
    {
        $anos = [];
        foreach ($fatos as $f) {
            $anos[$f['ano']][] = $f['texto'];
        }
        if (count($anos) < 2) {
            return null;
        }
        $mostrar = count($anos) > 6 ? [array_key_first($anos), ...array_slice(array_keys($anos), -5)] : array_keys($anos);
        $largura = self::LARGURA / count($mostrar);

        return ['titulo' => 'O Que Mudou Desde '.array_key_first($anos), 'cortou' => count($anos) > 6, 'pontos' => array_map(fn (int $ano) => ['ano' => $ano,
            'texto' => DesenhoConhecer::cabe(implode(', ', $anos[$ano]), $largura - 10, 13, 'SemiBold', 3),
            'atencao' => preg_match('/Processo|Dívida|Óbito/u', implode(' ', $anos[$ano])) === 1], $mostrar)];
    }

    // ── Texto ───────────────────────────────────────────────────────────────────────────────────

    private function nome(string $nome): string
    {
        return TextoComprovante::nome($nome);
    }

    private function sigla(string $nome): string
    {
        $palavras = preg_split('/[^\pL\d]+/u', preg_replace('/\b(LTDA|S\/?A|EIRELI|ME|EPP|DE|DA|DO|DAS|DOS|E)\b/iu', '', $nome) ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return mb_strtoupper(mb_substr($palavras[0] ?? '?', 0, 1).mb_substr($palavras[1] ?? '', 0, 1));
    }
}
