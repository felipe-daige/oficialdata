<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\CertidaoPedido;
use App\Models\Investigacao;
use App\Models\PesquisaPreviaPedido;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Investigacao\Cruzamento\EnderecoMaisProvavel;
use App\Support\Bem;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\NomeFonte;
use App\Support\Pdf\Documento as DocumentoPdf;
use App\Support\Pdf\OrigemComprovante;
use App\Support\Pdf\ResultadoFonte;
use App\Support\Pdf\TextoComprovante;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * O Dossiê do Caso: o caso do Estúdio (motivo, pessoas, papéis e consultas) em cinco folhas fixas,
 * seguidas dos comprovantes das consultas. Desenho: docs/plataforma/pdf.md ("Dossiê do Caso").
 *
 * Leitura pura do acervo da conta: não consulta origem, não cobra e não chama a IA. A leitura com
 * IA chega pronta e conferida ({@see LeituraAssistida}); sem ela a folha 4 não existe.
 *
 * 🔴 Tempo e memória limitados por teto: até {@see self::MAX_PESSOAS} fichas lidas e até
 * {@see self::MAX_ANEXOS} comprovantes anexados. O que passa do teto é declarado na folha 1
 * ("Recortado") e no fim da tabela de anexos ("Fim do Recorte"), nunca cortado em silêncio.
 */
final class DossieCaso
{
    public const MAX_PESSOAS = 12;

    public const MAX_ANEXOS = 40;

    /** Família do Estúdio => [título, pergunta, ícone, o que fazer quando falta]. */
    private const FAMILIAS = [
        'localizar' => ['Onde Encontrar', 'Onde ele está?', 'alfinete', 'Consultar Endereços e Telefones'],
        'bens' => ['Bens', 'O que ele tem?', 'casa', 'Pesquisar Imóveis e Veículos'],
        'rural' => ['Imóvel Rural', 'Tem imóvel rural?', 'mapa', 'Consultar CAR e SIGEF'],
        'dividas' => ['Dívidas e Protestos', 'Quanto ele já deve?', 'dinheiro', 'Consultar Protestos e Dívida Ativa'],
        'processos' => ['Processos', 'Quem mais cobra?', 'balanca', 'Fazer a Busca Processual Nacional'],
        'vinculos' => ['Vínculos', 'Com quem ele se liga?', 'pessoas', 'Consultar Participações Societárias'],
        'certidoes' => ['Certidões', 'Há certidão positiva?', 'certificado', 'Emitir as Certidões Federais'],
        'credito' => ['Crédito e Renda', 'Ele tem como pagar?', 'porcento', 'Consultar Score e Renda Presumida'],
    ];

    /** As mesmas finalidades e a mesma ordem dos atalhos do Estúdio (`estudio-familias.js`). */
    private const MOTIVOS = [
        'Cobrança de Dívida' => ['Devedor', ['localizar', 'bens', 'dividas', 'processos', 'vinculos', 'credito']],
        'Localizar Parte de Processo' => ['Parte', ['localizar', 'processos', 'vinculos']],
        'Análise de Risco' => ['Analisado', ['certidoes', 'processos', 'dividas', 'credito']],
    ];

    /** Tipo da conclusão do Resumo do Caso => título. */
    private const CONCLUSOES = [
        'cobrar' => 'O Que Dá Para Cobrar', 'citar' => 'Onde Citar', 'risco' => 'Risco do Negócio',
        'achamos' => 'O Que Achamos', 'comece' => 'Comece Por Aqui',
    ];

    /** Estados em que a fonte de fato respondeu. */
    private const RESPONDIDOS = ['Consta', 'Nada Consta', 'Encontrado', 'Não Encontrado'];

    private const GRAVIDADE = ['Consta' => 0, 'Encontrado' => 1, 'Sem Emissão' => 2, 'Em Andamento' => 3, 'Nada Consta' => 4, 'Não Encontrado' => 5, 'Fora do Ar' => 6];

    /** Forma da cadeia => o que aconteceu com a matrícula, antes do nome de quem recebeu. */
    private const DESTINOS = [
        'compra_e_venda' => 'vendida para', 'heranca_partilha' => 'partilhada para', 'doacao' => 'doada para',
        'arrematacao' => 'arrematada por', 'adjudicacao' => 'adjudicada a', 'integralizacao' => 'integralizada em',
    ];

    /** Ônus de constrição => como o título do aviso de transmissão posterior o nomeia. */
    private const CONSTRICOES = [
        'penhora' => 'da Penhora', 'indisponibilidade' => 'da Indisponibilidade',
        'arresto' => 'do Arresto', 'sequestro' => 'do Sequestro',
    ];

    public function __construct(
        private EnderecoMaisProvavel $enderecos,
        private LeituraMatricula $matriculas,
        private RuralLoteEstudio $rural,
    ) {}

    /**
     * A leitura do caso, sem anexos, páginas, hash nem IA: é o que o PDF imprime e não cria arquivo.
     * As lacunas saem sem o recorte dos comprovantes, que só existe em {@see self::montar()}.
     *
     * `bens.lista` traz também os bens de outras pessoas do caso, separados por `grupo` (`em_nome`, `saiu`, `outros`).
     *
     * @return array{motivo: ?string, motivoTexto: string, papelRaiz: string, familias: list<string>,
     *     pessoas: list<array<string,mixed>>, raiz: array<string,mixed>, blocos: array<string,array<string,mixed>>,
     *     bens: array{resumo: list<array<string,mixed>>, lista: list<array<string,mixed>>, total: int, imoveis: int,
     *     veiculos: int, saiu: int, empresas_imoveis: int}, transferencias: list<array<string,mixed>>,
     *     execucao: ?array<string,mixed>, relacoes: array{arestas: list<array>, papeis: array<string,string>},
     *     respostas: list<array<string,mixed>>, atencao: list<array<string,mixed>>, linha: list<array<string,mixed>>,
     *     fatosDaLinha: list<array<string,mixed>>, matriculas: Collection, lacunas: list<array<string,mixed>>}
     */
    public function leitura(Investigacao $caso): array
    {
        $u = (int) $caso->user_id;
        $motivoTexto = trim((string) $caso->finalidade_lgpd);
        $motivo = collect(array_keys(self::MOTIVOS))->first(fn ($m) => Str::startsWith(Str::lower($motivoTexto), Str::lower($m)));
        [$papelRaiz, $familias] = self::MOTIVOS[$motivo] ?? ['Alvo', []];

        $pessoas = $this->pessoas($caso, $u);
        $docs = array_column($pessoas, 'documento');
        $blocos = $this->blocos($u, $docs);
        foreach ($pessoas as $i => $p) {
            if ($p['nome'] === null) {
                $b = $blocos[$p['documento']]['cadastro']['bloco'] ?? [];
                $pessoas[$i]['nome'] = TextoComprovante::nome((string) ($b['razao_social'] ?? $b['nome'] ?? '')) ?: Documento::formatar($p['documento']);
            }
        }
        $raiz = $pessoas[0];
        $familias = $familias ?: array_values(array_unique(array_filter(array_map(
            self::familia(...), array_keys($blocos[$raiz['documento']] ?? [])))));
        $familias = array_values(array_intersect(array_keys(self::FAMILIAS), $familias));

        $matriculas = $this->matriculas($u, $raiz);
        $transferencias = $this->transferencias($matriculas, $raiz);
        // Venda de uma parte ou recompra: o imóvel segue em nome dele, a transferência é só história.
        $saidas = array_values(array_filter($transferencias, fn ($t) => ! $t['ficou']));
        $bens = $this->bens($u, $docs, $saidas, $matriculas);
        $execucao = $this->execucao($blocos[$raiz['documento']] ?? []);
        foreach (array_reverse($saidas) as $t) {
            array_unshift($bens['lista'], ['tipo' => 'imovel', 'bem' => Str::limit('Matrícula '.$t['matricula'], 28), 'placa' => false, 'descricao' => '',
                'onde' => Str::limit($t['cartorio'] ?: 'Registro de Imóveis', 34), 'onde_detalhe' => Str::limit($t['forma'].' em '.$t['data']->format('d/m/Y'), 34),
                'situacao' => $execucao && $t['data']->greaterThan($execucao['data']) ? 'Após a Ação' : 'Transferido', 'tom' => 'alerta', 'ordem' => 0, 'fonte' => '', 'anexo' => $t['anexo'],
                'grupo' => 'saiu', 'documento' => $raiz['documento']]);
        }
        $relacoes = $this->relacoes($caso, $pessoas);
        foreach ($pessoas as $i => $p) {
            if ($i > 0) {
                $pessoas[$i]['papel'] = $relacoes['papeis'][$p['documento']] ?? $p['papel'];
            }
        }
        $pessoas[0]['papel'] = $papelRaiz;
        foreach ($pessoas as $i => $p) {
            $pessoas[$i] += $this->achado($blocos[$p['documento']] ?? []);
        }

        // Quem recebeu um imóvel e está no caso é dito pelo nome e pelo papel.
        $noCaso = array_column(array_slice($pessoas, 1), null, 'documento');
        foreach ($transferencias as $i => $t) {
            $quem = $noCaso[$t['para_documento']] ?? null;
            $transferencias[$i]['frase'] = $quem === null ? null : ($t['ficou'] ? 'Parte da ' : '').'Matrícula '.$t['matricula'].' '.(self::DESTINOS[$t['forma_chave']] ?? 'transferida para')
                .' '.$quem['nome'].($quem['papel'] === 'No Caso' ? '' : ', '.mb_strtolower($quem['papel']));
        }

        $respostas = array_map(fn ($f) => $this->resposta($f, $raiz, $blocos[$raiz['documento']] ?? [], $bens, $transferencias), $familias);
        $atencao = $this->atencao($raiz, $blocos[$raiz['documento']] ?? [], $transferencias, $execucao, $matriculas);
        $fatosDaLinha = $this->fatosDaLinha($pessoas, $blocos, $transferencias, $execucao);
        $linha = self::cortarLinha($fatosDaLinha);
        $lacunas = $this->lacunas($raiz, $familias, $blocos, $bens, null, $motivo);

        return compact('motivo', 'motivoTexto', 'papelRaiz', 'familias', 'pessoas', 'blocos', 'bens', 'transferencias',
            'execucao', 'relacoes', 'respostas', 'atencao', 'linha', 'fatosDaLinha', 'matriculas', 'lacunas') + ['raiz' => $pessoas[0]];
    }

    /**
     * A leitura no formato da tela do Resumo do Caso (chave `leitura` do JSON).
     *
     * @param  ?string  $vistoEm  ISO da visita anterior de quem lê; null = nada é novo.
     * @param  ?array{centavos:int, por:int, em:string}  $valorDivida
     * @return array<string,mixed>
     */
    public function resumo(Investigacao $caso, ?string $vistoEm = null, ?array $valorDivida = null): array
    {
        $pecas = $this->leitura($caso);
        ['motivo' => $motivo, 'motivoTexto' => $motivoTexto, 'raiz' => $raiz, 'blocos' => $blocos, 'bens' => $bens] = $pecas;
        $doDevedor = $blocos[$raiz['documento']] ?? [];
        $tipo = $doDevedor === [] ? 'comece' : match ($motivo) {
            'Cobrança de Dívida' => 'cobrar',
            'Localizar Parte de Processo' => 'citar',
            'Análise de Risco' => 'risco',
            default => 'achamos',
        };

        $doMotivo = $motivo !== null ? self::MOTIVOS[$motivo][1] : $pecas['familias'];
        $pergunta = fn (string $familia) => $this->pergunta($familia, $pecas, $vistoEm);

        return self::semTravessao([
            'motivo' => $motivo ?? ($motivoTexto !== '' ? 'Outro Motivo' : 'Sem Motivo'),
            'motivo_livre' => $motivo === null && $motivoTexto !== '' ? $motivoTexto : null,
            'papel' => $pecas['papelRaiz'],
            'raiz' => ['nome' => $raiz['nome'], 'documento' => $raiz['documento'],
                'documento_formatado' => (string) Documento::formatar($raiz['documento']), 'tipo' => $raiz['tipo']],
            'pessoas' => count($pecas['pessoas']),
            'ultima_consulta' => $this->ultimaConsulta($blocos, 'd/m/Y H:i'),
            'consultas' => array_sum(array_map('count', $blocos)),
            'valor_divida' => $valorDivida,
            'conclusao' => [
                'tipo' => $tipo,
                'titulo' => self::CONCLUSOES[$tipo],
                'numeros' => match ($tipo) {
                    'cobrar' => $this->numerosDaCobranca($pecas, $valorDivida),
                    'citar' => $this->numerosDaCitacao($raiz, $doDevedor),
                    'risco' => $this->numerosDoRisco($doDevedor),
                    default => [],
                },
                'itens' => $tipo === 'comece' ? [] : array_map(fn ($a) => ['icone' => $a['icone'], 'titulo' => $a['titulo'], 'detalhe' => $a['detalhe'],
                    'selo' => $a['selo'], 'tom' => $a['tom'], 'prova' => $a['anexo']], $pecas['atencao']),
            ],
            'perguntas' => array_map($pergunta, $doMotivo),
            'mais_perguntas' => array_map($pergunta, array_values(array_diff(array_keys(self::FAMILIAS), $doMotivo))),
            'linha' => ['eventos' => array_map(self::evento(...), $pecas['linha']), 'total' => count($pecas['fatosDaLinha'])],
            'esperando' => $this->esperando((int) $caso->user_id, $pecas['pessoas']),
            'bens' => $this->bensDaTela($bens['lista'], $pecas['pessoas'], $blocos),
            'sisbajud' => $motivo === 'Cobrança de Dívida',
        ]);
    }

