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
use Carbon\CarbonImmutable;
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

    private const GRAVIDADE = ['Consta' => 0, 'Encontrado' => 1, 'Sem Emissão' => 2, 'Em Andamento' => 3, 'Nada Consta' => 4, 'Não Encontrado' => 5, 'Fora do Ar' => 6];

    public function __construct(private EnderecoMaisProvavel $enderecos) {}

    /**
     * A leitura do caso, sem anexos, páginas, hash nem IA: é o que o PDF imprime e não cria arquivo.
     * As lacunas saem sem o recorte dos comprovantes, que só existe em {@see self::montar()}.
     *
     * @return array<string,mixed>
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

        $bens = $this->bens($u, $docs);
        $transferencias = $this->transferencias($u, $raiz);
        $execucao = $this->execucao($blocos[$raiz['documento']] ?? []);
        foreach (array_reverse($transferencias) as $t) {
            array_unshift($bens['lista'], ['tipo' => 'imovel', 'bem' => Str::limit('Matrícula '.$t['matricula'], 28), 'placa' => false, 'descricao' => '',
                'onde' => Str::limit($t['cartorio'] ?: 'Registro de Imóveis', 34), 'onde_detalhe' => Str::limit($t['forma'].' em '.$t['data']->format('d/m/Y'), 34),
                'situacao' => $execucao && $t['data']->greaterThan($execucao['data']) ? 'Após a Ação' : 'Transferido', 'tom' => 'alerta', 'ordem' => 0, 'fonte' => '', 'anexo' => $t['anexo']]);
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

        $respostas = array_map(fn ($f) => $this->resposta($f, $raiz, $blocos[$raiz['documento']] ?? [], $bens, $transferencias), $familias);
        $atencao = $this->atencao($raiz, $blocos[$raiz['documento']] ?? [], $transferencias, $execucao);
        $linha = $this->linhaDoTempo($pessoas, $blocos, $transferencias, $execucao);
        $lacunas = $this->lacunas($raiz, $familias, $blocos, $bens, null, $motivo);

        return compact('motivo', 'motivoTexto', 'papelRaiz', 'familias', 'pessoas', 'blocos', 'bens', 'transferencias',
            'execucao', 'relacoes', 'respostas', 'atencao', 'linha', 'lacunas') + ['raiz' => $pessoas[0]];
    }

    /**
     * @param  array<string,mixed>|null  $leitura  Texto conferido da IA, com `revisada` quando alguém revisou.
     * @return array<string,mixed> Dados do PDF, com `anexos` (caminhos absolutos) e `temporarios` a apagar depois.
     */
    public function montar(Investigacao $caso, ?array $leitura = null, ?CarbonImmutable $emitidoEm = null): array
    {
        $u = (int) $caso->user_id;
        $emitidoEm ??= CarbonImmutable::now(HoraBr::FUSO);
        [
            'motivo' => $motivo, 'motivoTexto' => $motivoTexto, 'papelRaiz' => $papelRaiz, 'familias' => $familias,
            'pessoas' => $pessoas, 'raiz' => $raiz, 'blocos' => $blocos, 'bens' => $bens, 'transferencias' => $transferencias,
            'execucao' => $execucao, 'relacoes' => $relacoes, 'respostas' => $respostas, 'atencao' => $atencao, 'linha' => $linha,
        ] = $this->leitura($caso);

        [$anexos, $recorte, $temporarios] = $this->anexos($u, $pessoas, $blocos);
        $lacunas = $this->lacunas($raiz, $familias, $blocos, $bens, $recorte, $motivo);

        $leitura = self::leituraValida($leitura);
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
            in_array($chave, ['pesquisa_previa_bens', 'historico_veicular', 'confirmacao_veicular'], true) || ResultadoFonte::veicular($chave)
                || preg_match('/^(sigef|car_|sncr|cafir)/', $chave) === 1 => 'bens',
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

    /** @return array{resumo: array, lista: list<array>, total: int, imoveis: int, veiculos: int, empresas_imoveis: int} */
    private function bens(int $u, array $docs): array
    {
        $raiz = $docs[0];
        $linhas = BemEncontrado::where('user_id', $u)->whereIn('alvo_documento', $docs)
            ->whereIn('tipo', [...Bem::TIPOS_IMOVEL, Bem::TIPO_VEICULO, Bem::TIPO_EMPRESA])
            ->where(fn ($q) => $q->whereNull('vinculo')->orWhereNotIn('vinculo', [Bem::VINCULO_EX_SOCIO, Bem::VINCULO_EX_ADMINISTRADOR]))
            ->orderByDesc('consultado_em')->limit(500)
            ->get(['tipo', 'identificador', 'vinculo', 'confianca', 'descricao', 'uf', 'municipio', 'fonte', 'alvo_documento', 'detalhes']);
        $doDevedor = $linhas->where('alvo_documento', $raiz);
        $outros = $linhas->where('alvo_documento', '!=', $raiz);
        $imovel = fn ($b) => in_array($b->tipo, Bem::TIPOS_IMOVEL, true);
        $resumo = [
            ['Imóveis', 'casa', $linhas->filter($imovel)->count(), $doDevedor->filter($imovel)->count(), $outros->filter($imovel)->count()],
            ['Veículos', 'chave', $linhas->where('tipo', Bem::TIPO_VEICULO)->count(), $doDevedor->where('tipo', Bem::TIPO_VEICULO)->count(), $outros->where('tipo', Bem::TIPO_VEICULO)->count()],
        ];
        $empresas = $doDevedor->where('tipo', Bem::TIPO_EMPRESA)->count();
        $lista = $doDevedor->where('tipo', '!=', Bem::TIPO_EMPRESA)->map(function ($b) {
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
            ];
        })->sortBy('ordem')->values()->all();

        return [
            'resumo' => [
                ...array_map(fn ($r) => ['rotulo' => $r[0], 'icone' => $r[1], 'total' => $r[2],
                    'detalhe' => $r[2] ? number_format($r[3], 0, ',', '.').' em Nome Dele'.($r[4] ? ', '.number_format($r[4], 0, ',', '.').' de Outros no Caso' : '') : 'Nenhum Encontrado'], $resumo),
                ['rotulo' => 'Empresas', 'icone' => 'predio', 'total' => $empresas, 'detalhe' => $empresas ? 'Sócio em '.number_format($empresas, 0, ',', '.') : 'Nenhuma Participação'],
            ],
            'lista' => $lista,
            'total' => count($lista),
            'imoveis' => $resumo[0][3],
            'veiculos' => $resumo[1][3],
            'empresas_imoveis' => $resumo[0][4],
        ];
    }

    /**
     * Imóvel que saiu do nome do devedor, pela cadeia que a leitura da matrícula extraiu. É a única
     * data de saída com fé pública que o acervo tem: o CRV de veículo é reemitido por outros motivos.
     *
     * @return list<array<string,mixed>>
     */
    private function transferencias(int $u, array $raiz): array
    {
        $doc = $raiz['documento'];
        $formatado = (string) Documento::formatar($doc);
        $leituras = DB::table('matricula_leituras as m')
            ->join('consulta_resultados as r', 'r.id', '=', 'm.consulta_resultado_id')
            ->join('consulta_lotes as l', 'l.id', '=', 'r.consulta_lote_id')
            ->where('l.user_id', $u)->where('m.status', 'concluida')
            ->where(fn ($q) => $q->whereRaw('m.leitura::text like ?', ['%'.$doc.'%'])->orWhereRaw('m.leitura::text like ?', ['%'.$formatado.'%']))
            ->orderByDesc('m.id')->limit(20)->get(['m.leitura', 'm.consulta_resultado_id', 'r.resultado_dados']);
        $saidas = [];
        foreach ($leituras as $l) {
            $leitura = (array) json_decode((string) $l->leitura, true);
            $imovel = (array) ($leitura['imovel'] ?? []);
            foreach ((array) ($leitura['cadeia'] ?? []) as $t) {
                $saiu = collect((array) ($t['transmitentes'] ?? []))->contains(fn ($p) => Documento::normalizar((string) ($p['documento'] ?? '')) === $doc);
                $data = LeituraMatricula::data($t['data'] ?? null);
                if (! $saiu || $data === null) {
                    continue;
                }
                $para = collect((array) ($t['adquirentes'] ?? []))->first();
                $fonte = collect(array_keys((array) json_decode((string) $l->resultado_dados, true)))->first(fn ($f) => DocumentoSemRequerente::aceitaFonte((string) $f));
                $saidas[] = [
                    'data' => $data, 'matricula' => (string) ($imovel['matricula'] ?? ''), 'cartorio' => (string) ($imovel['cartorio'] ?? ''),
                    'forma' => self::rotulo(LeituraMatricula::FORMAS[$t['forma'] ?? ''] ?? 'Transferência'),
                    'para' => $para ? TextoComprovante::nome((string) ($para['nome'] ?? '')) : null,
                    'para_documento' => $para ? Documento::normalizar((string) ($para['documento'] ?? '')) : null,
                    'anexo' => $fonte ? $l->consulta_resultado_id.':'.$fonte : null,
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
            case 'bens':
                $partes = array_filter([$bens['imoveis'] ? self::quantos($bens['imoveis'], 'Imóvel', 'Imóveis') : null,
                    $bens['veiculos'] ? self::quantos($bens['veiculos'], 'Veículo', 'Veículos') : null]);
                if ($partes) {
                    $fato = implode(' e ', $partes);
                    $detalhe = 'Em Nome Dele'.($bens['empresas_imoveis'] ? ', Mais '.self::quantos($bens['empresas_imoveis'], 'Imóvel', 'Imóveis').' de Outros no Caso' : '');
                    [$selo, $tom] = ['Encontrado', 'info'];
                }
                if ($transferencias) {
                    [$selo, $tom] = [count($transferencias).(count($transferencias) === 1 ? ' Transferido' : ' Transferidos'), 'alerta'];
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
    private function atencao(array $raiz, array $blocos, array $transferencias, ?array $execucao): array
    {
        $itens = [];
        foreach ($transferencias as $t) {
            $depois = $execucao && $t['data']->greaterThan($execucao['data']);
            $itens[] = ['icone' => 'casa', 'titulo' => 'Imóvel Transferido '.($depois ? 'Depois da Ação' : 'por '.$t['forma']),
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

        return $itens;
    }

    /**
     * Só a data do FATO: abertura, entrada na sociedade, distribuição, transferência, protesto.
     * A data da consulta nunca entra aqui.
     */
    private function linhaDoTempo(array $pessoas, array $blocos, array $transferencias, ?array $execucao): array
    {
        $eventos = [];
        $evento = function (?string $data, string $titulo, string $detalhe, string $cor, ?string $anexo, ?string $marca = null, bool $fixo = false) use (&$eventos) {
            $ordem = TextoComprovante::ordemData($data);
            if ($ordem !== '') {
                $eventos[] = ['ordem' => $ordem, 'data' => CarbonImmutable::createFromFormat('Ymd', $ordem)->format('d/m/Y'), 'titulo' => Str::limit($titulo, 56),
                    'detalhe' => Str::limit($detalhe, 80), 'cor' => $cor, 'anexo' => $anexo, 'marca' => $marca, 'fixo' => $fixo];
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
            foreach (array_slice((array) ($s['bloco']['participacoes'] ?? []), 0, 3) as $e) {
                $nome = is_array($e) ? ($e['razao_social'] ?? $e['nome'] ?? $e['empresa'] ?? null) : null;
                if ($nome && is_array($e)) {
                    $evento($e['data_entrada'] ?? null, 'Entra na Sociedade '.TextoComprovante::nome((string) $nome), 'Receita Federal', 'neutro', $s['resultado'].':participacao_societaria');
                }
            }
        }
        if ($execucao) {
            $evento($execucao['data']->format('Y-m-d'), $execucao['classe'].' Distribuída', trim($execucao['tribunal'].', '.$execucao['processo'], ', '), 'info', $execucao['anexo'], null, true);
        }
        foreach ($transferencias as $t) {
            $dias = $execucao && $t['data']->greaterThan($execucao['data']) ? (int) $execucao['data']->diffInDays($t['data']) : null;
            $evento($t['data']->format('Y-m-d'), $t['forma'].' da Matrícula '.$t['matricula'].($t['para'] ? ' para '.$t['para'] : ''), $t['cartorio'] ?: 'Registro de Imóveis', 'alerta', $t['anexo'],
                $dias !== null ? number_format($dias, 0, ',', '.').($dias === 1 ? ' Dia Depois da ' : ' Dias Depois da ').($execucao['execucao'] ? 'Execução' : 'Ação') : null, true);
        }
        foreach ($blocos[$raiz] ?? [] as $fonte => $item) {
            if (str_contains($fonte, 'protesto')) {
                foreach (array_slice((array) ($item['bloco']['registros'] ?? []), 0, 2) as $p) {
                    if (is_array($p)) {
                        $valor = TextoComprovante::reais($p['valor_protestado'] ?? $p['valor'] ?? null);
                        $evento($p['data_protesto'] ?? $p['data'] ?? null, 'Protesto'.($valor ? ' de '.$valor : ''), (string) ($p['cartorio'] ?? 'Cartório de Protesto'), 'restricao', $item['resultado'].':'.$fonte);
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
        $eventos = collect($eventos)->unique(fn ($e) => $e['ordem'].$e['titulo']);
        $fixos = $eventos->where('fixo', true);
        $resto = $eventos->where('fixo', false)->sortByDesc('ordem')->take(max(0, 5 - $fixos->count()));

        return $fixos->merge($resto)->sortBy('ordem')->take(5)->values()->all();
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
                }, 'cobrir' => $estado === 'Em Andamento' ? 'Aguardar a Resposta' : 'Emitir de Novo'];
            }
        }
        if ($previa = $doDevedor['pesquisa_previa_bens']['bloco'] ?? null) {
            $ufs = array_values(array_filter((array) ($previa['ufs_pesquisadas'] ?? []), 'is_string'));
            if ($ufs && count($ufs) < 27) {
                $itens[] = ['icone' => 'casa', 'titulo' => 'Imóveis Fora de '.Str::limit(implode(', ', $ufs), 24), 'detalhe' => 'A pesquisa de imóveis cobriu só '.(count($ufs) === 1 ? 'o estado de '.$ufs[0] : count($ufs).' estados').'.',
                    'cobrir' => 'Pesquisar Imóveis nas Outras '.(27 - count($ufs)).' UFs'];
            }
        }
        if (collect($bens['lista'])->contains(fn ($b) => $b['tipo'] === 'veiculo' && $b['onde'] === 'Base Comercial')) {
            $itens[] = ['icone' => 'chave', 'titulo' => 'Veículos Sem Certidão', 'detalhe' => 'Os veículos vêm de base comercial, sem certidão do Detran.', 'cobrir' => 'Certidão de Veículos do Detran'];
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
            $fatos[] = ['ref' => 'secao:patrimonio', 'texto' => "Bem do devedor: {$b['bem']} {$b['descricao']}, {$b['onde']}, situação {$b['situacao']}."];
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

    private function ultimaConsulta(array $blocos): ?string
    {
        $datas = collect($blocos)->flatten(1)->pluck('consultado_em')->filter();

        return $datas->isEmpty() ? null : HoraBr::de((string) $datas->max(), 'd/m/Y');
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
