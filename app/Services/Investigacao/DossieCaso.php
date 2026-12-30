<?php

namespace App\Services\Investigacao;

use App\Models\BemEncontrado;
use App\Models\Investigacao;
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
use App\Support\TextoOficial;
use App\Support\Uf;
use App\Support\Veiculo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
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
    public const FAMILIAS = [
        'localizar' => ['Contatos', 'Onde ele está?', 'alfinete', 'Consultar Endereços e Telefones'],
        'bens' => ['Bens', 'O que ele tem?', 'casa', 'Pesquisar Imóveis e Veículos'],
        'rural' => ['Imóvel Rural', 'Tem imóvel rural?', 'mapa', 'Consultar CAR e SIGEF'],
        'dividas' => ['Dívidas e Protestos', 'Quanto ele já deve?', 'dinheiro', 'Consultar Protestos e Dívida Ativa'],
        'processos' => ['Processos', 'Quem mais cobra?', 'balanca', 'Fazer a Busca Processual Nacional'],
        'vinculos' => ['Vínculos', 'Com quem ele se liga?', 'pessoas', 'Consultar Participações Societárias'],
        'certidoes' => ['Certidões', 'Há certidão positiva?', 'certificado', 'Emitir as Certidões Federais'],
        'credito' => ['Crédito e Renda', 'Ele tem como pagar?', 'porcento', 'Consultar Score e Renda Presumida'],
    ];

    private const CORTES_DO_BEM = ['bem' => 28, 'descricao' => 34, 'onde' => 34, 'onde_detalhe' => 34];

    /** As mesmas finalidades e a mesma ordem dos atalhos do Estúdio (`estudio-familias.js`). */
    public const MOTIVOS = [
        'Cobrança de Dívida' => ['Devedor', ['localizar', 'bens', 'dividas', 'processos', 'vinculos', 'credito']],
        'Localizar Parte de Processo' => ['Parte', ['localizar', 'processos', 'vinculos']],
        'Análise de Risco' => ['Analisado', ['certidoes', 'processos', 'dividas', 'credito']],
    ];

    public const FALHAS = ['Fora do Ar', 'Sem Emissão'];

    public const GRAVIDADE = ['Consta' => 0, 'Encontrado' => 1, 'Sem Emissão' => 2, 'Em Andamento' => 3, 'Nada Consta' => 4, 'Não Encontrado' => 5, 'Fora do Ar' => 6];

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
        private RuralLoteEstudio $rural,
    ) {}

    /**
     * A leitura do caso, sem anexos, páginas, hash nem IA, e sem criar arquivo: o PDF e a tela ({@see LeituraDoCaso}) partem dela.
     * Por padrão os textos saem cortados na largura da folha; a tela pede `inteira`.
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
     *     fatosDaLinha: list<array<string,mixed>>, matriculas: Collection, lacunas: list<array<string,mixed>>,
     *     semBloco: array<string,list<string>>}  `semBloco`: por documento, a fonte que falhou e nunca trouxe bloco.
     */
    public function leitura(Investigacao $caso, bool $inteira = false): array
    {
        $u = (int) $caso->user_id;
        $motivoTexto = trim((string) $caso->finalidade_lgpd);
        $motivo = collect(array_keys(self::MOTIVOS))->first(fn ($m) => Str::startsWith(Str::lower($motivoTexto), Str::lower($m)));
        [$papelRaiz, $familias] = self::MOTIVOS[$motivo] ?? ['Alvo', []];

        $pessoas = $this->pessoas($caso, $u);
        $docs = array_column($pessoas, 'documento');
        $blocos = $this->blocos($u, $docs, $semBloco);
        foreach ($pessoas as $i => $p) {
            if ($p['nome'] === null) {
                $b = $blocos[$p['documento']]['cadastro']['bloco'] ?? [];
                $pessoas[$i]['nome'] = TextoOficial::nomeEntidade($b['razao_social'] ?? $b['nome'] ?? null, $p['documento']) ?: Documento::formatar($p['documento']);
            }
        }
        $raiz = $pessoas[0];
        $falharam = $semBloco[$raiz['documento']] ?? [];
        $familias = $familias ?: array_values(array_unique(array_filter(array_map(
            self::familia(...), [...array_keys($blocos[$raiz['documento']] ?? []), ...$falharam]))));
        // A ordem do motivo vem antes de qualquer família complementar na capa.
        if ($motivo === null) {
            $familias = array_values(array_intersect(array_keys(self::FAMILIAS), array_diff($familias, ['rural'])));
        }

        $matriculas = $this->matriculas($u, $raiz);
        $transferencias = $this->transferencias($matriculas, $raiz);
        // Venda de uma parte ou recompra: o imóvel segue em nome dele, a transferência é só história.
        $saidas = array_values(array_filter($transferencias, fn ($t) => ! $t['ficou']));
        $bens = $this->bens($u, $docs, $saidas, $matriculas);
        $execucao = $this->execucao($blocos[$raiz['documento']] ?? []);
        foreach (array_reverse($saidas) as $t) {
            array_unshift($bens['lista'], ['tipo' => 'imovel', 'bem' => 'Matrícula '.$t['matricula'], 'placa' => false, 'descricao' => '',
                'onde' => $t['cartorio'] ?: 'Registro de Imóveis', 'onde_detalhe' => $t['forma'].' em '.$t['data']->format('d/m/Y'), 'cortes' => self::CORTES_DO_BEM,
                'situacao' => $execucao && $t['data']->greaterThan($execucao['data']) ? 'Após a Ação' : 'Transferido', 'tom' => 'alerta', 'ordem' => 0, 'fonte' => $t['anexo'] ? explode(':', $t['anexo'], 2)[1] : '', 'anexo' => $t['anexo'],
                'grupo' => 'saiu', 'documento' => $raiz['documento'], 'consultado_em' => $t['consultado_em']]);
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
            $transferencias[$i]['frase'] = $quem === null ? null : ($t['ficou'] && ! $t['recomprou'] ? 'Parte da ' : '').'Matrícula '.$t['matricula'].' '.(self::DESTINOS[$t['forma_chave']] ?? 'transferida para')
                .' '.$quem['nome'].($quem['papel'] === 'No Caso' ? '' : ', '.mb_strtolower($quem['papel']));
        }

        $responder = fn ($f) => $this->resposta($f, $raiz, $blocos[$raiz['documento']] ?? [], $bens, $transferencias, $falharam);
        $respostas = array_map($responder, $familias);
        if (! in_array('rural', $familias, true)) {
            $rural = $responder('rural');
            if ($rural['selo'] === 'Encontrado' || str_contains(Str::ascii(Str::lower($motivoTexto)), 'rural')) {
                $familias[] = 'rural';
                $respostas[] = $rural;
            }
        }
        $atencao = $this->atencao($raiz, $blocos[$raiz['documento']] ?? [], $transferencias, $execucao, $matriculas);
        $fatosDaLinha = $this->fatosDaLinha($pessoas, $blocos, $transferencias, $execucao);
        $linha = self::cortarLinha($fatosDaLinha);
        $lacunas = $this->lacunas($raiz, $familias, $blocos, $bens, null, $motivo, $falharam);

        if (! $inteira) {
            $respostas = self::cortar(array_map(fn ($r) => $r + ['cortes' => ['fato' => 34, 'detalhe' => 96]], $respostas));
            $atencao = self::cortar(array_map(fn ($a) => Arr::except($a, ['titulo_resumo', 'detalhe_resumo']), $atencao));
            $fatosDaLinha = array_map(fn ($e) => Arr::except($e, 'titulo_resumo'), $fatosDaLinha);
            $bens['lista'] = self::cortar($bens['lista']);
            // Dois fatos que só diferem depois do corte saem uma vez na folha.
            $linha = self::cortarLinha(collect(self::cortar($fatosDaLinha))->unique(fn ($e) => $e['ordem'].$e['titulo'])->values()->all());
        }

        return compact('motivo', 'motivoTexto', 'papelRaiz', 'familias', 'pessoas', 'blocos', 'bens', 'transferencias',
            'execucao', 'relacoes', 'respostas', 'atencao', 'linha', 'fatosDaLinha', 'matriculas', 'lacunas', 'semBloco') + ['raiz' => $pessoas[0]];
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
            'semBloco' => $semBloco,
        ] = $this->leitura($caso);
        // O PDF lista os bens do devedor; os de outras pessoas do caso só entram na contagem.
        $bens['lista'] = array_values(array_filter($bens['lista'], fn ($b) => $b['grupo'] !== 'outros'));

        [$anexos, $recorte, $temporarios] = $this->anexos($u, $pessoas, $blocos);
        $lacunas = $this->lacunas($raiz, $familias, $blocos, $bens, $recorte, $motivo, $semBloco[$raiz['documento']] ?? []);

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
            'demaisRespostas' => array_slice($respostas, 6),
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
            CreditoEstudio::ehFonte($chave) || $chave === 'renda_presumida' => 'credito',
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
                    $lista[$doc]['nome'] = TextoOficial::nomeEntidade((string) $linha->nome, $doc);
                }

                continue;
            }
            $lista[$doc] = [
                'documento' => $doc,
                'nome' => filled($linha->nome) && Documento::normalizar((string) $linha->nome) !== $doc ? TextoOficial::nomeEntidade((string) $linha->nome, $doc) : null,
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
    private function blocos(int $u, array $docs, ?array &$semBloco = null): array
    {
        $chave = Documento::sqlChave('coalesce(c.documento, p.documento, r.alvo_documento)');
        $resultados = DB::table('consulta_resultados as r')
            ->join('consulta_lotes as l', 'l.id', '=', 'r.consulta_lote_id')
            ->leftJoin('clientes as c', fn ($j) => $j->on('c.id', '=', 'r.cliente_id')->where('c.user_id', $u))
            ->leftJoin('participantes as p', fn ($j) => $j->on('p.id', '=', 'r.participante_id')->where('p.user_id', $u))
            ->where('l.user_id', $u)
            ->whereRaw("{$chave} in (".implode(',', array_fill(0, count($docs), '?')).')', $docs)
            ->select('r.id', 'r.consulta_lote_id')
            ->selectRaw("coalesce(r.consultado_em, r.created_at) as em, {$chave} as doc");
        $recentes = (clone $resultados)->selectRaw('r.resultado_dados::jsonb as resultado_dados')
            ->orderByDesc('em')->orderByDesc('r.id')->limit(400);
        // A capa resume os resultados recentes. O alcance reúne também as pesquisas de UFs anteriores a esse recorte.
        $previa = "r.resultado_dados::jsonb -> 'pesquisa_previa_bens'";
        $pesquisas = $resultados->whereRaw("jsonb_typeof({$previa} -> 'ufs_pesquisadas') = 'array'")
            ->selectRaw("jsonb_build_object('pesquisa_previa_bens', {$previa}) as resultado_dados");
        $linhas = DB::query()->fromSub($recentes->unionAll($pesquisas), 'resultados')
            ->orderByDesc('em')->orderByDesc('id')->cursor();
        $blocos = array_fill_keys($docs, []);
        $falhas = [];
        $cobertura = [];
        foreach ($linhas as $linha) {
            $dados = (array) json_decode((string) $linha->resultado_dados, true);
            // O CadastroFonte grava o CNPJ na raiz do resultado, como lê o `FamiliasLoteEstudio`.
            if ((array_key_exists('qsa', $dados) || isset($dados['razao_social'])) && ! isset($dados['cadastro'])) {
                $dados['cadastro'] = array_intersect_key($dados, array_flip(['razao_social', 'situacao_cadastral', 'data_inicio_atividade', 'capital_social', 'endereco', 'qsa',
                    'comprovante_arquivo', 'comprovante_consulta_arquivo', 'comprovante_excluido_em']));
            }
            // A falha que não produz bloco mora só aqui (formato antigo: lista de chaves).
            foreach ((array) ($dados['_fontes_erro'] ?? []) as $fonte => $erro) {
                $falhas[$linha->doc][is_string($fonte) ? $fonte : (string) (is_string($erro) ? $erro : '')] = true;
            }
            $previa = $dados['pesquisa_previa_bens'] ?? [];
            if (is_array($previa) && isset($previa['ufs_pesquisadas']) && ! in_array(ResultadoFonte::de('pesquisa_previa_bens', $previa)->estado, [...self::FALHAS, 'Em Andamento'], true)) {
                foreach ((array) $previa['ufs_pesquisadas'] as $uf) {
                    if (is_string($uf) && Uf::valida($uf)) {
                        $cobertura[$linha->doc][Uf::normalizar($uf)] = true;
                    }
                }
            }
            foreach ($dados as $fonte => $bloco) {
                if (! is_string($fonte) || str_starts_with($fonte, '_') || ! is_array($bloco) || $bloco === [] || isset($blocos[$linha->doc][$fonte])) {
                    continue;
                }
                if (array_is_list($bloco) || NomeFonte::de($fonte) === $fonte && self::familia($fonte) === null) {
                    continue;
                }
                $blocos[$linha->doc][$fonte] = ['bloco' => $bloco, 'resultado' => (int) $linha->id, 'lote' => (int) $linha->consulta_lote_id, 'consultado_em' => $linha->em];
            }
        }
        foreach ($cobertura as $doc => $ufs) {
            $blocos[$doc]['pesquisa_previa_bens']['ufs_cobertas'] = array_keys($ufs);
        }
        $semBloco = [];
        foreach ($falhas as $doc => $daPessoa) {
            $semBloco[$doc] = array_values(array_filter(array_keys(array_diff_key($daPessoa, $blocos[$doc]))));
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
            ->get(['tipo', 'identificador', 'vinculo', 'confianca', 'descricao', 'uf', 'municipio', 'fonte', 'alvo_documento', 'detalhes', 'consultado_em']);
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
            $situacaoVeiculo = (string) ($detalhes['situacao_veiculo'] ?? '');
            $restricao = $b->tipo === Bem::TIPO_VEICULO ? ResultadoFonte::restricoes($detalhes) : '';
            [$situacao, $tom, $ordem] = match (true) {
                $b->vinculo === Bem::VINCULO_EX_PROPRIETARIO => ['Transferido', 'alerta', 1],
                $restricao !== '' => [self::atePalavra($restricao, 16), 'alerta', 2],
                $b->tipo === Bem::TIPO_VEICULO && $b->confianca === Bem::CONFIANCA_REGISTRO_OFICIAL => ['Sem Restrição', 'ok', 3],
                $b->confianca === Bem::CONFIANCA_INDICIO => ['Indício', 'neutro', 4],
                $b->confianca === Bem::CONFIANCA_CONFIRMADO => ['Confirmado', 'info', 3],
                default => ['Registro Oficial', 'info', 3],
            };
            $onde = $comercial ? 'Base Comercial' : (trim(implode(', ', array_filter([$detalhes['cartorio'] ?? null, $b->municipio ? TextoComprovante::nome((string) $b->municipio) : null, $b->uf]))) ?: NomeFonte::de((string) $b->fonte));

            return [
                'tipo' => $b->tipo === Bem::TIPO_VEICULO ? 'veiculo' : 'imovel',
                'bem' => (string) $b->identificador,
                'placa' => $b->tipo === Bem::TIPO_VEICULO,
                'descricao' => (string) ($b->descricao ?? ''),
                'onde' => $onde,
                'onde_detalhe' => filled($detalhes['valor_fipe'] ?? null) ? 'FIPE '.TextoComprovante::reais($detalhes['valor_fipe']) : self::rotulo(Bem::VINCULOS[$b->vinculo] ?? ''),
                'cortes' => self::CORTES_DO_BEM,
                'situacao' => $situacao, 'tom' => $tom, 'ordem' => $ordem,
                'fonte' => (string) $b->fonte,
                'consultado_em' => $b->consultado_em,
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
                'matricula_lida' => $lida !== null,
                // Livre só com prova: matrícula lida que o mostra dono e sem ônus, ou veículo de cadastro oficial sem restrição.
                'situacao_veiculo' => $situacaoVeiculo,
                'livre' => $b->alvo_documento === $raiz && $b->vinculo === Bem::VINCULO_PROPRIETARIO && ($b->tipo === Bem::TIPO_VEICULO
                    ? $b->confianca === Bem::CONFIANCA_REGISTRO_OFICIAL && $restricao === '' && self::situacaoNormal($situacaoVeiculo)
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

    /** Baixado, roubado ou qualquer situação que o cadastro não diga normal não é bem livre. */
    public static function situacaoNormal(string $situacao): bool
    {
        return in_array(Str::slug((string) Veiculo::termo($situacao)), ['', 'em-circulacao', 'circulacao', 'sem-restricao'], true);
    }

    public static function nomeDoOnus(string $tipo): string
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
     * Até 200 leituras de matrícula da conta que citam o devedor, da mais nova para a mais antiga. `dono` diz se a
     * leitura mais nova do mesmo imóvel ainda o mostra como proprietário.
     *
     * @return Collection<int, array{leitura: array<string,mixed>, anexo: ?string, imovel: string, dono: bool, resultado: int, consultado_em: ?string}>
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
            ->orderByDesc('m.id')->limit(200)
            ->select(['m.consulta_resultado_id', 'r.consultado_em', 'r.created_at'])
            ->selectRaw("jsonb_strip_nulls(jsonb_build_object(
                'imovel', m.leitura->'imovel', 'cadeia', m.leitura->'cadeia',
                'proprietarios_atuais', m.leitura->'proprietarios_atuais',
                'onus_vigentes', m.leitura->'onus_vigentes', 'onus_cancelados', m.leitura->'onus_cancelados'
            )) as leitura")
            ->selectRaw("(
                select json_agg(chave) from jsonb_object_keys(case when jsonb_typeof(r.resultado_dados) = 'object'
                    then r.resultado_dados else '{}'::jsonb end) as chave
                where chave like 'registradores_%'
            ) as fontes")
            ->get()->map(function ($l) {
                $fonte = collect((array) json_decode((string) $l->fontes, true))->first(DocumentoSemRequerente::aceitaFonte(...));
                $leitura = (array) json_decode((string) $l->leitura, true);

                return ['leitura' => $leitura, 'anexo' => $fonte ? $l->consulta_resultado_id.':'.$fonte : null,
                    'consultado_em' => $l->consultado_em ?? $l->created_at, 'resultado' => (int) $l->consulta_resultado_id,
                    'imovel' => self::chaveDoImovel((array) ($leitura['imovel'] ?? []))];
            });
        $donos = $leituras->unique('imovel')->mapWithKeys(fn ($m) => [$m['imovel'] => self::cita((array) ($m['leitura']['proprietarios_atuais'] ?? []), $doc)]);

        return $leituras->map(fn ($m) => $m + ['dono' => $donos[$m['imovel']]]);
    }

    /**
     * Matrícula, ordem do cartório e cidade: a IA escreve o mesmo cartório de vários jeitos. Sem as palavras
     * de cartório e a UF, o que sobra do texto é a cidade.
     *
     * @param  array<string,mixed>  $imovel
     */
    private static function chaveDoImovel(array $imovel): string
    {
        $cartorio = Str::slug((string) ($imovel['cartorio'] ?? ''), ' ');
        preg_match('/\d+/', $cartorio, $ordem);
        $genericas = ['cartorio', 'oficio', 'oficial', 'servico', 'servicos', 'registro', 'registral', 'registros', 'registrador',
            'imovel', 'imoveis', 'geral', 'ri', 'cri', 'comarca', 'circunscricao', 'imobiliaria', 'o', 'a', 'e', 'de', 'da', 'do', 'das', 'dos',
            'ac', 'al', 'am', 'ap', 'ba', 'ce', 'df', 'es', 'go', 'ma', 'mg', 'ms', 'mt', 'pa', 'pb', 'pe', 'pi', 'pr', 'rj', 'rn', 'ro', 'rr', 'rs', 'sc', 'se', 'sp', 'to'];
        $cidade = array_filter(explode(' ', $cartorio), fn ($p) => $p !== '' && ! in_array($p, $genericas, true) && ! preg_match('/^\d+o?$/', $p));

        return preg_replace('/\D/', '', (string) ($imovel['matricula'] ?? '')).'|'.ltrim($ordem[0] ?? '', '0').'|'.implode('-', $cidade);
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
        foreach ($matriculas->unique('imovel')->take(20) as ['leitura' => $leitura, 'anexo' => $anexo, 'dono' => $dono]) {
            $numero = (string) ($leitura['imovel']['matricula'] ?? '');
            $onde = ['Matrícula '.$numero, (string) ($leitura['imovel']['cartorio'] ?? '')];
            $vigentes = (array) ($leitura['onus_vigentes'] ?? []);
            foreach (collect($dono ? $vigentes : [])->groupBy(fn ($o) => (string) ($o['tipo'] ?? 'outro')) as $tipo => $onus) {
                $nome = self::nomeDoOnus($tipo);
                $atos = $onus->pluck('ato')->filter()->implode(' e ');
                $itens[] = ['icone' => 'casa', 'titulo' => 'O Imóvel '.$numero.' Tem '.$nome,
                    'titulo_resumo' => mb_strlen($nome) <= 18 ? $nome.' Vigente' : 'Imóvel com Ônus',
                    'detalhe' => implode(', ', array_filter([...$onde, $atos ? 'Em Vigor no '.$atos : null])),
                    'selo' => $nome, 'tom' => 'alerta', 'anexo' => $anexo, 'cortes' => ['titulo' => 90, 'detalhe' => 90, 'selo' => 24]];
            }

            // O identificador do ato pode faltar ou se repetir. Use o par que gerou o alerta.
            $vistos = [];
            foreach (LeituraMatricula::transmissoesAposConstricao($leitura) as [$onus, $venda]) {
                $tipo = $onus['tipo'];
                $atoOnus = (string) ($onus['ato'] ?? '');
                $atoVenda = (string) ($venda['ato'] ?? '');
                $chave = implode('|', [$tipo, $atoOnus, $onus['data'] ?? '', $atoVenda, $venda['data'] ?? '']);
                if (isset($vistos[$chave]) || ! self::cita((array) ($venda['transmitentes'] ?? []), $doc)) {
                    continue;
                }
                $vistos[$chave] = true;
                $itens[] = ['icone' => 'casa', 'titulo' => ($dono ? 'Imóvel Transferido Depois ' : 'Imóvel Saiu do Nome Dele Depois ').self::CONSTRICOES[$tipo],
                    'titulo_resumo' => 'Transferência Após Ônus',
                    'detalhe' => implode(', ', array_filter([...$onde, 'Transmissão '.$atoVenda.($atoOnus !== '' ? ' Depois do '.$atoOnus : '')])),
                    'selo' => self::rotulo(LeituraMatricula::TIPOS_ONUS[$tipo]), 'tom' => 'restricao', 'anexo' => $anexo,
                    'cortes' => ['detalhe' => 90]];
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
        foreach ($matriculas as ['leitura' => $leitura, 'anexo' => $anexo, 'dono' => $dono, 'consultado_em' => $consultadoEm]) {
            $imovel = (array) ($leitura['imovel'] ?? []);
            foreach ((array) ($leitura['cadeia'] ?? []) as $t) {
                $saiu = self::cita((array) ($t['transmitentes'] ?? []), $doc);
                $data = LeituraMatricula::data($t['data'] ?? null);
                if (! $saiu || $data === null) {
                    continue;
                }
                $recomprou = $dono && collect((array) ($leitura['cadeia'] ?? []))->contains(fn ($outra) => self::cita((array) ($outra['adquirentes'] ?? []), $doc)
                    && LeituraMatricula::data($outra['data'] ?? null)?->greaterThan($data));
                $para = collect((array) ($t['adquirentes'] ?? []))->first();
                $saidas[] = [
                    'data' => $data, 'matricula' => (string) ($imovel['matricula'] ?? ''), 'cartorio' => (string) ($imovel['cartorio'] ?? ''),
                    'forma_chave' => (string) ($t['forma'] ?? ''),
                    'forma' => self::rotulo(LeituraMatricula::FORMAS[$t['forma'] ?? ''] ?? 'Transferência'),
                    'para' => $para ? TextoOficial::nomeEntidade($para['nome'] ?? null, $para['documento'] ?? null) : null,
                    'para_documento' => $para ? Documento::normalizar((string) ($para['documento'] ?? '')) : null,
                    'anexo' => $anexo, 'consultado_em' => $consultadoEm, 'ficou' => $dono, 'recomprou' => $recomprou,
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
                $papeis[$nos[$outro]] ??= $rotulo;
            }
        }

        return ['arestas' => array_values($arestas), 'papeis' => $papeis];
    }

    /** Uma resposta por pergunta do motivo, sempre sobre o devedor. */
    public function resposta(string $familia, array $raiz, array $blocos, array $bens, array $transferencias, array $semBloco = []): array
    {
        [$titulo, $pergunta, $icone] = self::FAMILIAS[$familia];
        $daFamilia = array_filter($blocos, fn ($chave) => self::familia($chave) === $familia, ARRAY_FILTER_USE_KEY);
        $base = ['familia' => $familia, 'titulo' => $titulo, 'pergunta' => $pergunta, 'icone' => $icone,
            'comercial' => $daFamilia && collect(array_keys($daFamilia))->every(fn ($f) => OrigemComprovante::comercial($f))];
        $falharam = self::fontesSemResposta($familia, $daFamilia, $semBloco);
        $base['sem_resposta'] = count($falharam);
        if ($daFamilia === []) {
            if ($falharam) {
                return $base + self::respostaIncompleta(count($falharam));
            }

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
                        $fato = $cadastro && $parcelas ? $cadastro.' no Cadastro Rural e '.$parcelas.' no SIGEF' : self::quantos($cadastro + $parcelas, 'Imóvel Rural', 'Imóveis Rurais');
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
                    $detalhe = $nome ? 'Inclusive '.TextoOficial::nomeEntidade((string) $nome, 'PJ') : $detalhe;
                    [$selo, $tom] = ['Encontrado', 'info'];
                    $anexo = $daFamilia['participacao_societaria']['resultado'].':participacao_societaria';
                }
                break;
            case 'credito':
                $fontesCredito = array_filter(array_keys($daFamilia), fn ($chave) => CreditoEstudio::ehFonte($chave)
                    && ! in_array($chave, $falharam, true) && $lidos[$chave]->estado !== 'Em Andamento');
                $fonte = collect($fontesCredito)->first(fn ($chave) => $chave !== 'serasa')
                    ?? (in_array('serasa', $fontesCredito, true) ? 'serasa' : null);
                $renda = $daFamilia['renda_presumida']['bloco']['renda_presumida'] ?? null;
                if ($fonte !== null) {
                    $credito = CreditoEstudio::ler($daFamilia[$fonte]['bloco']);
                    $negativacoes = $credito['negativacoes'];
                    $score = $credito['score'] !== null ? 'Score '.$credito['score']['valor'] : null;
                    $anexo = $daFamilia[$fonte]['resultado'].':'.$fonte;
                    if ($negativacoes === null) {
                        $fato = $score ?? 'Não Informado';
                        $detalhe = 'O bureau não informou as negativações';
                        [$selo, $tom] = $score !== null ? ['Encontrado', 'info'] : ['Não Informado', 'neutro'];
                    } elseif ($negativacoes['nada']) {
                        [$fato, $detalhe] = ['Sem Negativações', $score ?? ''];
                        [$selo, $tom] = ['Nada Consta', 'ok'];
                    } else {
                        $total = $negativacoes['total'];
                        $credores = count(array_unique(array_filter(array_column($negativacoes['registros'], 'credor'))));
                        $registros = $total > 0 ? self::quantos($total, 'Registro', 'Registros') : null;
                        if ($registros !== null && $credores > 0) {
                            $registros .= ' em '.self::quantos($credores, 'Credor', 'Credores');
                        }

                        $fato = $total > 0 && $negativacoes['valor'] > 0
                            ? $credito['destaque'].' em Negativações' : $credito['destaque'];
                        $detalhe = implode(', ', array_filter([$registros, $score]));
                        [$selo, $tom] = ['Consta', 'restricao'];
                    }
                    if ($negativacoes !== null || $score !== null) {
                        break;
                    }
                }
                if (filled($renda) && is_scalar($renda)) {
                    $fato = 'Renda Presumida';
                    $detalhe = 'Renda Presumida de '.(TextoComprovante::reais($renda) ?? $renda).' por Mês';
                    [$selo, $tom] = ['Encontrado', 'info'];
                    $anexo = $daFamilia['renda_presumida']['resultado'].':renda_presumida';
                }
                break;
            case 'certidoes':
                $positivas = collect($lidos)->filter(fn ($l) => $l->estado === 'Consta')->count();
                $fato = $positivas ? self::quantos($positivas, 'Certidão Positiva', 'Certidões Positivas') : self::quantos(count($lidos), 'Certidão Emitida', 'Certidões Emitidas');
                $detalhe = $positivas ? 'De '.self::quantos(count($lidos), 'Certidão Pedida', 'Certidões Pedidas').'.' : $detalhe;
                break;
        }

        if ($falharam) {
            $n = count($falharam);
            $encontrou = in_array($selo, ['Consta', 'Encontrado', 'Localizado', 'Sem Data'], true)
                || ($familia === 'bens' && $bens['saiu'] > 0);
            if (! $encontrou) {
                return $base + self::respostaIncompleta($n);
            }
            $detalhe = self::quantos($n, 'Fonte Sem Resposta', 'Fontes Sem Resposta').'. '.$detalhe;
        }

        return $base + ['fato' => $fato, 'detalhe' => $detalhe, 'selo' => $selo, 'tom' => $tom, 'anexo' => $anexo];
    }

    public static function fontesSemResposta(string $familia, array $blocos, array $semBloco): array
    {
        $falharam = array_keys(array_filter($blocos, function ($item, $fonte) use ($familia) {
            if (self::familia($fonte) !== $familia) {
                return false;
            }
            $bloco = $item['bloco'];
            $estado = ResultadoFonte::de($fonte, $bloco)->estado;
            if ($estado === 'Sem Emissão' && CreditoEstudio::ehFonte($fonte) && is_numeric($bloco['score'] ?? null)) {
                return false;
            }

            return in_array($estado, self::FALHAS, true);
        }, ARRAY_FILTER_USE_BOTH));

        return array_values(array_unique([...$falharam, ...array_filter($semBloco, fn ($fonte) => self::familia($fonte) === $familia)]));
    }

    private static function respostaIncompleta(int $n): array
    {
        return ['fato' => 'Sem Resposta de '.self::quantos($n, 'Fonte', 'Fontes'), 'detalhe' => '',
            'selo' => 'Sem Resposta', 'tom' => 'neutro', 'anexo' => null];
    }

    /** O que pede atenção, do mais grave ao menos grave. Sempre do devedor. */
    private function atencao(array $raiz, array $blocos, array $transferencias, ?array $execucao, Collection $matriculas): array
    {
        $itens = [];
        foreach ($transferencias as $t) {
            $depois = $execucao && $t['data']->greaterThan($execucao['data']);
            $itens[] = ['icone' => 'casa', 'titulo' => $t['frase'] ?? 'Imóvel Transferido '.($depois ? 'Depois da Ação' : 'por '.$t['forma']),
                'titulo_resumo' => match (true) {
                    $t['recomprou'] => 'Imóvel Transferido',
                    $t['ficou'] => 'Transferência de Parte',
                    default => 'Imóvel Saiu do Nome Dele',
                },
                'detalhe_resumo' => implode(', ', array_filter(['Matrícula '.$t['matricula'], $t['data']->format('d/m/Y'), $t['para'] ?? null])),
                'detalhe' => implode(', ', array_filter(['Matrícula '.$t['matricula'], $t['cartorio'], $t['forma'].' em '.$t['data']->format('d/m/Y')])),
                'selo' => $depois ? 'Após a Ação' : 'Transferido', 'tom' => 'alerta', 'anexo' => $t['anexo'], 'cortes' => ['titulo' => 110, 'detalhe' => 90]];
        }
        if (($pgfn = $blocos['pgfn_devedores'] ?? null) && ($r = ResultadoFonte::de('pgfn_devedores', $pgfn['bloco']))->estado === 'Consta') {
            $metricas = array_column($r->linhas, 'valor', 'rotulo');
            $ajuizadas = (int) ($metricas['Já na Justiça'] ?? 0);
            $itens[] = ['icone' => 'dinheiro', 'titulo' => 'Dívida Ativa da União'.(isset($metricas['Valor Somado']) ? ', '.$metricas['Valor Somado'] : ''),
                'titulo_resumo' => 'Dívida Ativa da União',
                'detalhe_resumo' => implode(', ', array_filter([$metricas['Valor Somado'] ?? null, isset($metricas['Inscrições']) ? $metricas['Inscrições'].' Inscrições' : null])),
                'detalhe' => 'PGFN, '.implode(', ', array_filter([isset($metricas['Inscrições']) ? $metricas['Inscrições'].' Inscrições' : null, $ajuizadas ? $ajuizadas.' Já na Justiça' : null])),
                'selo' => $ajuizadas ? 'Ajuizada' : 'Em Cobrança', 'tom' => 'restricao', 'anexo' => $pgfn['resultado'].':pgfn_devedores'];
        }
        foreach ($blocos as $fonte => $item) {
            if (! str_contains($fonte, 'protesto') || ($r = ResultadoFonte::de($fonte, $item['bloco']))->estado !== 'Consta') {
                continue;
            }
            $cartorios = collect($r->linhas)->firstWhere('rotulo', 'Cartórios')['valor'] ?? null;
            $itens[] = ['icone' => 'documento', 'titulo' => $r->fato, 'titulo_resumo' => 'Protesto Registrado', 'detalhe' => $r->frase.($cartorios ? ' Em '.self::quantos((int) $cartorios, 'Cartório', 'Cartórios').'.' : ''),
                'selo' => 'Protestado', 'tom' => 'restricao', 'anexo' => $item['resultado'].':'.$fonte, 'cortes' => ['titulo' => 60, 'detalhe' => 90]];
        }
        foreach ($blocos as $fonte => $item) {
            if (self::familia($fonte) === 'certidoes' && ResultadoFonte::de($fonte, $item['bloco'])->estado === 'Consta') {
                $itens[] = ['icone' => 'certificado', 'titulo' => NomeFonte::de($fonte), 'titulo_resumo' => 'Certidão Positiva', 'detalhe_resumo' => NomeFonte::de($fonte), 'detalhe' => 'A certidão saiu positiva.',
                    'selo' => 'Positiva', 'tom' => 'restricao', 'anexo' => $item['resultado'].':'.$fonte, 'cortes' => ['titulo' => 60]];
            }
        }
        if ($execucao) {
            $itens[] = ['icone' => 'balanca', 'titulo' => $execucao['classe'].' Contra '.($raiz['tipo'] === 'PF' ? 'Ele' : 'a Empresa'),
                'titulo_resumo' => $execucao['execucao'] ? 'Execução Ajuizada' : 'Processo Distribuído',
                'detalhe' => implode(', ', array_filter([$execucao['tribunal'], $execucao['processo'], 'Distribuída em '.$execucao['data']->format('d/m/Y')])),
                'selo' => $execucao['execucao'] ? 'Execução' : 'Réu', 'tom' => 'info', 'anexo' => $execucao['anexo'], 'cortes' => ['titulo' => 60, 'detalhe' => 90]];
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
        $evento = function (?string $data, string $titulo, string $detalhe, string $cor, ?string $anexo, ?string $marca = null, bool $fixo = false, int $limite = 56, bool $extra = false, string $tituloResumo = '') use (&$eventos) {
            $ordem = TextoComprovante::ordemData($data);
            if ($ordem !== '') {
                $eventos[] = ['ordem' => $ordem, 'data' => CarbonImmutable::createFromFormat('Ymd', $ordem)->format('d/m/Y'), 'titulo' => $titulo, 'titulo_resumo' => $tituloResumo,
                    'detalhe' => $detalhe, 'cor' => $cor, 'anexo' => $anexo, 'marca' => $marca, 'fixo' => $fixo, 'extra' => $extra, 'cortes' => ['titulo' => $limite, 'detalhe' => 80]];
            }
        };
        $raiz = $pessoas[0]['documento'];
        foreach ($pessoas as $p) {
            $cadastro = $blocos[$p['documento']]['cadastro'] ?? null;
            if ($p['tipo'] === 'PJ' && $cadastro) {
                $evento($cadastro['bloco']['data_inicio_atividade'] ?? $cadastro['bloco']['abertura'] ?? null, 'Abertura de '.$p['nome'], 'Receita Federal', 'neutro', $cadastro['resultado'].':cadastro', tituloResumo: 'Empresa Aberta');
            }
        }
        if ($s = $blocos[$raiz]['participacao_societaria'] ?? null) {
            foreach (array_values((array) ($s['bloco']['participacoes'] ?? [])) as $i => $e) {
                $nome = is_array($e) ? ($e['razao_social'] ?? $e['nome'] ?? $e['empresa'] ?? null) : null;
                if ($nome && is_array($e)) {
                    $evento($e['data_entrada'] ?? null, 'Entra na Sociedade '.TextoOficial::nomeEntidade((string) $nome, 'PJ'), 'Receita Federal', 'neutro', $s['resultado'].':participacao_societaria', extra: $i >= 3, tituloResumo: 'Entrada na Sociedade');
                }
            }
        }
        if ($execucao) {
            $evento($execucao['data']->format('Y-m-d'), $execucao['classe'].' Distribuída', trim($execucao['tribunal'].', '.$execucao['processo'], ', '), 'info', $execucao['anexo'], null, true, tituloResumo: $execucao['execucao'] ? 'Execução Ajuizada' : 'Processo Distribuído');
        }
        foreach ($transferencias as $t) {
            $dias = $execucao && $t['data']->greaterThan($execucao['data']) ? (int) $execucao['data']->diffInDays($t['data']) : null;
            $evento($t['data']->format('Y-m-d'), $t['frase'] ?? $t['forma'].' da Matrícula '.$t['matricula'].($t['para'] ? ' para '.$t['para'] : ''), $t['cartorio'] ?: 'Registro de Imóveis', 'alerta', $t['anexo'],
                $dias !== null ? number_format($dias, 0, ',', '.').($dias === 1 ? ' Dia Depois da ' : ' Dias Depois da ').($execucao['execucao'] ? 'Execução' : 'Ação') : null, true, $t['frase'] ? 90 : 56, tituloResumo: 'Imóvel Transferido');
        }
        foreach ($blocos[$raiz] ?? [] as $fonte => $item) {
            if (str_contains($fonte, 'protesto')) {
                foreach (array_values((array) ($item['bloco']['registros'] ?? [])) as $i => $p) {
                    if (is_array($p)) {
                        $valor = TextoComprovante::reais($p['valor_protestado'] ?? $p['valor'] ?? null);
                        $evento($p['data_protesto'] ?? $p['data'] ?? null, 'Protesto'.($valor ? ' de '.$valor : ''), (string) ($p['cartorio'] ?? 'Cartório de Protesto'), 'restricao', $item['resultado'].':'.$fonte, extra: $i >= 2, tituloResumo: 'Protesto Registrado');
                    }
                }
            }
        }
        if ($pgfn = $blocos[$raiz]['pgfn_devedores'] ?? null) {
            $datas = collect((array) ($pgfn['bloco']['registros'] ?? []))->filter(fn ($i) => is_array($i))->sortBy(fn ($i) => TextoComprovante::ordemData($i['inscrita_em'] ?? $i['data_inscricao'] ?? null));
            if ($primeira = $datas->first()) {
                $evento($primeira['inscrita_em'] ?? $primeira['data_inscricao'] ?? null, 'Primeira Inscrição em Dívida Ativa', 'PGFN, '.($primeira['natureza'] ?? 'Dívida Ativa da União'), 'restricao', $pgfn['resultado'].':pgfn_devedores', tituloResumo: 'Inscrição em Dívida Ativa');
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

    private static function atePalavra(string $texto, int $limite): string
    {
        return Str::limit($texto, $limite, '', preserveWords: true);
    }

    /** Aplica a largura da folha: `cortes` diz o limite de cada campo. O selo é cortado sem reticências. */
    private static function cortar(array $itens): array
    {
        return array_map(function (array $item) {
            foreach ($item['cortes'] ?? [] as $campo => $limite) {
                $item[$campo] = $campo === 'selo' ? self::atePalavra($item[$campo], $limite) : Str::limit($item[$campo], $limite, '...', preserveWords: $campo === 'titulo');
            }
            unset($item['cortes']);

            return $item;
        }, $itens);
    }

    /** "Não procuramos" não é "não achamos": o que o dossiê não cobre e como cobrir. */
    private function lacunas(array $raiz, array $familias, array $blocos, array $bens, ?array $recorte, ?string $motivo, array $semBloco): array
    {
        $doDevedor = $blocos[$raiz['documento']] ?? [];
        $fontesTentadas = [...array_keys($doDevedor), ...$semBloco];
        $itens = [];
        foreach ($familias as $f) {
            if (! collect($fontesTentadas)->contains(fn ($k) => self::familia($k) === $f)) {
                $itens[] = ['icone' => self::FAMILIAS[$f][2], 'titulo' => self::FAMILIAS[$f][0].' Sem Consulta', 'detalhe' => 'Nenhuma fonte desta pergunta foi consultada para '.$raiz['nome'].'.', 'cobrir' => self::FAMILIAS[$f][3]];
            }
        }
        foreach ($doDevedor as $fonte => $item) {
            $estado = ResultadoFonte::de($fonte, $item['bloco'])->estado;
            if (in_array($estado, ['Fora do Ar', 'Em Andamento', 'Sem Emissão'], true)) {
                $quando = HoraBr::de($item['consultado_em'], 'd/m/Y');
                $itens[] = ['icone' => 'relogio', 'titulo' => Str::limit(NomeFonte::de($fonte), 48), 'detalhe' => match ($estado) {
                    'Fora do Ar' => 'A fonte não respondeu em '.$quando.'.',
                    'Em Andamento' => 'A fonte ainda não respondeu ao pedido de '.$quando.'.',
                    default => 'A fonte respondeu sem emitir a certidão em '.$quando.'. Isso não indica débito.',
                }, 'cobrir' => $estado === 'Em Andamento' ? 'Aguardar a Resposta' : 'Emitir de Novo', 'familia' => self::familia($fonte), 'nome' => NomeFonte::de($fonte)];
            }
        }
        foreach ($semBloco as $fonte) {
            $nome = NomeFonte::de($fonte);
            $itens[] = ['icone' => 'relogio', 'titulo' => Str::limit($nome, 48), 'detalhe' => 'A consulta ficou sem resposta.',
                'cobrir' => 'Tentar de Novo', 'familia' => self::familia($fonte), 'nome' => $nome];
        }
        if (isset($doDevedor['pesquisa_previa_bens'])) {
            $ufs = $doDevedor['pesquisa_previa_bens']['ufs_cobertas'] ?? [];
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

    public function ultimaConsulta(array $blocos, string $formato = 'd/m/Y'): ?string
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

    public static function quantos(int $n, string $um, string $varios): string
    {
        return number_format($n, 0, ',', '.').' '.($n === 1 ? $um : $varios);
    }
}