    /** @return array{eventos: list<array<string,mixed>>, total: int} Todos os fatos, sem o corte do PDF. */
    public function linhaInteira(Investigacao $caso): array
    {
        $eventos = array_map(self::evento(...), $this->leitura($caso)['fatosDaLinha']);

        return self::semTravessao(['eventos' => $eventos, 'total' => count($eventos)]);
    }

    /**
     * @param  array<string,mixed>|null  $leituraIa  Texto conferido da IA, com `revisada` quando alguém revisou.
     * @return array<string,mixed> Dados do PDF, com `anexos` (caminhos absolutos) e `temporarios` a apagar depois.
     */
    public function montar(Investigacao $caso, ?array $leituraIa = null, ?CarbonImmutable $emitidoEm = null): array
    {
        $u = (int) $caso->user_id;
        $emitidoEm ??= CarbonImmutable::now(HoraBr::FUSO);
        [
            'motivo' => $motivo, 'motivoTexto' => $motivoTexto, 'papelRaiz' => $papelRaiz, 'familias' => $familias,
            'pessoas' => $pessoas, 'raiz' => $raiz, 'blocos' => $blocos, 'bens' => $bens, 'transferencias' => $transferencias,
            'execucao' => $execucao, 'relacoes' => $relacoes, 'respostas' => $respostas, 'atencao' => $atencao, 'linha' => $linha,
        ] = $this->leitura($caso);
        // O PDF lista os bens do devedor; os de outras pessoas do caso só entram na contagem.
        $bens['lista'] = array_values(array_filter($bens['lista'], fn ($b) => $b['grupo'] !== 'outros'));

        [$anexos, $recorte, $temporarios] = $this->anexos($u, $pessoas, $blocos);
        $lacunas = $this->lacunas($raiz, $familias, $blocos, $bens, $recorte, $motivo);

        $leitura = self::leituraValida($leituraIa);
        $sintese = $leitura['sintese'] ?? [];
        $folhaIa = ! empty($leitura['hipoteses']) || ! empty($leitura['passos']);
        $hashDoc = PdfReport::hashDocumento('dossie-caso', $u, $caso->id, $emitidoEm->format('YmdHis'));
        $numero = 'OD-'.implode('-', str_split(substr($hashDoc, 0, 8), 4));

        // Folhas fixas, sempre nesta ordem; a 4 só com a leitura da IA.
        $ordem = ['capa', 'pessoas', 'patrimonio', ...($folhaIa ? ['leitura'] : []), 'lacunas'];
        $pagina = array_flip($ordem);
        $proprias = count($ordem);
        $inicio = $proprias + 1;
        foreach ($anexos as $i => $a) {
            $anexos[$i]['inicio'] = $inicio;
            $inicio += $a['paginas'];
        }
        $total = $inicio - 1;
        $paginaDe = fn (?string $id) => $id !== null ? (collect($anexos)->firstWhere('id', $id)['inicio'] ?? null) : null;
        $refs = ['secao:capa' => 1, 'secao:pessoas' => 2, 'secao:patrimonio' => 3, 'secao:lacunas' => $pagina['lacunas'] + 1]
            + array_column(array_map(fn ($a) => ['k' => 'anexo:'.$a['id'], 'v' => $a['inicio']], $anexos), 'v', 'k');

        foreach ($pessoas as $i => $p) {
            $pessoas[$i]['pagina'] = collect($anexos)->firstWhere('pessoa', $i)['inicio'] ?? null;
        }
        foreach ($respostas as $i => $r) {
            $respostas[$i]['pagina'] = $paginaDe($r['anexo']);
        }
        foreach ($atencao as $i => $r) {
            $atencao[$i]['pagina'] = $paginaDe($r['anexo']);
        }
        foreach ($linha as $i => $r) {
            $linha[$i]['pagina'] = $paginaDe($r['anexo']);
        }
        foreach ($bens['lista'] as $i => $b) {
            $fonte = $blocos[$raiz['documento']][$b['fonte']] ?? null;
            $bens['lista'][$i]['pagina'] = $paginaDe($b['anexo'] ?? ($fonte ? $fonte['resultado'].':'.$b['fonte'] : null));
        }
        $citar = fn (array $item) => array_values(array_unique(array_filter(array_map(fn ($ref) => $refs[$ref] ?? null, (array) ($item['refs'] ?? [])))));

        $neste = [['Quem Está no Caso e Rede', '2'], ['Patrimônio e Linha do Tempo', '3']];
        if ($folhaIa) {
            $neste[] = ['Leitura com IA', '4'];
        }
        $neste[] = ['Lacunas e Anexos', (string) ($pagina['lacunas'] + 1)];
        if ($anexos) {
            $neste[] = ['Comprovantes', $proprias + 1 === $total ? (string) $total : ($proprias + 1).' a '.$total];
        }

        $comSintese = $sintese !== [];
        $raiz = $pessoas[0];

        return [
            'paginas' => array_map(fn ($parte) => ['parte' => $parte], $ordem),
            'estilos' => 'pdf.dossie._estilos',
            'titulo' => 'Dossiê do Caso',
            'numero' => $numero,
            'hashDoc' => $hashDoc,
            'emitidoEm' => $emitidoEm,
            'lembrete' => Str::limit('Caso: '.$caso->nome.', '.$papelRaiz.' '.$raiz['nome'].', '.self::rotuloDocumento($raiz['documento']), 110, ''),
            'caso' => [
                'nome' => (string) $caso->nome,
                'motivo' => $motivo ?? ($motivoTexto !== '' ? 'Outro Motivo' : 'Sem Motivo'),
                'motivo_livre' => $motivo === null && $motivoTexto !== '' ? Str::limit($motivoTexto, 90) : null,
                'aberto_em' => HoraBr::de($caso->created_at, 'd/m/Y'),
                'ultima_consulta' => $this->ultimaConsulta($blocos),
                'consultas' => array_sum(array_map('count', $blocos)),
            ],
            'raiz' => $raiz,
            'pessoas' => $pessoas,
            'respostas' => array_slice($respostas, 0, 6),
            'perguntas' => count($familias),
            'atencao' => $atencao,
            'comSintese' => $comSintese,
            'sintese' => array_map(fn ($s) => $s + ['paginas' => $citar($s)], $sintese),
            'leitura' => $leitura === null ? null : [
                'revisada' => $leitura['revisada'] ?? null,
                'conferidos' => (int) ($leitura['conferidos'] ?? 0),
                'hipoteses' => array_map(fn ($h) => $h + ['paginas' => $citar($h)], $leitura['hipoteses'] ?? []),
                'passos' => $leitura['passos'] ?? [],
            ],
            'neste' => $neste,
            'paginaLacunas' => $pagina['lacunas'] + 1,
            'rede' => $this->desenhoDaRede($pessoas, $relacoes['arestas'], $transferencias, $comSintese),
            'patrimonio' => $bens['resumo'],
            'bens' => $bens,
            'linha' => $linha,
            'execucao' => $execucao,
            'lacunas' => $lacunas,
            'grupos' => $this->gruposDeAnexos($anexos, $pessoas),
            'recorte' => $recorte,
            'totalAnexos' => count($anexos),
            'impressao' => $this->impressao($u, $caso, $pessoas, $anexos, $emitidoEm),
            'fatos' => $this->fatos($caso, $motivo ?? $motivoTexto, $pessoas, $respostas, $atencao, $linha, $bens, $lacunas, $anexos),
            'anexos' => array_column($anexos, 'pdf'),
            'arquivos' => $anexos,
            'temporarios' => $temporarios,
        ];
    }

    /** O PDF em bytes. Os temporários do cartório (sem o requerente) continuam valendo para o ZIP. */
    public function pdf(array $dados): string
    {
        $anexos = $dados['anexos'];
        unset($dados['anexos'], $dados['arquivos'], $dados['temporarios'], $dados['fatos']);

        return DocumentoPdf::render('pdf.dossie.index', $dados, anexos: $anexos);
    }

    /**
     * O pacote: o PDF, os originais anexados e o `manifesto.txt` com o SHA-256 de cada arquivo, no
     * formato do `sha256sum -c`. A tabela de anexos imprime o início dos mesmos hashes.
     */
    public function zip(array $dados, string $pdf, string $destino): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($destino, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Não foi possível criar o pacote do dossiê.');
        }
        $nomePdf = 'dossie-'.Str::lower($dados['numero']).'.pdf';
        $zip->addFromString($nomePdf, $pdf);
        $linhas = [hash('sha256', $pdf).'  '.$nomePdf];
        foreach ($dados['arquivos'] as $i => $a) {
            $nome = sprintf('originais/%02d-%s.pdf', $i + 1, Str::slug($a['titulo'].' '.$a['documento']));
            $zip->addFile($a['original'], $nome);
            $linhas[] = $a['sha256'].'  '.$nome;
        }
        $zip->addFromString('manifesto.txt', implode("\n", $linhas)."\n");
        $zip->close();
    }

    /** Apaga as cópias sem requerente criadas para o anexo e o ZIP. */
    public static function limpar(array $dados): void
    {
        foreach ($dados['temporarios'] ?? [] as $arquivo) {
            @unlink($arquivo);
        }
    }

    /** Família do Estúdio de uma chave do catálogo, ou null quando nenhuma pergunta a usa. */
    public static function familia(string $chave): ?string
    {
        return match (true) {
            in_array($chave, ['cadastro_quod', 'investigativa_cpf', 'titular_telefone', 'titular_email', 'enderecos'], true) => 'localizar',
            in_array($chave, ['sigef_parcelas', 'sigef_detalhes_parcela', 'car_imovel', 'car_demonstrativo', 'sncr_ccir', 'cafir_imovel'], true) => 'rural',
            in_array($chave, ['pesquisa_previa_bens', 'historico_veicular', 'confirmacao_veicular'], true) || ResultadoFonte::veicular($chave) => 'bens',
            in_array($chave, ['pgfn_devedores', 'pge_sp_divida_ativa', 'cadin_nacional', 'sefaz_sp_cadin', 'pref_sp_cadin', 'falencias'], true)
                || str_contains($chave, 'protesto') => 'dividas',
            in_array($chave, ['participacao_societaria', 'vinculos_societarios', 'cadastro'], true) => 'vinculos',
            in_array($chave, ['credito_score_pf', 'credito_score_pj', 'renda_presumida'], true) => 'credito',
            $chave === 'busca_processual_nacional' || ResultadoFonte::processual($chave, []) => 'processos',
            preg_match('/^(cnd|certidao|crf_|ceat)/', $chave) === 1 => 'certidoes',
            default => null,
        };
    }

    /** A leitura só entra com as três listas em forma; o resto é descartado. */
    private static function leituraValida(?array $leitura): ?array
    {
        if ($leitura === null) {
            return null;
        }
        $lista = fn (string $campo, array $chaves) => array_values(array_filter(array_map(
            fn ($item) => is_array($item) && collect($chaves)->every(fn ($c) => filled($item[$c] ?? null)) ? $item : null,
            (array) ($leitura[$campo] ?? []))));
        $saida = [
            'sintese' => array_slice($lista('sintese', ['texto']), 0, 5),
            'hipoteses' => array_slice($lista('hipoteses', ['hipotese', 'base', 'nao_afirma']), 0, 3),
            'passos' => array_slice($lista('passos', ['passo', 'motivo']), 0, 4),
            'conferidos' => (int) ($leitura['conferidos'] ?? 0),
            'revisada' => $leitura['revisada'] ?? null,
        ];

        return $saida['sintese'] || $saida['hipoteses'] || $saida['passos'] ? $saida : null;
    }

    /** @return list<array{documento:string, nome:?string, tipo:string, papel:string, no:string}> raiz primeiro */
    private function pessoas(Investigacao $caso, int $u): array
    {
        $raiz = Documento::normalizar((string) $caso->alvo_documento);
        $nomes = DB::table('investigacao_pessoa as ip')->join('pessoas as p', 'p.id', '=', 'ip.pessoa_id')
            ->where(['ip.user_id' => $u, 'ip.investigacao_id' => $caso->id, 'p.user_id' => $u])
            ->orderByDesc('ip.raiz')->orderBy('ip.created_at')->orderBy('p.id')
            ->leftJoinSub(DB::table('pessoa_origens')->where(['user_id' => $u, 'investigacao_id' => $caso->id])
                ->selectRaw('distinct on (pessoa_id) pessoa_id, papel')->orderBy('pessoa_id')->orderByDesc('created_at'), 'o', 'o.pessoa_id', '=', 'p.id')
            ->limit(self::MAX_PESSOAS * 2)->get(['p.documento', 'p.nome', 'ip.raiz', 'o.papel']);
        $lista = [];
        foreach ([(object) ['documento' => $raiz, 'nome' => $caso->alvo_nome, 'papel' => 'Alvo'], ...$nomes] as $linha) {
            $doc = Documento::normalizar((string) $linha->documento);
            if (! Documento::valido($doc) || isset($lista[$doc])) {
                if (isset($lista[$doc]) && $lista[$doc]['nome'] === null && filled($linha->nome)) {
                    $lista[$doc]['nome'] = TextoComprovante::nome((string) $linha->nome);
                }

                continue;
            }
            $lista[$doc] = [
                'documento' => $doc,
                'nome' => filled($linha->nome) && Documento::normalizar((string) $linha->nome) !== $doc ? TextoComprovante::nome((string) $linha->nome) : null,
                'tipo' => strlen($doc) === 11 ? 'PF' : 'PJ',
                'papel' => in_array($linha->papel, [null, 'Descoberta', 'Alvo'], true) ? 'No Caso' : self::rotulo((string) $linha->papel),
                'no' => (strlen($doc) === 11 ? 'pf_' : 'pj_').$doc,
            ];
        }
        abort_if($lista === [], 422, 'O caso não tem CPF ou CNPJ para montar o dossiê.');

        return array_slice(array_values($lista), 0, self::MAX_PESSOAS);
    }

    /**
     * A resposta mais recente de cada fonte para cada documento do caso, só nos lotes da conta.
     *
     * @param  list<string>  $docs
     * @return array<string, array<string, array{bloco:array, resultado:int, consultado_em:?string}>>
     */
    private function blocos(int $u, array $docs): array
    {
        $chave = Documento::sqlChave('coalesce(c.documento, p.documento, r.alvo_documento)');
        $linhas = DB::table('consulta_resultados as r')
            ->join('consulta_lotes as l', 'l.id', '=', 'r.consulta_lote_id')
            ->leftJoin('clientes as c', fn ($j) => $j->on('c.id', '=', 'r.cliente_id')->where('c.user_id', $u))
            ->leftJoin('participantes as p', fn ($j) => $j->on('p.id', '=', 'r.participante_id')->where('p.user_id', $u))
            ->where('l.user_id', $u)
            ->whereRaw("{$chave} in (".implode(',', array_fill(0, count($docs), '?')).')', $docs)
            ->selectRaw("r.id, r.resultado_dados, coalesce(r.consultado_em, r.created_at) as em, {$chave} as doc")
            ->orderByDesc('em')->orderByDesc('r.id')
            ->limit(400)->cursor();
        $blocos = array_fill_keys($docs, []);
        foreach ($linhas as $linha) {
            $dados = (array) json_decode((string) $linha->resultado_dados, true);
            // O CadastroFonte grava o CNPJ na raiz do resultado, como lê o `FamiliasLoteEstudio`.
            if ((array_key_exists('qsa', $dados) || isset($dados['razao_social'])) && ! isset($dados['cadastro'])) {
                $dados['cadastro'] = array_intersect_key($dados, array_flip(['razao_social', 'situacao_cadastral', 'data_inicio_atividade', 'capital_social', 'endereco', 'qsa',
                    'comprovante_arquivo', 'comprovante_consulta_arquivo', 'comprovante_excluido_em']));
            }
            foreach ($dados as $fonte => $bloco) {
                if (! is_string($fonte) || str_starts_with($fonte, '_') || ! is_array($bloco) || $bloco === [] || isset($blocos[$linha->doc][$fonte])) {
                    continue;
                }
                if (array_is_list($bloco) || NomeFonte::de($fonte) === $fonte && self::familia($fonte) === null) {
                    continue;
                }
                $blocos[$linha->doc][$fonte] = ['bloco' => $bloco, 'resultado' => (int) $linha->id, 'consultado_em' => $linha->em];
            }
        }

        return $blocos;
    }

    /**
     * Os comprovantes das consultas, na ordem das pessoas. A cópia composta (a nossa página com o
     * documento do órgão) entra no PDF; o original entra no ZIP. Documento de cartório passa antes
     * pelo `DocumentoSemRequerente`, nos dois lugares.
     *
     * @return array{0: list<array<string,mixed>>, 1: ?array{exibidos:int,total:int}, 2: list<string>}
     */
    private function anexos(int $u, array $pessoas, array $blocos): array
    {
        $candidatos = [];
        foreach ($pessoas as $i => $p) {
            foreach ($blocos[$p['documento']] ?? [] as $fonte => $item) {
                $bloco = $item['bloco'];
                if (! empty($bloco['comprovante_excluido_em']) || ($original = AnexosPdf::caminho($bloco['comprovante_arquivo'] ?? null, $u)) === null) {
                    continue;
                }
                $candidatos[] = [
                    'id' => $item['resultado'].':'.$fonte, 'pessoa' => $i, 'chave' => $fonte, 'titulo' => NomeFonte::de($fonte),
                    'documento' => $p['documento'], 'original' => $original,
                    'pdf' => AnexosPdf::caminho($bloco['comprovante_consulta_arquivo'] ?? null, $u) ?? $original,
                ];
            }
        }
        $total = count($candidatos);
        $anexos = [];
        $temporarios = [];
        foreach (array_slice($candidatos, 0, self::MAX_ANEXOS) as $a) {
            if (DocumentoSemRequerente::aceitaFonte($a['chave'])) {
                $limpo = app(DocumentoSemRequerente::class)->gerar($a['original']);
                if ($limpo === null) {
                    continue;
                }
                $temporarios[] = $a['original'] = $a['pdf'] = $limpo;
            }
            $paginas = AnexosPdf::paginas($a['pdf']);
            if (! $paginas) {
                continue;
            }
            $anexos[] = $a + ['paginas' => $paginas, 'sha256' => hash_file('sha256', $a['original'])];
        }
        $recorte = $total > self::MAX_ANEXOS ? ['exibidos' => count($anexos), 'total' => $total] : null;

        return [$anexos, $recorte, $temporarios];
    }

    /**
     * A tabela de anexos agrupa por pessoa: até três linhas com nome, e "Demais Comprovantes"
     * para o resto. Um comprovante só mostra o próprio SHA; o grupo remete ao manifesto do ZIP.
     *
     * @return list<array<string,mixed>>
     */
    private function gruposDeAnexos(array $anexos, array $pessoas): array
    {
        $porPessoa = collect($anexos)->groupBy('pessoa');
        $linhas = [];
        $resto = collect();
        foreach ($porPessoa as $i => $lista) {
            if (count($linhas) < 3 || $porPessoa->count() === 4) {
                $p = $pessoas[$i];
                $linhas[] = [
                    'titulo' => ($lista->count() === 1 ? $lista[0]['titulo'].' de ' : 'Comprovantes de ').$p['nome'],
                    'detalhe' => ($p['tipo'] === 'PF' ? 'Pessoa' : 'Empresa').', '.self::quantos($lista->count(), 'Comprovante', 'Comprovantes'),
                    'lista' => $lista,
                ];
            } else {
                $resto = $resto->merge($lista);
            }
        }
        if ($resto->isNotEmpty()) {
            $linhas[] = ['titulo' => 'Demais Comprovantes', 'detalhe' => self::quantos($resto->count(), 'Consulta', 'Consultas').', de '
                .self::quantos($resto->pluck('pessoa')->unique()->count(), 'Pessoa ou Empresa', 'Pessoas e Empresas'), 'lista' => $resto];
        }

        return array_map(function (array $l) {
            $inicio = $l['lista']->min('inicio');
            $fim = $l['lista']->max(fn ($a) => $a['inicio'] + $a['paginas'] - 1);

            return [
                'titulo' => $l['titulo'], 'detalhe' => $l['detalhe'],
                'paginas' => $inicio === $fim ? (string) $inicio : ($fim === $inicio + 1 ? "{$inicio} e {$fim}" : "{$inicio} a {$fim}"),
                'sha' => $l['lista']->count() === 1 ? substr($l['lista'][0]['sha256'], 0, 16) : null,
            ];
        }, $linhas);
    }

    /** @return array{resumo: array, lista: list<array>, total: int, imoveis: int, veiculos: int, saiu: int, empresas_imoveis: int} */
    private function bens(int $u, array $docs, array $transferencias, Collection $matriculas): array
    {
        $raiz = $docs[0];
        $linhas = BemEncontrado::where('user_id', $u)->whereIn('alvo_documento', $docs)
            ->whereIn('tipo', [...Bem::TIPOS_IMOVEL, Bem::TIPO_VEICULO, Bem::TIPO_EMPRESA])
            ->where(fn ($q) => $q->whereNull('vinculo')->orWhereNotIn('vinculo', [Bem::VINCULO_EX_SOCIO, Bem::VINCULO_EX_ADMINISTRADOR]))
            ->orderByDesc('consultado_em')->limit(500)
            ->get(['tipo', 'identificador', 'vinculo', 'confianca', 'descricao', 'uf', 'municipio', 'fonte', 'alvo_documento', 'detalhes']);
        $imovel = fn ($b) => in_array($b->tipo, Bem::TIPOS_IMOVEL, true);
        // O imóvel que a matrícula mostra ter saído já é uma linha de transferência: não conta de novo.
        $doDevedor = $linhas->where('alvo_documento', $raiz)
            ->reject(fn ($b) => $imovel($b) && collect($transferencias)->contains(fn ($t) => self::mesmoImovel($b, $t)));
        [$saidos, $atuais] = $doDevedor->partition(fn ($b) => $b->vinculo === Bem::VINCULO_EX_PROPRIETARIO);
        $outros = $linhas->where('alvo_documento', '!=', $raiz);
        $outrosAtuais = $outros->where('vinculo', '!=', Bem::VINCULO_EX_PROPRIETARIO);
        $contagem = fn (string $rotulo, string $icone, \Closure $doTipo, int $transferidos) => [
            'rotulo' => $rotulo, 'icone' => $icone,
            'nome' => $atuais->filter($doTipo)->count(),
            'saiu' => $saidos->filter($doTipo)->count() + $transferidos,
            'outros' => $outrosAtuais->filter($doTipo)->count(),
        ];
        $resumo = [
            $contagem('Imóveis', 'casa', $imovel, count($transferencias)),
            $contagem('Veículos', 'chave', fn ($b) => $b->tipo === Bem::TIPO_VEICULO, 0),
        ];
        $empresas = $atuais->where('tipo', Bem::TIPO_EMPRESA)->count();
        $lidas = $matriculas->unique('imovel');
        $lista = $doDevedor->concat($outros)->where('tipo', '!=', Bem::TIPO_EMPRESA)->map(function ($b) use ($raiz, $lidas, $imovel) {
            $lida = $imovel($b) ? $lidas->first(fn ($m) => self::mesmoImovel($b, [
                'matricula' => (string) ($m['leitura']['imovel']['matricula'] ?? ''), 'cartorio' => (string) ($m['leitura']['imovel']['cartorio'] ?? '')])) : null;
            $onus = $lida && $lida['dono'] ? (array) ($lida['leitura']['onus_vigentes'] ?? []) : [];
            $comercial = OrigemComprovante::comercial((string) $b->fonte);
            $detalhes = (array) $b->detalhes;
            $restricao = $b->tipo === Bem::TIPO_VEICULO ? ResultadoFonte::restricoes($detalhes) : '';
            [$situacao, $tom, $ordem] = match (true) {
                $b->vinculo === Bem::VINCULO_EX_PROPRIETARIO => ['Transferido', 'alerta', 1],
                $restricao !== '' => [Str::limit($restricao, 16, ''), 'alerta', 2],
                $b->tipo === Bem::TIPO_VEICULO && $b->confianca === Bem::CONFIANCA_REGISTRO_OFICIAL => ['Sem Restrição', 'ok', 3],
                $b->confianca === Bem::CONFIANCA_INDICIO => ['Indício', 'neutro', 4],
                $b->confianca === Bem::CONFIANCA_CONFIRMADO => ['Confirmado', 'info', 3],
                default => ['Registro Oficial', 'info', 3],
            };
            $onde = $comercial ? 'Base Comercial' : (trim(implode(', ', array_filter([$detalhes['cartorio'] ?? null, $b->municipio ? TextoComprovante::nome((string) $b->municipio) : null, $b->uf]))) ?: NomeFonte::de((string) $b->fonte));

            return [
                'tipo' => $b->tipo === Bem::TIPO_VEICULO ? 'veiculo' : 'imovel',
                'bem' => Str::limit((string) $b->identificador, 28),
                'placa' => $b->tipo === Bem::TIPO_VEICULO,
                'descricao' => Str::limit((string) ($b->descricao ?? ''), 34),
                'onde' => Str::limit($onde, 34),
                'onde_detalhe' => Str::limit(filled($detalhes['valor_fipe'] ?? null) ? 'FIPE '.TextoComprovante::reais($detalhes['valor_fipe']) : self::rotulo(Bem::VINCULOS[$b->vinculo] ?? ''), 34),
                'situacao' => $situacao, 'tom' => $tom, 'ordem' => $ordem,
                'fonte' => (string) $b->fonte,
                'grupo' => match (true) {
                    $b->alvo_documento !== $raiz => 'outros',
                    $b->vinculo === Bem::VINCULO_EX_PROPRIETARIO => 'saiu',
                    default => 'em_nome',
                },
                'documento' => (string) $b->alvo_documento,
                'tipo_bem' => (string) $b->tipo,
                'confianca' => (string) $b->confianca,
                'fipe' => filled($detalhes['valor_fipe'] ?? null) ? TextoComprovante::reais($detalhes['valor_fipe']) : null,
                'restricao' => $restricao,
                'onus' => array_values(array_unique(array_map(fn ($o) => self::nomeDoOnus((string) ($o['tipo'] ?? 'outro')), $onus))),
                // Livre só com prova: matrícula lida que o mostra dono e sem ônus, ou veículo de cadastro oficial sem restrição.
                'livre' => $b->alvo_documento === $raiz && $b->vinculo === Bem::VINCULO_PROPRIETARIO && ($b->tipo === Bem::TIPO_VEICULO
                    ? $b->confianca === Bem::CONFIANCA_REGISTRO_OFICIAL && $restricao === ''
                    : $lida !== null && $lida['dono'] && $onus === [] && ! $comercial),
            ];
        })->sortBy('ordem')->values()->all();

        return [
            'resumo' => [
                ...array_map(function (array $r) {
                    $partes = array_filter([
                        $r['nome'] ? number_format($r['nome'], 0, ',', '.').' em Nome Dele' : null,
                        $r['saiu'] ? self::quantos($r['saiu'], 'Saiu', 'Saíram').' do Nome Dele' : null,
                        $r['outros'] ? number_format($r['outros'], 0, ',', '.').' de Outros no Caso' : null,
                    ]);

                    return ['rotulo' => $r['rotulo'], 'icone' => $r['icone'], 'total' => $r['nome'] + $r['outros'],
                        'detalhe' => $partes ? implode(', ', $partes) : 'Nenhum Encontrado'];
                }, $resumo),
                ['rotulo' => 'Empresas', 'icone' => 'predio', 'total' => $empresas, 'detalhe' => $empresas ? 'Sócio em '.number_format($empresas, 0, ',', '.') : 'Nenhuma Participação'],
            ],
            'lista' => $lista,
            'total' => $atuais->where('tipo', '!=', Bem::TIPO_EMPRESA)->count(),
            'imoveis' => $resumo[0]['nome'],
            'veiculos' => $resumo[1]['nome'],
            'saiu' => $resumo[0]['saiu'] + $resumo[1]['saiu'],
            'empresas_imoveis' => $resumo[0]['outros'],
        ];
    }

    private static function nomeDoOnus(string $tipo): string
    {
        return self::rotulo(isset(LeituraMatricula::TIPOS_ONUS[$tipo]) && $tipo !== 'outro' ? LeituraMatricula::TIPOS_ONUS[$tipo] : 'Ônus');
    }

    /** Número da matrícula, cidade e ordem do cartório: o mesmo número existe em cartórios diferentes. */
    private static function mesmoImovel(BemEncontrado $bem, array $t): bool
    {
        $digitos = fn (string $v) => preg_replace('/\D/', '', $v);
        $ordem = fn (string $v) => preg_match('/(\d+)\s*[ºo°]/u', $v, $m) ? $m[1] : '';
        $cidade = Str::slug((string) $bem->municipio);

        return $digitos((string) $bem->identificador) !== '' && $digitos((string) $bem->identificador) === $digitos($t['matricula'])
            && $cidade !== '' && str_contains(Str::slug($t['cartorio']), $cidade)
            && $ordem((string) (((array) $bem->detalhes)['cartorio'] ?? '')) === $ordem($t['cartorio']);
    }

    /**
     * As leituras de matrícula da conta que citam o devedor, da mais nova para a mais antiga. `dono` diz se a
     * leitura mais nova do mesmo imóvel ainda o mostra como proprietário.
     *
     * @return Collection<int, array{leitura: array<string,mixed>, anexo: ?string, imovel: string, dono: bool}>
     */
    private function matriculas(int $u, array $raiz): Collection
    {
        $doc = $raiz['documento'];
        $formatado = (string) Documento::formatar($doc);

        $leituras = DB::table('matricula_leituras as m')
            ->join('consulta_resultados as r', 'r.id', '=', 'm.consulta_resultado_id')
            ->join('consulta_lotes as l', 'l.id', '=', 'r.consulta_lote_id')
            ->where('l.user_id', $u)->where('m.status', 'concluida')
            ->where(fn ($q) => $q->whereRaw('m.leitura::text like ?', ['%'.$doc.'%'])->orWhereRaw('m.leitura::text like ?', ['%'.$formatado.'%']))
            ->orderByDesc('m.id')->limit(20)->get(['m.leitura', 'm.consulta_resultado_id', 'r.resultado_dados'])
            ->map(function ($l) {
                $fonte = collect(array_keys((array) json_decode((string) $l->resultado_dados, true)))->first(fn ($f) => DocumentoSemRequerente::aceitaFonte((string) $f));

                $leitura = (array) json_decode((string) $l->leitura, true);

                return ['leitura' => $leitura, 'anexo' => $fonte ? $l->consulta_resultado_id.':'.$fonte : null,
                    'imovel' => preg_replace('/\D/', '', (string) ($leitura['imovel']['matricula'] ?? '')).'|'.Str::slug((string) ($leitura['imovel']['cartorio'] ?? ''))];
            });
        $donos = $leituras->unique('imovel')->mapWithKeys(fn ($m) => [$m['imovel'] => self::cita((array) ($m['leitura']['proprietarios_atuais'] ?? []), $doc)]);

        return $leituras->map(fn ($m) => $m + ['dono' => $donos[$m['imovel']]]);
    }

    /** O documento está entre estas partes da matrícula. */
    private static function cita(array $partes, string $doc): bool
    {
        return collect($partes)->contains(fn ($p) => Documento::normalizar((string) ($p['documento'] ?? '')) === $doc);
    }

    /**
     * Ônus em vigor (só do imóvel que é dele) e transmissão feita por ele depois de constrição, pela leitura
     * mais nova de cada matrícula.
     *
     * @return list<array<string,mixed>>
     */
    private function daMatricula(Collection $matriculas, string $doc): array
    {
        $itens = [];
        foreach ($matriculas->unique('imovel') as ['leitura' => $leitura, 'anexo' => $anexo, 'dono' => $dono]) {
            $numero = (string) ($leitura['imovel']['matricula'] ?? '');
            $onde = ['Matrícula '.$numero, (string) ($leitura['imovel']['cartorio'] ?? '')];
            $vigentes = (array) ($leitura['onus_vigentes'] ?? []);
            foreach (collect($dono ? $vigentes : [])->groupBy(fn ($o) => (string) ($o['tipo'] ?? 'outro')) as $tipo => $onus) {
                $nome = self::nomeDoOnus($tipo);
                $atos = $onus->pluck('ato')->filter()->implode(' e ');
                $itens[] = ['icone' => 'casa', 'titulo' => Str::limit('O Imóvel '.$numero.' Tem '.$nome, 90),
                    'detalhe' => Str::limit(implode(', ', array_filter([...$onde, $atos ? 'Em Vigor no '.$atos : null])), 90),
                    'selo' => Str::limit($nome, 24, ''), 'tom' => 'alerta', 'anexo' => $anexo];
            }

            // Só constrições: o ato vem da IA e pode se repetir (ou faltar) entre ônus diferentes.
            $porAto = collect([...$vigentes, ...(array) ($leitura['onus_cancelados'] ?? [])])
                ->filter(fn ($o) => isset(self::CONSTRICOES[$o['tipo'] ?? '']) && LeituraMatricula::data($o['data'] ?? null) !== null)->keyBy(fn ($o) => (string) ($o['ato'] ?? ''));
            $vistos = [];
            foreach ($this->matriculas->alertas($leitura) as $alerta) {
                if ($alerta['codigo'] !== 'venda_apos_constricao') {
                    continue;
                }
                [$atoOnus, $atoVenda] = $alerta['atos'];
                $tipo = (string) ($porAto[$atoOnus]['tipo'] ?? '');
                $inicio = LeituraMatricula::data($porAto[$atoOnus]['data'] ?? null);
                $dele = collect((array) ($leitura['cadeia'] ?? []))->contains(fn ($t) => (string) ($t['ato'] ?? '') === (string) $atoVenda
                    && self::cita((array) ($t['transmitentes'] ?? []), $doc) && LeituraMatricula::data($t['data'] ?? null)?->greaterThan($inicio));
                if (! $dele || isset($vistos[$tipo])) {
                    continue;
                }
                $vistos[$tipo] = true;
                $itens[] = ['icone' => 'casa', 'titulo' => ($dono ? 'Imóvel Transferido Depois ' : 'Imóvel Saiu do Nome Dele Depois ').self::CONSTRICOES[$tipo],
                    'detalhe' => Str::limit(implode(', ', array_filter([...$onde, 'Transmissão '.$atoVenda.($atoOnus !== '' ? ' Depois do '.$atoOnus : '')])), 90),
                    'selo' => self::rotulo(LeituraMatricula::TIPOS_ONUS[$tipo]), 'tom' => 'restricao', 'anexo' => $anexo];
            }
        }

        return $itens;
    }

    /**
     * Imóvel que saiu do nome do devedor, pela cadeia que a leitura da matrícula extraiu. É a única
     * data de saída com fé pública que o acervo tem: o CRV de veículo é reemitido por outros motivos.
     *
     * @return list<array<string,mixed>>
     */
    private function transferencias(Collection $matriculas, array $raiz): array
    {
        $doc = $raiz['documento'];
        $saidas = [];
        foreach ($matriculas as ['leitura' => $leitura, 'anexo' => $anexo, 'dono' => $dono]) {
            $imovel = (array) ($leitura['imovel'] ?? []);
            foreach ((array) ($leitura['cadeia'] ?? []) as $t) {
                $saiu = self::cita((array) ($t['transmitentes'] ?? []), $doc);
                $data = LeituraMatricula::data($t['data'] ?? null);
                if (! $saiu || $data === null) {
                    continue;
                }
                $para = collect((array) ($t['adquirentes'] ?? []))->first();
                $saidas[] = [
                    'data' => $data, 'matricula' => (string) ($imovel['matricula'] ?? ''), 'cartorio' => (string) ($imovel['cartorio'] ?? ''),
                    'forma_chave' => (string) ($t['forma'] ?? ''),
                    'forma' => self::rotulo(LeituraMatricula::FORMAS[$t['forma'] ?? ''] ?? 'Transferência'),
                    'para' => $para ? TextoComprovante::nome((string) ($para['nome'] ?? '')) : null,
                    'para_documento' => $para ? Documento::normalizar((string) ($para['documento'] ?? '')) : null,
                    'anexo' => $anexo, 'ficou' => $dono,
                ];
            }
        }

        return collect($saidas)->unique(fn ($s) => $s['matricula'].$s['data']->format('Ymd'))->sortBy('data')->values()->all();
    }

    /** A primeira execução contra o devedor; sem execução, a primeira ação em que ele é réu. */
    private function execucao(array $blocos): ?array
    {
        $acoes = [];
        foreach ($blocos as $fonte => $item) {
            if (self::familia($fonte) !== 'processos') {
                continue;
            }
            foreach ((array) ($item['bloco']['registros'] ?? $item['bloco']['processos'] ?? []) as $p) {
                $data = is_array($p) ? TextoComprovante::ordemData($p['distribuicao'] ?? $p['data_distribuicao'] ?? $p['data'] ?? null) : '';
                if ($data === '' || ! ResultadoFonte::reu($p)) {
                    continue;
                }
                $execucao = preg_match('/execu|cumprimento/iu', (string) ($p['classe'] ?? '')) === 1;
                $acoes[] = ['ordem' => ($execucao ? '0' : '1').$data, 'execucao' => $execucao, 'data' => CarbonImmutable::createFromFormat('Ymd', $data)->startOfDay(),
                    'classe' => self::rotulo((string) ($p['classe'] ?? 'Processo')), 'tribunal' => (string) ($p['tribunal'] ?? NomeFonte::de($fonte)),
                    'processo' => (string) ($p['processo'] ?? $p['numero_cnj'] ?? $p['cnj'] ?? ''), 'anexo' => $item['resultado'].':'.$fonte];
            }
        }

        return collect($acoes)->sortBy('ordem')->first();
    }

    /** @return array{arestas: list<array>, papeis: array<string,string>} */
    private function relacoes(Investigacao $caso, array $pessoas): array
    {
        $nos = array_column($pessoas, 'documento', 'no');
        $linhas = DB::table('investigacao_relacoes')
            ->where(['user_id' => $caso->user_id, 'investigacao_id' => $caso->id])->whereNull('encerrada_em')
            ->whereIn('de', array_keys($nos))->whereIn('para', array_keys($nos))
            ->orderBy('id')->limit(200)->get(['de', 'para', 'tipo', 'evidencia']);
        $arestas = [];
        $papeis = [];
        $raiz = $pessoas[0]['no'];
        foreach ($linhas as $l) {
            $par = [$l->de, $l->para];
            sort($par);
            $chave = implode('|', $par);
            if ($l->de === $l->para || isset($arestas[$chave])) {
                continue;
            }
            $e = (array) json_decode((string) $l->evidencia, true);
            $fontes = array_filter((array) ($e['fontes'] ?? []), 'is_string');
            $rotulo = self::rotulo((string) ($e['rotulo'] ?? $l->tipo));
            $desde = TextoComprovante::data($e['desde'] ?? null);
            $arestas[$chave] = [
                'de' => $l->de, 'para' => $l->para,
                'rotulo' => Str::limit($rotulo, 26, '').($desde ? ', Desde '.substr($desde, -4) : ''),
                'comercial' => ($e['confianca'] ?? null) === Bem::CONFIANCA_INDICIO || ($fontes && collect($fontes)->every(fn ($f) => OrigemComprovante::comercial($f))),
            ];
            if (in_array($raiz, $par, true)) {
                $outro = $l->de === $raiz ? $l->para : $l->de;
                $papeis[$nos[$outro]] ??= Str::limit($rotulo, 20, '');
            }
        }

        return ['arestas' => array_values($arestas), 'papeis' => $papeis];
    }

    /** Uma resposta por pergunta do motivo, sempre sobre o devedor. */
    private function resposta(string $familia, array $raiz, array $blocos, array $bens, array $transferencias): array
    {
        [$titulo, $pergunta, $icone] = self::FAMILIAS[$familia];
        $daFamilia = array_filter($blocos, fn ($chave) => self::familia($chave) === $familia, ARRAY_FILTER_USE_KEY);
        $base = ['familia' => $familia, 'titulo' => $titulo, 'pergunta' => $pergunta, 'icone' => $icone,
            'comercial' => $daFamilia && collect(array_keys($daFamilia))->every(fn ($f) => OrigemComprovante::comercial($f))];
        if ($daFamilia === []) {
            return $base + ['fato' => 'Não Consultado', 'detalhe' => 'Nenhuma consulta desta pergunta no caso.', 'selo' => 'Sem Consulta', 'tom' => 'neutro', 'anexo' => null];
        }
        $lidos = [];
        foreach ($daFamilia as $chave => $item) {
            $lidos[$chave] = ResultadoFonte::de($chave, $item['bloco']);
        }
        uasort($lidos, fn ($a, $b) => self::GRAVIDADE[$a->estado] <=> self::GRAVIDADE[$b->estado]);
        $principal = array_key_first($lidos);
        $r = $lidos[$principal];
        $fato = $r->fato;
        $detalhe = $r->frase;
        $selo = $r->estado;
        $tom = $r->tom;
        $anexo = $daFamilia[$principal]['resultado'].':'.$principal;
        $metrica = fn (ResultadoFonte $l, string $rotulo) => collect($l->linhas)->firstWhere('rotulo', $rotulo)['valor'] ?? null;

        switch ($familia) {
            case 'localizar':
                $porFonte = array_map(fn ($i) => $i['bloco'], array_intersect_key($daFamilia, EnderecoMaisProvavel::FONTES));
                $end = $porFonte ? $this->enderecos->montar($porFonte, $raiz['documento']) : null;
                if ($end['principal'] ?? null) {
                    $campos = $end['principal']['campos'];
                    $fato = $campos && $campos['cidade'] ? TextoComprovante::nome($campos['cidade']).($campos['uf'] ? ', '.$campos['uf'] : '') : $end['principal']['endereco'];
                    $detalhe = 'Endereço Visto em '.$end['principal']['visto_em'].($end['total'] > 1 ? ', Mais '.self::quantos($end['total'] - 1, 'Endereço', 'Endereços') : '');
                    [$selo, $tom] = ['Localizado', 'info'];
                } elseif ($end['total'] ?? 0) {
                    $fato = self::quantos($end['total'], 'Endereço', 'Endereços');
                    $detalhe = 'Sem a data em que ele foi visto em cada um.';
                    [$selo, $tom] = ['Sem Data', 'alerta'];
                }
                break;
            case 'rural':
                $lido = $this->rural->ler(array_map(fn ($i) => $i['bloco'], $daFamilia));
                if ($lido !== null) {
                    $parcelas = count(array_filter($lido['imoveis'], fn ($i) => array_key_exists('sigef', $i)));
                    $cadastro = count($lido['imoveis']) - $parcelas;
                    $parcelas = max($parcelas, (int) ($daFamilia['sigef_parcelas']['bloco']['total_registros'] ?? 0));
                    if ($cadastro + $parcelas > 0) {
                        $fato = $cadastro && $parcelas ? $cadastro.' no CAR e '.$parcelas.' no SIGEF' : self::quantos($cadastro + $parcelas, 'Imóvel Rural', 'Imóveis Rurais');
                        $detalhe = $parcelas ? 'Parcelas certificadas pelo INCRA.' : 'Cadastro do imóvel rural localizado.';
                        [$selo, $tom] = ['Encontrado', 'info'];
                        break;
                    }
                }
                if (collect($lidos)->every(fn ($l) => in_array($l->estado, ['Nada Consta', 'Não Encontrado'], true))) {
                    [$fato, $detalhe] = ['Nenhum Imóvel Rural', 'Nenhum imóvel rural nas consultas feitas.'];
                    [$selo, $tom] = ['Não Encontrado', 'neutro'];
                } elseif ($selo === 'Consta') {
                    // Ter imóvel não é restrição, mesmo quando a fonte responde "Positiva".
                    [$selo, $tom] = ['Encontrado', 'info'];
                }
                break;
            case 'bens':
                $partes = array_filter([$bens['imoveis'] ? self::quantos($bens['imoveis'], 'Imóvel', 'Imóveis') : null,
                    $bens['veiculos'] ? self::quantos($bens['veiculos'], 'Veículo', 'Veículos') : null]);
                if ($partes) {
                    $fato = implode(' e ', $partes);
                    $detalhe = 'Em Nome Dele'.($bens['empresas_imoveis'] ? ', Mais '.self::quantos($bens['empresas_imoveis'], 'Imóvel', 'Imóveis').' de Outros no Caso' : '');
                    [$selo, $tom] = ['Encontrado', 'info'];
                }
                if ($bens['saiu']) {
                    if (! $partes) {
                        $fato = self::quantos($bens['saiu'], 'Bem Saiu', 'Bens Saíram').' do Nome Dele';
                    }
                    [$selo, $tom] = [self::quantos($bens['saiu'], 'Transferido', 'Transferidos'), 'alerta'];
                }
                break;
            case 'dividas':
                $pgfn = $lidos['pgfn_devedores'] ?? null;
                if ($pgfn?->estado === 'Consta' && ($valor = $metrica($pgfn, 'Valor Somado'))) {
                    $fato = $valor.' em Dívida Ativa';
                }
                $protestos = collect($lidos)->filter(fn ($l, $k) => str_contains($k, 'protesto') && $l->estado === 'Consta')->first();
                if ($protestos) {
                    $detalhe = rtrim($protestos->frase, '.');
                    $fato = $pgfn?->estado === 'Consta' ? $fato : $protestos->fato;
                }
                break;
            case 'processos':
                $total = 0;
                $reus = 0;
                foreach ($daFamilia as $item) {
                    $itens = array_filter((array) ($item['bloco']['registros'] ?? $item['bloco']['processos'] ?? []), 'is_array');
                    $total += max(count($itens), (int) ($item['bloco']['total_registros'] ?? 0));
                    $reus += count(array_filter($itens, ResultadoFonte::reu(...)));
                }
                if ($total) {
                    $fato = self::quantos($total, 'Processo', 'Processos');
                    $detalhe = $reus ? self::quantos($reus, 'Como Parte Ré', 'Como Parte Ré').'.' : $r->frase;
                }
                break;
            case 'vinculos':
                $s = $daFamilia['participacao_societaria']['bloco'] ?? null;
                if ($s && ($n = count((array) ($s['participacoes'] ?? [])))) {
                    $fato = 'Sócio em '.self::quantos($n, 'Empresa', 'Empresas');
                    $primeira = (array) (((array) $s['participacoes'])[0] ?? []);
                    $nome = $primeira['razao_social'] ?? $primeira['nome'] ?? $primeira['empresa'] ?? null;
                    $detalhe = $nome ? 'Inclusive '.TextoComprovante::nome((string) $nome) : $detalhe;
                    [$selo, $tom] = ['Encontrado', 'info'];
                    $anexo = $daFamilia['participacao_societaria']['resultado'].':participacao_societaria';
                }
                break;
            case 'credito':
                $score = collect($daFamilia)->first(fn ($i, $k) => str_starts_with($k, 'credito_score') && isset($i['bloco']['score']));
                $renda = $daFamilia['renda_presumida']['bloco']['renda_presumida'] ?? null;
                if ($score) {
                    $fato = 'Score '.number_format((float) $score['bloco']['score'], 0, ',', '.').' de 1.000';
                    [$selo, $tom] = ['Encontrado', 'info'];
                }
                if (filled($renda) && is_scalar($renda)) {
                    $detalhe = 'Renda Presumida de '.(TextoComprovante::reais($renda) ?? $renda).' por Mês';
                }
                break;
            case 'certidoes':
                $positivas = collect($lidos)->filter(fn ($l) => $l->estado === 'Consta')->count();
                $fato = $positivas ? self::quantos($positivas, 'Certidão Positiva', 'Certidões Positivas') : self::quantos(count($lidos), 'Certidão Emitida', 'Certidões Emitidas');
                $detalhe = $positivas ? 'De '.self::quantos(count($lidos), 'Certidão Pedida', 'Certidões Pedidas').'.' : $detalhe;
                break;
        }

        return $base + ['fato' => Str::limit($fato, 34), 'detalhe' => Str::limit($detalhe, 96), 'selo' => $selo, 'tom' => $tom, 'anexo' => $anexo];
    }

    /** O que pede atenção, do mais grave ao menos grave. Sempre do devedor. */
    private function atencao(array $raiz, array $blocos, array $transferencias, ?array $execucao, Collection $matriculas): array
    {
        $itens = [];
        foreach ($transferencias as $t) {
            $depois = $execucao && $t['data']->greaterThan($execucao['data']);
            $itens[] = ['icone' => 'casa', 'titulo' => Str::limit($t['frase'] ?? 'Imóvel Transferido '.($depois ? 'Depois da Ação' : 'por '.$t['forma']), 90),
                'detalhe' => Str::limit(implode(', ', array_filter(['Matrícula '.$t['matricula'], $t['cartorio'], $t['forma'].' em '.$t['data']->format('d/m/Y')])), 90),
                'selo' => $depois ? 'Após a Ação' : 'Transferido', 'tom' => 'alerta', 'anexo' => $t['anexo']];
        }
        if (($pgfn = $blocos['pgfn_devedores'] ?? null) && ($r = ResultadoFonte::de('pgfn_devedores', $pgfn['bloco']))->estado === 'Consta') {
            $metricas = array_column($r->linhas, 'valor', 'rotulo');
            $ajuizadas = (int) ($metricas['Já na Justiça'] ?? 0);
            $itens[] = ['icone' => 'dinheiro', 'titulo' => 'Dívida Ativa da União'.(isset($metricas['Valor Somado']) ? ', '.$metricas['Valor Somado'] : ''),
                'detalhe' => 'PGFN, '.implode(', ', array_filter([isset($metricas['Inscrições']) ? $metricas['Inscrições'].' Inscrições' : null, $ajuizadas ? $ajuizadas.' Já na Justiça' : null])),
                'selo' => $ajuizadas ? 'Ajuizada' : 'Em Cobrança', 'tom' => 'restricao', 'anexo' => $pgfn['resultado'].':pgfn_devedores'];
        }
        foreach ($blocos as $fonte => $item) {
            if (! str_contains($fonte, 'protesto') || ($r = ResultadoFonte::de($fonte, $item['bloco']))->estado !== 'Consta') {
                continue;
            }
            $cartorios = collect($r->linhas)->firstWhere('rotulo', 'Cartórios')['valor'] ?? null;
            $itens[] = ['icone' => 'documento', 'titulo' => Str::limit($r->fato, 60), 'detalhe' => Str::limit($r->frase.($cartorios ? ' Em '.self::quantos((int) $cartorios, 'Cartório', 'Cartórios').'.' : ''), 90),
                'selo' => 'Protestado', 'tom' => 'restricao', 'anexo' => $item['resultado'].':'.$fonte];
        }
        foreach ($blocos as $fonte => $item) {
            if (self::familia($fonte) === 'certidoes' && ResultadoFonte::de($fonte, $item['bloco'])->estado === 'Consta') {
                $itens[] = ['icone' => 'certificado', 'titulo' => Str::limit(NomeFonte::de($fonte), 60), 'detalhe' => 'A certidão saiu positiva.',
                    'selo' => 'Positiva', 'tom' => 'restricao', 'anexo' => $item['resultado'].':'.$fonte];
            }
        }
        if ($execucao) {
            $itens[] = ['icone' => 'balanca', 'titulo' => Str::limit($execucao['classe'].' Contra '.($raiz['tipo'] === 'PF' ? 'Ele' : 'a Empresa'), 60),
                'detalhe' => Str::limit(implode(', ', array_filter([$execucao['tribunal'], $execucao['processo'], 'Distribuída em '.$execucao['data']->format('d/m/Y')])), 90),
                'selo' => $execucao['execucao'] ? 'Execução' : 'Réu', 'tom' => 'info', 'anexo' => $execucao['anexo']];
        }
        array_push($itens, ...$this->daMatricula($matriculas, $raiz['documento']));
        $gravidade = ['restricao' => 0, 'alerta' => 1, 'info' => 2];
        usort($itens, fn ($a, $b) => $gravidade[$a['tom']] <=> $gravidade[$b['tom']]);

        return $itens;
    }

    /**
     * Só a data do FATO: abertura, entrada na sociedade, distribuição, transferência, protesto.
     * A data da consulta nunca entra aqui. `extra` marca o que passa do limite por fonte do resumo.
     */
    private function fatosDaLinha(array $pessoas, array $blocos, array $transferencias, ?array $execucao): array
    {
        $eventos = [];
        $evento = function (?string $data, string $titulo, string $detalhe, string $cor, ?string $anexo, ?string $marca = null, bool $fixo = false, int $limite = 56, bool $extra = false) use (&$eventos) {
            $ordem = TextoComprovante::ordemData($data);
            if ($ordem !== '') {
                $eventos[] = ['ordem' => $ordem, 'data' => CarbonImmutable::createFromFormat('Ymd', $ordem)->format('d/m/Y'), 'titulo' => Str::limit($titulo, $limite),
                    'detalhe' => Str::limit($detalhe, 80), 'cor' => $cor, 'anexo' => $anexo, 'marca' => $marca, 'fixo' => $fixo, 'extra' => $extra];
            }
        };
        $raiz = $pessoas[0]['documento'];
        foreach ($pessoas as $p) {
            $cadastro = $blocos[$p['documento']]['cadastro'] ?? null;
            if ($p['tipo'] === 'PJ' && $cadastro) {
                $evento($cadastro['bloco']['data_inicio_atividade'] ?? $cadastro['bloco']['abertura'] ?? null, 'Abertura de '.$p['nome'], 'Receita Federal', 'neutro', $cadastro['resultado'].':cadastro');
            }
        }
        if ($s = $blocos[$raiz]['participacao_societaria'] ?? null) {
            foreach (array_values((array) ($s['bloco']['participacoes'] ?? [])) as $i => $e) {
                $nome = is_array($e) ? ($e['razao_social'] ?? $e['nome'] ?? $e['empresa'] ?? null) : null;
                if ($nome && is_array($e)) {
                    $evento($e['data_entrada'] ?? null, 'Entra na Sociedade '.TextoComprovante::nome((string) $nome), 'Receita Federal', 'neutro', $s['resultado'].':participacao_societaria', extra: $i >= 3);
                }
            }
        }
        if ($execucao) {
            $evento($execucao['data']->format('Y-m-d'), $execucao['classe'].' Distribuída', trim($execucao['tribunal'].', '.$execucao['processo'], ', '), 'info', $execucao['anexo'], null, true);
        }
        foreach ($transferencias as $t) {
            $dias = $execucao && $t['data']->greaterThan($execucao['data']) ? (int) $execucao['data']->diffInDays($t['data']) : null;
            $evento($t['data']->format('Y-m-d'), $t['frase'] ?? $t['forma'].' da Matrícula '.$t['matricula'].($t['para'] ? ' para '.$t['para'] : ''), $t['cartorio'] ?: 'Registro de Imóveis', 'alerta', $t['anexo'],
                $dias !== null ? number_format($dias, 0, ',', '.').($dias === 1 ? ' Dia Depois da ' : ' Dias Depois da ').($execucao['execucao'] ? 'Execução' : 'Ação') : null, true, $t['frase'] ? 90 : 56);
        }
        foreach ($blocos[$raiz] ?? [] as $fonte => $item) {
            if (str_contains($fonte, 'protesto')) {
                foreach (array_values((array) ($item['bloco']['registros'] ?? [])) as $i => $p) {
                    if (is_array($p)) {
                        $valor = TextoComprovante::reais($p['valor_protestado'] ?? $p['valor'] ?? null);
                        $evento($p['data_protesto'] ?? $p['data'] ?? null, 'Protesto'.($valor ? ' de '.$valor : ''), (string) ($p['cartorio'] ?? 'Cartório de Protesto'), 'restricao', $item['resultado'].':'.$fonte, extra: $i >= 2);
                    }
                }
            }
        }
        if ($pgfn = $blocos[$raiz]['pgfn_devedores'] ?? null) {
            $datas = collect((array) ($pgfn['bloco']['registros'] ?? []))->filter(fn ($i) => is_array($i))->sortBy(fn ($i) => TextoComprovante::ordemData($i['inscrita_em'] ?? $i['data_inscricao'] ?? null));
            if ($primeira = $datas->first()) {
                $evento($primeira['inscrita_em'] ?? $primeira['data_inscricao'] ?? null, 'Primeira Inscrição em Dívida Ativa', 'PGFN, '.($primeira['natureza'] ?? 'Dívida Ativa da União'), 'restricao', $pgfn['resultado'].':pgfn_devedores');
            }
        }

        return collect($eventos)->unique(fn ($e) => $e['ordem'].$e['titulo'])->sortBy('ordem')->values()->all();
    }

    /** As cinco linhas do resumo: execução e transferências sempre, o resto pelo mais recente. */
    private static function cortarLinha(array $fatos): array
    {
        $eventos = collect($fatos)->where('extra', false);
        $fixos = $eventos->where('fixo', true);
        $resto = $eventos->where('fixo', false)->sortByDesc('ordem')->take(max(0, 5 - $fixos->count()));

        return $fixos->merge($resto)->sortBy('ordem')->take(5)->values()->all();
    }

    private static function evento(array $e): array
    {
        return ['data' => $e['data'], 'titulo' => $e['titulo'], 'fonte' => $e['detalhe'], 'tom' => $e['cor'], 'marca' => $e['marca'], 'prova' => $e['anexo']];
    }

    /** Uma pergunta da tela: a resposta, de onde veio e o que a busca não cobriu. */
    private function pergunta(string $familia, array $pecas, ?string $vistoEm): array
    {
        $raiz = $pecas['raiz'];
        $blocos = $pecas['blocos'][$raiz['documento']] ?? [];
        $r = $this->resposta($familia, $raiz, $blocos, $pecas['bens'], $pecas['transferencias']);
        $daFamilia = array_filter($blocos, fn ($chave) => self::familia($chave) === $familia, ARRAY_FILTER_USE_KEY);
        $consultas = collect($daFamilia)->map(fn ($item, $chave) => [
            'fonte' => $chave, 'nome' => NomeFonte::de($chave), 'estado' => ResultadoFonte::de($chave, $item['bloco'])->estado,
            'data' => HoraBr::de($item['consultado_em'], 'd/m/Y'), 'prova' => $item['resultado'].':'.$chave,
        ])->sortBy(fn ($c) => self::GRAVIDADE[$c['estado']])->values();
        $principal = $consultas->firstWhere('prova', $r['anexo']);

        $visto = $vistoEm === null ? null : CarbonImmutable::parse($vistoEm);
        // O banco guarda UTC sem fuso.
        $novo = $visto !== null && collect($daFamilia)->contains(fn ($i) => CarbonImmutable::parse($i['consultado_em'], 'UTC')->greaterThan($visto));

        $lacunas = collect($pecas['lacunas'])->where('familia', $familia);
        $alcance = $lacunas->firstWhere(fn ($l) => isset($l['alcance']))['alcance'] ?? null;
        if ($alcance === null && $l = $lacunas->first()) {
            $alcance = (isset($l['nome']) ? $l['nome'] : $l['titulo']).'. '.$l['detalhe'];
        }

        return [
            'familia' => $familia, 'pergunta' => $r['pergunta'], 'icone' => $r['icone'], 'respondida' => $daFamilia !== [],
            'fato' => $r['fato'], 'detalhe' => $r['detalhe'], 'selo' => $r['selo'], 'tom' => $r['tom'],
            'fonte' => $principal['nome'] ?? null, 'consultado_em' => $principal['data'] ?? null,
            'indicio' => (bool) $r['comercial'], 'novo' => $novo,
            'alcance' => $alcance === null ? null : ['texto' => $alcance, 'familia' => $familia],
            'prova' => $r['anexo'], 'consultas' => $consultas->all(),
        ];
    }

    private static function numero(string $rotulo, string $valor, string $tom = 'neutro', ?string $acao = null): array
    {
        return compact('rotulo', 'valor', 'tom', 'acao');
    }

    private function numerosDaCobranca(array $pecas, ?array $valorDivida): array
    {
        $lista = collect($pecas['bens']['lista']);
        $imoveis = $lista->where('livre', true)->where('tipo', 'imovel')->count();
        $veiculos = $lista->where('livre', true)->where('tipo', 'veiculo')->count();
        $livres = implode(', ', array_filter([$imoveis ? self::quantos($imoveis, 'Imóvel', 'Imóveis') : null,
            $veiculos ? self::quantos($veiculos, 'Veículo', 'Veículos') : null]));
        $numeros = [
            self::numero('Dívida a Recuperar', $valorDivida ? 'R$ '.number_format($valorDivida['centavos'] / 100, 2, ',', '.') : 'Informar', acao: 'valor_divida'),
            self::numero('Bem Livre Achado', $livres ?: 'Nenhum até agora', $livres ? 'ok' : 'restricao'),
        ];

        $gravados = $pecas['matriculas']->unique('imovel')->filter(fn ($m) => $m['dono'] && ! empty($m['leitura']['onus_vigentes']));
        $tipos = $gravados->flatMap(fn ($m) => array_column((array) $m['leitura']['onus_vigentes'], 'tipo'))->unique()->values();
        $disputa = [];
        if ($n = $gravados->count()) {
            $disputa[] = self::quantos($n, 'imóvel', 'imóveis').' com '.($tipos->count() === 1 ? mb_strtolower(self::nomeDoOnus((string) $tipos[0])) : 'ônus');
        }
        if ($n = $lista->filter(fn ($b) => $b['tipo'] === 'veiculo' && $b['grupo'] === 'em_nome' && ($b['restricao'] ?? '') !== '')->count()) {
            $disputa[] = self::quantos($n, 'veículo', 'veículos').' com restrição';
        }
        if ($n = $pecas['bens']['saiu']) {
            $disputa[] = ($disputa ? number_format($n, 0, ',', '.').' ' : self::quantos($n, 'bem', 'bens').' ').($n === 1 ? 'que saiu' : 'que saíram').' do nome dele';
        }
        if ($disputa) {
            $ultimo = array_pop($disputa);
            $numeros[] = self::numero('Em Disputa', $disputa ? implode(', ', $disputa).' e '.$ultimo : $ultimo, 'alerta');
        }

        return $numeros;
    }

    private function numerosDaCitacao(array $raiz, array $blocos): array
    {
        $porFonte = array_map(fn ($i) => $i['bloco'], array_intersect_key($blocos, EnderecoMaisProvavel::FONTES));
        $end = $porFonte ? $this->enderecos->montar($porFonte, $raiz['documento']) : null;
        $principal = $end['principal'] ?? null;
        if ($principal === null) {
            return [self::numero('Endereço Mais Provável', ($end['total'] ?? 0) ? 'Sem Data' : 'Nenhum até agora', 'alerta')];
        }

        return [
            self::numero('Endereço Mais Provável', $principal['endereco']),
            self::numero('Visto Lá Em', $principal['visto_em']),
            self::numero('Bases Que Confirmam', (string) $principal['bases'], $principal['bases'] > 1 ? 'ok' : 'neutro'),
        ];
    }

    /** Zero só é afirmado quando a fonte respondeu: sem consulta ou sem resposta é dito assim. */
    private function numerosDoRisco(array $blocos): array
    {
        $respondidas = function (string $familia) use ($blocos) {
            $daFamilia = array_filter($blocos, fn ($chave) => self::familia($chave) === $familia, ARRAY_FILTER_USE_KEY);
            $lidas = array_filter($daFamilia, fn ($item, $chave) => in_array(ResultadoFonte::de($chave, $item['bloco'])->estado, self::RESPONDIDOS, true), ARRAY_FILTER_USE_BOTH);

            return [$lidas, $daFamilia === [] ? 'Não Consultado' : 'Sem Resposta'];
        };
        $contagem = fn (string $rotulo, int $n) => self::numero($rotulo, number_format($n, 0, ',', '.'), $n ? 'restricao' : 'ok');

        [$certidoes, $falta] = $respondidas('certidoes');
        $positivas = $certidoes === [] ? self::numero('Certidões Positivas', $falta) : $contagem('Certidões Positivas',
            count(array_filter($certidoes, fn ($item, $chave) => ResultadoFonte::de($chave, $item['bloco'])->estado === 'Consta', ARRAY_FILTER_USE_BOTH)));

        [$processos, $falta] = $respondidas('processos');
        $reus = [];
        foreach ($processos as $item) {
            foreach ((array) ($item['bloco']['registros'] ?? $item['bloco']['processos'] ?? []) as $p) {
                if (is_array($p) && ResultadoFonte::reu($p)) {
                    // O mesmo processo achado por duas fontes conta uma vez.
                    $reus[preg_replace('/\D/', '', (string) ($p['processo'] ?? $p['numero_cnj'] ?? $p['cnj'] ?? '')) ?: 'sem-numero-'.count($reus)] = true;
                }
            }
        }
        $comoReu = $processos === [] ? self::numero('Processos Como Réu', $falta) : $contagem('Processos Como Réu', count($reus));

        return [$positivas, $comoReu, $this->numeroDasDividas(...$respondidas('dividas'))];
    }

    /** Soma quando todas as fontes detalharam os valores; senão conta os registros. */
    private function numeroDasDividas(array $lidas, string $falta): array
    {
        if ($lidas === []) {
            return self::numero('Dívidas', $falta);
        }
        $dividas = [];
        foreach ($lidas as $chave => $item) {
            if (ResultadoFonte::de($chave, $item['bloco'])->estado !== 'Consta') {
                continue;
            }
            $bloco = $item['bloco'];
            $registros = array_values(array_filter((array) ($bloco['registros'] ?? []), 'is_array'));
            $total = max(count($registros), (int) ($bloco['total_registros'] ?? 0), 1);
            $valores = array_map(fn ($r) => TextoComprovante::centavos($r['valor_protestado'] ?? $r['valor'] ?? $r['total'] ?? null), $registros);
            $soma = TextoComprovante::centavos($bloco['valor_total'] ?? $bloco['total_divida'] ?? null)
                ?? (count($registros) === $total && ! in_array(null, $valores, true) ? array_sum($valores) : null);
            // As fontes de protesto olham os mesmos cartórios: vale a que achou mais.
            $grupo = str_contains($chave, 'protesto') ? 'protesto' : $chave;
            if (! isset($dividas[$grupo]) || $total > $dividas[$grupo][0]) {
                $dividas[$grupo] = [$total, $soma];
            }
        }
        if ($dividas === []) {
            return self::numero('Dívidas', 'Nenhuma', 'ok');
        }
        $somas = array_column($dividas, 1);

        return self::numero('Dívidas', in_array(null, $somas, true) ? self::quantos(array_sum(array_column($dividas, 0)), 'Registro', 'Registros')
            : 'R$ '.number_format(array_sum($somas) / 100, 2, ',', '.'), 'restricao');
    }

    /** Pedidos ainda na origem para as pessoas do caso: os dois que {@see NovidadesDosCasos} acompanha. */
    private function esperando(int $u, array $pessoas): array
    {
        $nomes = array_column($pessoas, 'nome', 'documento');
        $docs = array_column($pessoas, 'documento');
        $item = fn (string $titulo, string $doc, $desde) => ['titulo' => $titulo, 'detalhe' => 'Pedido para '.($nomes[$doc] ?? Documento::formatar($doc)).'. Avisamos quando chegar.',
            'desde' => HoraBr::de($desde, 'd/m/Y H:i'), 'ordem' => $desde?->getTimestamp() ?? 0];

        $certidoes = CertidaoPedido::query()->where('user_id', $u)->whereIn('estado', CertidaoPedido::ABERTOS)->whereIn('alvo_documento', $docs)
            ->get(['tipo', 'alvo_documento', 'solicitado_em', 'created_at'])
            ->map(fn ($p) => $item(NomeFonte::de((string) $p->tipo), (string) $p->alvo_documento, $p->solicitado_em ?? $p->created_at));
        $pesquisas = PesquisaPreviaPedido::query()->where('user_id', $u)->whereIn('estado', PesquisaPreviaPedido::ABERTOS)->whereIn('documento', $docs)
            ->get(['documento', 'uf', 'created_at'])
            ->map(fn ($p) => $item('Pesquisa Prévia de Imóveis'.($p->uf ? ' em '.$p->uf : ''), (string) $p->documento, $p->created_at));

        return collect($certidoes->all())->concat($pesquisas->all())->sortBy('ordem')
            ->map(fn ($i) => ['titulo' => $i['titulo'], 'detalhe' => $i['detalhe'], 'desde' => $i['desde']])->values()->all();
    }

    /** @return array{em_nome: list<array>, saiu: list<array>, outros: list<array>} */
    private function bensDaTela(array $lista, array $pessoas, array $blocos): array
    {
        $nomes = array_column($pessoas, 'nome', 'documento');
        $grupos = ['em_nome' => [], 'saiu' => [], 'outros' => []];
        foreach ($lista as $b) {
            $selo = fn (string $texto, string $tom) => compact('texto', 'tom');
            $confianca = $b['confianca'] ?? null;
            $selos = [match ($confianca) {
                Bem::CONFIANCA_REGISTRO_OFICIAL => $selo('Registro Oficial', 'info'),
                Bem::CONFIANCA_CONFIRMADO => $selo('Confirmado', 'info'),
                Bem::CONFIANCA_INDICIO => $selo('Indício', 'neutro'),
                Bem::CONFIANCA_DECLARADO => $selo('Autodeclarado', 'neutro'),
                default => null,
            }];
            // Linha de saída lida na matrícula (sem confiança) ou ex-proprietário.
            if ($b['grupo'] === 'saiu') {
                $selos[] = $selo($b['situacao'], 'alerta');
            } elseif (($b['restricao'] ?? '') !== '') {
                // `situacao` é cortada para caber no PDF; a tela mostra a restrição inteira.
                $selos[] = $selo($b['restricao'], 'alerta');
            }
            foreach ($b['onus'] ?? [] as $onus) {
                $selos[] = $selo($onus.' Vigente', 'alerta');
            }
            if ($b['fipe'] ?? null) {
                $selos[] = $selo('FIPE '.$b['fipe'], 'neutro');
            }
            $veiculo = $b['tipo'] === 'veiculo';
            $titulo = match (true) {
                $veiculo => $b['descricao'] ?: 'Veículo '.$b['bem'],
                in_array($b['tipo_bem'] ?? null, Bem::TIPOS_IMOVEL_COM_MATRICULA, true) => 'Matrícula '.$b['bem'],
                ($b['tipo_bem'] ?? null) === Bem::TIPO_IMOVEL_UNIAO => 'Imóvel da União '.$b['bem'],
                default => $b['bem'],
            };
            $detalhe = match (true) {
                // Só a linha lida na matrícula traz a forma e a data da saída.
                ! isset($b['tipo_bem']) => $b['onde_detalhe'],
                $veiculo => $b['descricao'] ? 'Placa '.$b['bem'] : '',
                default => $b['descricao'],
            };
            if ($b['grupo'] === 'outros') {
                $detalhe = implode(', ', array_filter(['De '.($nomes[$b['documento']] ?? Documento::formatar($b['documento'])), $detalhe]));
            }
            $fonte = $blocos[$b['documento']][$b['fonte']] ?? null;
            $grupos[$b['grupo']][] = [
                'tipo' => $b['tipo'], 'titulo' => $titulo, 'onde' => $b['onde'], 'detalhe' => $detalhe,
                'selos' => array_values(array_filter($selos)), 'indicio' => $confianca === Bem::CONFIANCA_INDICIO,
                'prova' => $b['anexo'] ?? ($fonte ? $fonte['resultado'].':'.$b['fonte'] : null),
            ];
        }

        return $grupos;
    }

    /** Texto de origem pode trazer travessão ou ponto médio; a tela não usa nenhum dos dois. */
    private static function semTravessao(array $dados): array
    {
        array_walk_recursive($dados, function (&$v) {
            if (is_string($v)) {
                $v = str_replace([' — ', ' · ', '—'], [', ', ', ', '-'], $v);
            }
        });

        return $dados;
    }

    /** "Não procuramos" não é "não achamos": o que o dossiê não cobre e como cobrir. */
    private function lacunas(array $raiz, array $familias, array $blocos, array $bens, ?array $recorte, ?string $motivo): array
    {
        $doDevedor = $blocos[$raiz['documento']] ?? [];
        $itens = [];
        foreach ($familias as $f) {
            if (! collect(array_keys($doDevedor))->contains(fn ($k) => self::familia($k) === $f)) {
                $itens[] = ['icone' => self::FAMILIAS[$f][2], 'titulo' => self::FAMILIAS[$f][0].' Sem Consulta', 'detalhe' => 'Nenhuma fonte desta pergunta foi consultada para '.$raiz['nome'].'.', 'cobrir' => self::FAMILIAS[$f][3]];
            }
        }
        foreach ($doDevedor as $fonte => $item) {
            $estado = ResultadoFonte::de($fonte, $item['bloco'])->estado;
            if (in_array($estado, ['Fora do Ar', 'Em Andamento', 'Sem Emissão'], true)) {
                $quando = HoraBr::de($item['consultado_em'], 'd/m/Y');
                $itens[] = ['icone' => 'relogio', 'titulo' => Str::limit(NomeFonte::de($fonte), 48), 'detalhe' => match ($estado) {
                    'Fora do Ar' => 'A fonte estava fora do ar em '.$quando.'.',
                    'Em Andamento' => 'A fonte ainda não respondeu ao pedido de '.$quando.'.',
                    default => 'A fonte respondeu sem emitir a certidão em '.$quando.'. Isso não indica débito.',
                }, 'cobrir' => $estado === 'Em Andamento' ? 'Aguardar a Resposta' : 'Emitir de Novo', 'familia' => self::familia($fonte), 'nome' => NomeFonte::de($fonte)];
            }
        }
        if ($previa = $doDevedor['pesquisa_previa_bens']['bloco'] ?? null) {
            $ufs = array_values(array_filter((array) ($previa['ufs_pesquisadas'] ?? []), 'is_string'));
            if ($ufs && count($ufs) < 27) {
                $itens[] = ['icone' => 'casa', 'titulo' => 'Imóveis Fora de '.Str::limit(implode(', ', $ufs), 24), 'detalhe' => 'A pesquisa de imóveis cobriu só '.(count($ufs) === 1 ? 'o estado de '.$ufs[0] : count($ufs).' estados').'.',
                    'cobrir' => 'Pesquisar Imóveis nas Outras '.(27 - count($ufs)).' UFs', 'familia' => 'bens',
                    'alcance' => count($ufs) === 1 ? 'Só o estado de '.$ufs[0].' foi pesquisado.' : 'Só '.count($ufs).' estados foram pesquisados.'];
            }
        }
        if (collect($bens['lista'])->contains(fn ($b) => $b['tipo'] === 'veiculo' && $b['grupo'] !== 'outros' && $b['onde'] === 'Base Comercial')) {
            $itens[] = ['icone' => 'chave', 'titulo' => 'Veículos Sem Certidão', 'detalhe' => 'Os veículos vêm de base comercial, sem certidão do Detran.', 'cobrir' => 'Certidão de Veículos do Detran', 'familia' => 'bens'];
        }
        if ($recorte) {
            $itens[] = ['icone' => 'documento', 'titulo' => 'Comprovantes Fora do Anexo', 'detalhe' => number_format($recorte['total'] - $recorte['exibidos'], 0, ',', '.').' comprovantes ficaram nas consultas, na plataforma.', 'cobrir' => 'Baixar na Consulta'];
        }
        if ($motivo === 'Cobrança de Dívida') {
            $itens[] = ['icone' => 'cartao', 'titulo' => 'Contas e Aplicações', 'detalhe' => 'Saldo bancário só aparece por ordem judicial.', 'cobrir' => 'Pedir Sisbajud no Processo'];
        }

        return $itens;
    }

    /**
     * A rede em posições fixas: o devedor no centro, até seis nós em volta numa elipse, e o imóvel
     * transferido em âmbar. As linhas vão num SVG sem texto (o desenhista de SVG do dompdf não
     * escreve com a Archivo); caixas e rótulos são HTML posicionado por cima.
     */
    private function desenhoDaRede(array $pessoas, array $arestas, array $transferencias, bool $comAtencao): array
    {
        $altura = $comAtencao ? 250 : 320;
        $ligados = collect($arestas)->flatMap(fn ($a) => [$a['de'], $a['para']])->countBy();
        $nos = collect(array_slice($pessoas, 1))->sortByDesc(fn ($p) => $ligados[$p['no']] ?? 0)->take(6)->values()
            ->map(fn ($p) => ['id' => $p['no'], 'nome' => $p['nome'], 'sub' => $p['papel'], 'tipo' => $p['tipo'], 'atencao' => false])->all();
        $t = $transferencias[0] ?? null;
        $extra = [];
        if ($t && count($nos) < 6) {
            $nos[] = ['id' => 'bem', 'nome' => 'Matrícula '.$t['matricula'], 'sub' => Str::limit($t['cartorio'], 24), 'tipo' => 'BEM', 'atencao' => true];
            $extra[] = ['de' => $pessoas[0]['no'], 'para' => 'bem', 'rotulo' => $t['forma'].' em '.$t['data']->format('d/m/Y'), 'comercial' => false, 'atencao' => true];
            if ($t['para_documento'] && collect($nos)->contains('id', (strlen($t['para_documento']) === 11 ? 'pf_' : 'pj_').$t['para_documento'])) {
                $extra[] = ['de' => 'bem', 'para' => (strlen($t['para_documento']) === 11 ? 'pf_' : 'pj_').$t['para_documento'], 'rotulo' => 'Recebeu', 'comercial' => false, 'atencao' => true];
            }
        }
        $centro = [341, $altura / 2];
        $posicoes = [$pessoas[0]['no'] => $centro];
        $n = count($nos);
        foreach ($nos as $i => $no) {
            $angulo = -M_PI / 2 + 2 * M_PI * $i / max(1, $n);
            $posicoes[$no['id']] = [341 + 251 * cos($angulo), $altura / 2 + ($altura / 2 - 27) * sin($angulo)];
        }
        $caixas = [['id' => $pessoas[0]['no'], 'nome' => $pessoas[0]['nome'], 'sub' => $pessoas[0]['papel'], 'tipo' => $pessoas[0]['tipo'], 'atencao' => false], ...$nos];
        $caixas = array_map(fn ($c) => $c + ['x' => (int) round($posicoes[$c['id']][0] - 90), 'y' => (int) round($posicoes[$c['id']][1] - 23)], $caixas);
        $linhas = [];
        $svg = '';
        foreach ([...array_map(fn ($a) => $a + ['atencao' => false], $arestas), ...$extra] as $a) {
            if (! isset($posicoes[$a['de']], $posicoes[$a['para']])) {
                continue;
            }
            [$x1, $y1] = $posicoes[$a['de']];
            [$x2, $y2] = $posicoes[$a['para']];
            $cor = $a['atencao'] ? '#c48a00' : '#7e8b9d';
            $svg .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1.5"%s/>', $x1, $y1, $x2, $y2, $cor, $a['comercial'] ? ' stroke-dasharray="5,4"' : '');
            $linhas[] = ['rotulo' => $a['rotulo'], 'x' => (int) round(($x1 + $x2) / 2), 'y' => (int) round(($y1 + $y2) / 2), 'atencao' => $a['atencao']];
        }

        return [
            'altura' => $altura,
            'vazia' => $n === 0,
            'linhas' => $linhas,
            'caixas' => $caixas,
            'svg' => 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="682" height="'.$altura.'" viewBox="0 0 682 '.$altura.'">'.$svg.'</svg>'),
        ];
    }

    /**
     * Os fatos que a IA pode citar: só o que o dossiê imprime, cada um com a referência da folha
     * ou do comprovante. A conferência de números usa esta mesma lista.
     *
     * @return list<array{ref:string, texto:string}>
     */
    private function fatos(Investigacao $caso, string $motivo, array $pessoas, array $respostas, array $atencao, array $linha, array $bens, array $lacunas, array $anexos): array
    {
        $ref = fn (?string $anexo, string $secao) => $anexo && collect($anexos)->contains('id', $anexo) ? 'anexo:'.$anexo : 'secao:'.$secao;
        $fatos = [['ref' => 'secao:capa', 'texto' => "Caso {$caso->nome}, motivo {$motivo}. ".$pessoas[0]['papel'].': '.$pessoas[0]['nome'].', '.self::rotuloDocumento($pessoas[0]['documento']).'.']];
        foreach ($respostas as $r) {
            $fatos[] = ['ref' => $ref($r['anexo'], 'capa'), 'texto' => "{$r['titulo']} ({$r['pergunta']}): {$r['fato']}. {$r['detalhe']}"];
        }
        foreach ($atencao as $a) {
            $fatos[] = ['ref' => $ref($a['anexo'], 'capa'), 'texto' => "Pede atenção: {$a['titulo']}. {$a['detalhe']}"];
        }
        foreach (array_slice($pessoas, 1) as $p) {
            $fatos[] = ['ref' => 'secao:pessoas', 'texto' => "No caso: {$p['nome']}, ".self::rotuloDocumento($p['documento']).", papel {$p['papel']}."];
        }
        foreach ($bens['lista'] as $b) {
            $dono = $b['grupo'] === 'saiu' ? 'Bem que saiu do nome do devedor' : 'Bem do devedor';
            $fatos[] = ['ref' => 'secao:patrimonio', 'texto' => "{$dono}: {$b['bem']} {$b['descricao']}, {$b['onde']}, situação {$b['situacao']}."];
        }
        foreach ($linha as $e) {
            $fatos[] = ['ref' => $ref($e['anexo'], 'patrimonio'), 'texto' => "{$e['data']}: {$e['titulo']}. {$e['detalhe']}".($e['marca'] ? " ({$e['marca']})" : '')];
        }
        foreach ($lacunas as $l) {
            $fatos[] = ['ref' => 'secao:lacunas', 'texto' => "Não coberto: {$l['titulo']}. {$l['detalhe']} Para cobrir: {$l['cobrir']}."];
        }

        return $fatos;
    }

    /** O que as consultas de uma pessoa acharam: o resultado mais grave e quantas foram. */
    private function achado(array $blocos): array
    {
        if ($blocos === []) {
            return ['achado' => 'Sem Consulta Própria', 'achado_detalhe' => 'Aparece pelas consultas de outros'];
        }
        $lidos = array_map(fn ($item) => ResultadoFonte::de((string) $item['chave'], $item['bloco']), array_map(
            fn ($chave, $item) => $item + ['chave' => $chave], array_keys($blocos), $blocos));
        usort($lidos, fn ($a, $b) => self::GRAVIDADE[$a->estado] <=> self::GRAVIDADE[$b->estado]);

        return ['achado' => Str::limit($lidos[0]->fato, 30), 'achado_detalhe' => self::quantos(count($blocos), 'Consulta', 'Consultas').', '.Str::limit($lidos[0]->frase, 40)];
    }

    /** A impressão digital do conteúdo: o caso, as pessoas e o SHA de cada anexo, em ordem. */
    private function impressao(int $u, Investigacao $caso, array $pessoas, array $anexos, CarbonImmutable $emitidoEm): string
    {
        return hash('sha256', json_encode([$u, $caso->id, $caso->nome, array_column($pessoas, 'documento'), array_column($anexos, 'sha256'), $emitidoEm->format('c')], JSON_THROW_ON_ERROR));
    }

    private function ultimaConsulta(array $blocos, string $formato = 'd/m/Y'): ?string
    {
        $datas = collect($blocos)->flatten(1)->pluck('consultado_em')->filter();

        return $datas->isEmpty() ? null : HoraBr::de((string) $datas->max(), $formato);
    }

    /** Rótulo em Title Case, como pedem os PDFs: "socio_administrador" vira "Socio Administrador". */
    private static function rotulo(string $texto): string
    {
        return TextoComprovante::nome(mb_strtoupper(trim(str_replace('_', ' ', $texto))));
    }

    private static function rotuloDocumento(string $doc): string
    {
        return (strlen($doc) === 11 ? 'CPF ' : 'CNPJ ').Documento::formatar($doc);
    }

    private static function quantos(int $n, string $um, string $varios): string
    {
        return number_format($n, 0, ',', '.').' '.($n === 1 ? $um : $varios);
    }
}
