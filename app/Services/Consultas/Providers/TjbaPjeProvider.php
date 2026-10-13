<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TencentCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Djen\TjbaMilitanciaCarteira;
use App\Support\Documento;
use App\Support\Oab;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;

/** RichFaces com Tencent; contrato e evidências em docs/provedores/tjba/sistemas.md. */
class TjbaPjeProvider implements ConsultaProvider
{
    private array $evidencias = [];

    private float $custo = 0;

    private CookieJar $cookies;

    private string $base;

    private string $appId;

    private int $buscas = 0;

    private float $inicio = 0;

    public function nome(): string
    {
        return 'tjba_pje';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->evidencias = [];
        $this->custo = 0;
        $this->buscas = 0;
        $this->inicio = microtime(true);
        $grau = match ($slug) {
            'tjba-pje/primeiro-grau' => 1, 'tjba-pje/segundo-grau' => 2, default => 0
        };
        if (! $grau || ! config('consultas.providers.tjba_pje.habilitado')) {
            return $this->resposta('fatal', 'Consulta PJe TJBA desabilitada ou grau inválido.');
        }
        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));
        if ($numero === '' && ! config('consultas.providers.tjba_pje.busca_partes_habilitada', false)) {
            return $this->resposta('fatal', 'O PJe TJBA está disponível por número.');
        }
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $nome = trim((string) ($params['nome_parte'] ?? ''));
        $oab = Oab::de((string) ($params['oab'] ?? ''));
        if ($numero !== '' && (strlen($numero) !== 20 || substr($numero, 13, 3) !== '805')) {
            return $this->resposta('fatal', 'Informe um número CNJ do TJBA.');
        }
        if ($numero === '' && $documento !== '' && ! preg_match('/^\d{11}(?:\d{3})?$/', $documento)) {
            return $this->resposta('fatal', 'Informe CPF ou CNPJ numérico.');
        }
        if ($numero === '' && $documento === '' && $oab === null
            && (mb_strlen($nome) > 100 || count(preg_split('/\s+/', $nome)) < 2)) {
            return $this->resposta('fatal', 'Informe número, CPF/CNPJ, OAB com UF ou nome completo.');
        }
        $desde = (string) ($params['autuacao_desde'] ?? '1900-01-01');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            return $this->resposta('fatal', 'Data inicial de autuação inválida.');
        }
        $this->base = $grau === 1 ? 'https://consultapublicapje.tjba.jus.br' : 'https://pje2g.tjba.jus.br';
        $this->appId = $grau === 1 ? '189956587' : '189939991';
        $this->cookies = new CookieJar;
        try {
            if ($numero !== '') {
                $tentativas = 3;
                $r = $this->pesquisarComRetentativa(['numero' => $this->mascara($numero)], null, null, $tentativas)
                    ?? throw new \RuntimeException('A origem não respondeu à pesquisa.');
                $lista = $r['lista'];
                if ($r['total'] !== 1 || count($lista) !== 1 || preg_replace('/\D/', '', $lista[0]['processo']) !== $numero) {
                    throw new \RuntimeException('Relação incompleta ou número não confirmado.');
                }
                $pendentes = [];
            } else {
                // O filtro OAB do PJe público volta vazio para OAB com processos (BA40895, 2026-10-05);
                // o nome do advogado funciona. A Militância (grátis) dá o nome e confirma a OAB.
                $confirmadosOab = null;
                if ($oab !== null && $documento === '') {
                    $militancia = app(TjbaMilitanciaCarteira::class)->consultar($oab->uf.$oab->numero, '01/01/1900', now('America/Sao_Paulo')->format('d/m/Y'));
                    if (($militancia['nome'] ?? '') === '') {
                        return $this->resposta('nao_encontrado', 'A OAB não tem atuação registrada no TJBA (certidão de militância).', [], true);
                    }
                    $confirmadosOab = array_flip(array_column($militancia['processos'], 'processo'));
                    $filtro = ['advogado' => $militancia['nome']];
                } else {
                    $filtro = $documento !== '' ? ['documento' => Documento::formatar($documento)] : ['nome' => $nome];
                }
                $orcamento = max(1, (int) config('consultas.providers.tjba_pje.max_buscas_particao', 25));
                $pendentes = [];
                $lista = $this->particionar($filtro, new \DateTimeImmutable($desde), new \DateTimeImmutable(now('America/Sao_Paulo')->toDateString()), $orcamento, $pendentes);
            }
            $lista = array_values(array_column($lista, null, 'processo'));
            if ($lista === [] && $pendentes !== []) {
                throw new \RuntimeException('A origem não respondeu a nenhuma fatia da pesquisa.');
            }
            $homonimos = 0;
            if (isset($confirmadosOab)) {
                [$lista, $homonimos] = $this->conferirOabNaFicha($lista, $confirmadosOab, $oab);
            }
            $teto = ($params['somente_relacao'] ?? false) ? 0 : (int) config('consultas.providers.tjba_pje.max_fichas', 3);
            foreach ($lista as $i => &$p) {
                $cnj = preg_replace('/\D/', '', $p['processo']);
                $p['grau'] = $grau;
                $p['sistema_origem'] = 'PJE'.$grau.'G';
                $p['identidade_confirmada'] = $numero !== '' || $documento !== ''
                    || (isset($confirmadosOab) && (isset($confirmadosOab[$cnj]) || ($p['oab_na_ficha'] ?? false)));
                $p['busca_nominal'] = ! $p['identidade_confirmada'];
                if ($i < $teto || $numero !== '') {
                    $p = array_merge($p, $this->ficha($p['url'], $p['processo']));
                }
            }
            unset($p);
            $total = count($lista);

            return $this->resposta($total ? 'sucesso' : 'nao_encontrado', null, ['data' => [[
                'processos' => $lista, 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => $total,
                'relacao_truncada' => $pendentes !== [], 'periodos_pendentes' => $pendentes,
                'buscas_realizadas' => $this->buscas, 'homonimos_descartados' => $homonimos,
                'fichas_truncadas' => count(array_filter($lista, fn ($p) => $p['movimentacoes_nao_servidas'] ?? true)),
            ]]], true);
        } catch (\Throwable $e) {
            // Mensagem deliberadamente genérica: exceções HTTP podem incluir tokens da sessão.
            $motivo = get_class($e) === \RuntimeException::class ? ' '.$e->getMessage() : '';

            return $this->resposta('retry', 'O PJe TJBA não confirmou uma pesquisa completa.'.$motivo.' Tente novamente.');
        }
    }

    /**
     * A busca pública mostra no máximo 50 (30 por página) e a página 2 perde o filtro. Abaixo de
     * 50 o total é exato, então o período de autuação é dividido até cada fatia caber na 1ª
     * página; a soma das fatias precisa fechar o total exato do pai. Dia único acima de 30,
     * orçamento ou tempo esgotados, ou três falhas na mesma fatia viram período pendente — nunca
     * ausência.
     *
     * Em largura, por nível: os captchas do nível são pedidos juntos (`resolverVarios`), então o
     * tempo cresce com a PROFUNDIDADE da árvore, não com o número de buscas. Sequencial, uma OAB
     * com ~230 processos estourou o tempo do job em 17 buscas (2026-10-05).
     */
    private function particionar(array $filtro, \DateTimeImmutable $de, \DateTimeImmutable $ate, int &$orcamento, array &$pendentes): array
    {
        $nos = [['de' => $de, 'ate' => $ate, 'tentativas' => 0, 'r' => null, 'filhos' => [], 'estado' => 'aberto']];
        $fila = [0];
        $paralelo = max(1, (int) config('consultas.providers.tjba_pje.buscas_paralelas', 8));
        while ($fila !== [] && $orcamento > 0 && ! $this->tempoEsgotado()) {
            $lote = array_splice($fila, 0, min($paralelo, $orcamento));
            $orcamento -= count($lote);
            $solucoes = app(TencentCaptcha::class)->resolverVarios($this->appId, $this->base.'/pje/ConsultaPublica/listView.seam', count($lote));
            // O solver cobra o que resolveu, mesmo que a busca falhe depois.
            $this->custo += count(array_filter($solucoes)) * (float) config('consultas.providers.tjba_pje.custo_captcha', 0.04);
            foreach ($lote as $k => $id) {
                try {
                    if (($solucoes[$k] ?? null) === null) {
                        throw new \RuntimeException('Captcha do PJe não resolvido.');
                    }
                    $this->cookies = new CookieJar;
                    $r = $this->pesquisar($filtro, $nos[$id]['de'], $nos[$id]['ate'], $solucoes[$k]);
                } catch (\Throwable) {
                    // Sessão derrubada e 502 são passageiros (medido): volta à fila do próximo nível.
                    if (++$nos[$id]['tentativas'] >= 3) {
                        $nos[$id]['estado'] = 'pendente';
                    } else {
                        $fila[] = $id;
                    }

                    continue;
                }
                $nos[$id]['r'] = $r;
                $exato = ! $r['limitada'] && $r['total'] < 50;
                if ($exato && $r['total'] <= 30 && count($r['lista']) === $r['total']) {
                    $nos[$id]['estado'] = 'folha';
                } elseif ($nos[$id]['de'] == $nos[$id]['ate']) {
                    $nos[$id]['estado'] = 'pendente';
                } else {
                    $inicio = $nos[$id]['de'];
                    $meio = $inicio->modify('+'.intdiv((int) $inicio->diff($nos[$id]['ate'])->days, 2).' days');
                    // Mais recente primeiro: se o orçamento acabar, fica pendente o acervo antigo.
                    foreach ([[$meio->modify('+1 day'), $nos[$id]['ate']], [$inicio, $meio]] as [$a, $b]) {
                        $nos[] = ['de' => $a, 'ate' => $b, 'tentativas' => 0, 'r' => null, 'filhos' => [], 'estado' => 'aberto'];
                        $nos[$id]['filhos'][] = array_key_last($nos);
                        $fila[] = array_key_last($nos);
                    }
                    $nos[$id]['estado'] = 'dividido';
                }
            }
        }

        return $this->coletar($nos, 0, $pendentes)[0];
    }

    /** Junta a árvore: [lista, tem pendência]. Pai exato sem pendência precisa fechar a soma. */
    private function coletar(array $nos, int $id, array &$pendentes): array
    {
        $no = $nos[$id];
        if ($no['estado'] === 'folha') {
            return [$no['r']['lista'], false];
        }
        if ($no['estado'] !== 'dividido') {
            $pendentes[] = [$no['de']->format('Y-m-d'), $no['ate']->format('Y-m-d')];

            // A 1ª página de uma fatia pendente (os mais antigos dela) continua sendo processo real.
            return [$no['r']['lista'] ?? [], true];
        }
        $lista = [];
        $pendente = false;
        foreach ($no['filhos'] as $filho) {
            [$l, $p] = $this->coletar($nos, $filho, $pendentes);
            $lista = array_merge($lista, $l);
            $pendente = $pendente || $p;
        }
        if ($pendente) {
            return [array_merge($no['r']['lista'], $lista), true];
        }
        if (! $no['r']['limitada'] && $no['r']['total'] < 50
            && count(array_unique(array_column($lista, 'processo'))) !== $no['r']['total']) {
            throw new \RuntimeException('As fatias de data não fecharam o total da origem.');
        }

        return [$lista, false];
    }

    /**
     * Busca por OAB sai pelo nome do advogado, que traz homônimos. A ficha pública (sem captcha)
     * lista "NOME - OAB UF000000 (ADVOGADO)": com a OAB, confirma; sem ela, é outro advogado e sai
     * da lista. Ficha não lida (tempo/limite/erro) mantém o processo como candidato.
     */
    private function conferirOabNaFicha(array $lista, array $confirmados, Oab $oab): array
    {
        $limite = (int) config('consultas.providers.tjba_pje.max_conferencias_ficha', 300);
        $padrao = '/OAB\s*'.preg_quote($oab->uf, '/').'\s*0*'.preg_quote($oab->numero, '/').'(?![0-9])/i';
        $conferir = [];
        foreach ($lista as $i => $p) {
            if (! isset($confirmados[preg_replace('/\D/', '', $p['processo'])]) && count($conferir) < $limite) {
                $conferir[] = $i;
            }
        }
        $descartar = [];
        // Ficha abre sem captcha; 5 por vez para não martelar a origem.
        foreach (array_chunk($conferir, 5) as $grupo) {
            if ($this->tempoEsgotado()) {
                break;
            }
            $respostas = Http::pool(fn ($pool) => array_map(
                fn ($i) => $pool->as((string) $i)->connectTimeout(10)->timeout(30)->get($lista[$i]['url']), $grupo));
            foreach ($grupo as $i) {
                $r = $respostas[(string) $i] ?? null;
                if (! $r instanceof \Illuminate\Http\Client\Response || ! $r->successful()
                    || ! str_contains($r->body(), $lista[$i]['processo'])) {
                    continue; // não lida: segue candidata
                }
                if (preg_match($padrao, html_entity_decode(strip_tags($r->body())))) {
                    $lista[$i]['oab_na_ficha'] = true;
                } else {
                    $descartar[$i] = true;
                }
            }
        }

        return [array_values(array_diff_key($lista, $descartar)), count($descartar)];
    }

    private function tempoEsgotado(): bool
    {
        return microtime(true) - $this->inicio > (int) config('consultas.providers.tjba_pje.tempo_max_s', 700);
    }

    /**
     * A origem derruba a sessão (AJAX redirect para o login) e devolve 502 de vez em quando —
     * medido em 2026-10-05 numa partição real. Cada tentativa gasta o orçamento de captchas.
     * Orçamento esgotado ou três falhas devolvem `null`: a fatia fica pendente, nunca ausente.
     */
    private function pesquisarComRetentativa(array $filtro, ?\DateTimeImmutable $de, ?\DateTimeImmutable $ate, int &$orcamento): ?array
    {
        for ($tentativa = 1; ; $tentativa++) {
            if ($orcamento <= 0) {
                return null;
            }
            $orcamento--;
            try {
                return $this->pesquisar($filtro, $de, $ate);
            } catch (\Throwable $e) {
                if ($tentativa >= 3) {
                    return null;
                }
                $this->cookies = new CookieJar;
                usleep(1000 * $tentativa * (int) config('consultas.providers.tjba_pje.pausa_retentativa_ms', 5000));
            }
        }
    }

    /** Uma pesquisa = sessão nova de formulário + um captcha (o ticket Tencent é de uso único). */
    private function pesquisar(array $filtro, ?\DateTimeImmutable $de = null, ?\DateTimeImmutable $ate = null, ?array $solucao = null): array
    {
        $url = $this->base.'/pje/ConsultaPublica/listView.seam';
        $html = $this->request($url, null, false);
        $x = $this->dom($html);
        $form = $x->query('//form[@id="fPP"]')->item(0);
        if (! $form instanceof DOMElement || ! preg_match('/executarPesquisa=function\(\).*?similarityGroupingId\x27:\x27([^\x27]+)/s', $html, $m)) {
            throw new \RuntimeException('Formulário PJe não reconhecido.');
        }
        if (! str_contains($html, "TencentCaptcha('".$this->appId."'")) {
            throw new \RuntimeException('Captcha do PJe mudou de contrato.');
        }
        $fields = $this->campos($x, $form);
        $urlPesquisa = $this->base.$form->getAttribute('action');
        $campo = ['numero' => 'fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso',
            'documento' => 'fPP:dpDec:documentoParte', 'nome' => 'fPP:dnp:nomeParte', 'advogado' => 'fPP:j_id182:nomeAdv'];
        foreach ($filtro as $chave => $valor) {
            $fields[$campo[$chave]] = $valor;
        }
        foreach (['Inicio' => $de, 'Fim' => $ate] as $lado => $data) {
            if ($data !== null) {
                $fields["fPP:dataAutuacaoDecoration:dataAutuacao{$lado}InputDate"] = $data->format('d/m/Y');
                $fields["fPP:dataAutuacaoDecoration:dataAutuacao{$lado}InputCurrentDate"] = $data->format('m/Y');
            }
        }
        if ($solucao === null) {
            $solucao = app(TencentCaptcha::class)->resolver($this->appId, $url)
                ?? throw new \RuntimeException('Captcha do PJe não resolvido.');
            $this->custo += (float) config('consultas.providers.tjba_pje.custo_captcha', 0.04);
        }
        $this->buscas++;
        $fields += ['AJAXREQUEST' => '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', $m[1] => $m[1]];
        $fields['fPP:tencentCaptchaTicket'] = $solucao['ticket'];
        $fields['fPP:tencentCaptchaRandStr'] = $solucao['randstr'];
        $html = $this->request($urlPesquisa, $fields);
        if (str_contains($html, 'content="redirect"')) {
            throw new \RuntimeException('A origem encerrou a sessão da pesquisa.');
        }
        $x = $this->dom($html);
        $text = $this->texto($x->query('//body')->item(0));
        if (preg_match('/captcha|verifica[cç][aã]o.*incorreta/i', $this->mensagens($x))) {
            throw new \RuntimeException('O TJBA recusou o captcha.');
        }
        if (! $x->query('//table[@id="fPP:processosTable"]')->item(0)) {
            throw new \RuntimeException('Tabela de processos ausente.');
        }
        $lista = $this->relacao($x);
        // O nó do rótulo, não o texto corrido: colado nele, o CNJ da última linha viraria "total".
        $rotulo = $x->query('//text()[contains(.,"resultados encontrados")]')->item(0)?->nodeValue;
        if ($rotulo !== null && preg_match('/([\d.]+)\s+resultados encontrados/u', $rotulo, $c)) {
            $total = (int) str_replace('.', '', $c[1]);
        } elseif ($rotulo !== null && $lista === []) {
            // Pesquisa aceita sem nenhum processo: a origem escreve o rótulo sem número. Medido em
            // 2026-10-05: fatias assim somaram zero dentro de um pai de total exato.
            $total = 0;
        } else {
            throw new \RuntimeException('O PJe não confirmou o resultado da pesquisa.');
        }
        if ($total > 50) {
            throw new \RuntimeException('O PJe devolveu relação sem confirmar o filtro.');
        }

        return ['total' => $total, 'limitada' => str_contains($text, 'somente os 50 primeiros'), 'lista' => $lista];
    }

    private function relacao(DOMXPath $x): array
    {
        $lista = [];
        foreach ($x->query('//table[@id="fPP:processosTable"]/tbody/tr') as $row) {
            $text = $this->texto($row);
            if (! preg_match('/\d{7}-\d{2}\.\d{4}\.8\.05\.\d{4}/', $text, $m)) {
                throw new \RuntimeException('Registro sem CNJ.');
            }
            $link = $x->query('.//*[@onclick]', $row)->item(0);
            if (! $link || ! preg_match('~/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView\.seam\?ca=[a-f0-9]+~', $link->getAttribute('onclick'), $u)) {
                throw new \RuntimeException('Ficha não reconhecida.');
            }
            $lista[] = ['processo' => $m[0], 'url' => $this->base.$u[0],
                'partes' => '', 'ultimas_movimentacoes' => [], 'movimentacoes_nao_servidas' => true];
        }

        return $lista;
    }

    private function ficha(string $url, string $numero): array
    {
        $html = $this->request($url);
        $x = $this->dom($html);
        if (! str_contains($this->texto($x->query('//body')->item(0)), $numero)) {
            throw new \RuntimeException('Ficha não confirmou o número.');
        }
        $p = [];
        foreach (['Número Processo' => 'processo', 'Data da Distribuição' => 'distribuicao',
            'Classe Judicial' => 'classe', 'Assunto' => 'assunto', 'Jurisdição' => 'foro', 'Órgão Julgador' => 'vara'] as $label => $key) {
            $node = $x->query('//div[contains(@class,"propertyView")][div[contains(@class,"name")][normalize-space(.)="'.$label.'"]]/div[contains(@class,"value")]')->item(0);
            if ($node) {
                $p[$key] = $this->texto($node);
            }
        }
        $orgao = $x->query('//b[normalize-space(.)="Órgão Julgador"]')->item(0);
        if ($orgao) {
            $valor = '';
            for ($n = $orgao->nextSibling; $n; $n = $n->nextSibling) {
                if ($n instanceof DOMElement && $n->tagName === 'div') {
                    break;
                }
                $valor .= $n->textContent;
            }
            $p['vara'] = trim(preg_replace('/\s+/u', ' ', $valor));
        }
        $movs = $this->colecao($html, 'processoEvento', true);
        $partes = [];
        foreach (['processoPartesPoloAtivoResumidoList', 'processoPartesPoloPassivoResumidoList'] as $table) {
            $partes = array_merge($partes, $this->colecao($html, $table, false));
        }
        $p['partes'] = implode('; ', $partes);
        $p['ultimas_movimentacoes'] = $movs;
        $p['total_movimentacoes'] = count($movs);
        $p['movimentacoes_nao_servidas'] = false;

        return $p;
    }

    private function colecao(string $html, string $sufixo, bool $movimentos): array
    {
        $x = $this->dom($html);
        $table = $x->query('//table[contains(@id, ":'.$sufixo.'") and contains(@class,"rich-table")]')->item(0);
        if (! $table instanceof DOMElement) {
            throw new \RuntimeException('Coleção da ficha ausente.');
        }
        $id = $table->getAttribute('id');
        $contagem = $this->texto($table).' '.$this->texto($x->query('./following-sibling::span[1]', $table)->item(0));
        preg_match('/(\d+)\s+resultados encontrados/', $contagem, $m);
        if (! isset($m[1])) {
            throw new \RuntimeException('Total da coleção ausente.');
        }
        $total = (int) $m[1];
        if ($total > 100000) {
            throw new \RuntimeException('Ficha excedeu o limite de leitura.');
        }
        $out = [];
        $assinaturas = [];
        for ($pagina = 1; $pagina <= min(10000, max(1, $total)); $pagina++) {
            $n = $x->query('//table[@id="'.$id.'"]')->item(0);
            if (! $n) {
                throw new \RuntimeException('Página da coleção ausente.');
            }
            $contagemPagina = $this->texto($n).' '.$this->texto($x->query('./following-sibling::span[1]', $n)->item(0));
            if (! preg_match('/(\d+)\s+resultados encontrados/', $contagemPagina, $contagemAtual)
                || (int) $contagemAtual[1] !== $total) {
                throw new \RuntimeException('O total da ficha mudou durante a leitura.');
            }
            $assinatura = hash('sha256', $this->texto($n));
            if (isset($assinaturas[$assinatura])) {
                throw new \RuntimeException('A paginação repetiu a mesma página.');
            }
            $assinaturas[$assinatura] = true;
            foreach ($x->query('//table[@id="'.$id.'"]/tbody/tr') as $row) {
                $cell = $x->query('./td[1]', $row)->item(0);
                $text = $this->texto($cell);
                if ($movimentos) {
                    if (! preg_match('/^(\d{2}\/\d{2}\/\d{4}(?: \d{2}:\d{2}:\d{2})?)\s*-\s*(.+)$/s', $text, $m)) {
                        throw new \RuntimeException('Movimentação não reconhecida.');
                    }
                    $out[] = ['data' => $m[1], 'movimento' => $m[2]];
                } else {
                    $out[] = $text;
                }
            }
            if (count($out) >= $total) {
                if (count($out) !== $total) {
                    throw new \RuntimeException('Contagem da ficha divergente.');
                }

                return $out;
            }
            $html = $this->paginar($html, $id, $pagina + 1);
            $x = $this->dom($html);
        }
        throw new \RuntimeException('Paginação da ficha não concluída.');
    }

    private function paginar(string $html, string $table, int $pagina): string
    {
        $x = $this->dom($html);
        $sliderForm = $x->query('//table[@id="'.$table.'"]/following-sibling::div[1]//form[.//input[contains(@class,"rich-inslider-field")]]')->item(0);
        if ($sliderForm instanceof DOMElement) {
            $script = str_replace("\\'", "'", $this->textoScript($x, $sliderForm));
            if (! preg_match("/similarityGroupingId':'([^']+)'/", $script, $action)
                || ! preg_match("/actionUrl':'([^']+)'/", $script, $url)) {
                throw new \RuntimeException('Slider da ficha não reconhecido.');
            }
            $fields = $this->campos($x, $sliderForm);
            $input = $x->query('.//input[contains(@class,"rich-inslider-field")]', $sliderForm)->item(0);
            $fields[$input->getAttribute('name')] = $pagina;
            preg_match("/containerId':'([^']+)'/", $script, $container);
            $fields += ['AJAXREQUEST' => $container[1] ?? '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', $action[1] => $action[1]];

            return $this->request($this->base.$url[1], $fields);
        }
        if (! preg_match("/new Richfaces\\.Datascroller\\('(".preg_quote($table, '/')."[^']*)', function\\(event\\)\\{A4J\\.AJAX\\.Submit\\('([^']+)'[^;]+/s", $html, $m)) {
            throw new \RuntimeException('Controle de paginação ausente.');
        }
        $form = $x->query('//form[@id="'.$m[2].'"]')->item(0);
        // Respostas AJAX não repetem o formulário; ViewState e identidade são suficientes no scroller.
        $fields = $form instanceof DOMElement ? $this->campos($x, $form) : [$m[2] => $m[2]];
        $state = $x->query('//input[@name="javax.faces.ViewState"]')->item(0);
        if (! $state) {
            throw new \RuntimeException('ViewState ausente.');
        }
        $fields['javax.faces.ViewState'] = $state->getAttribute('value');
        $fields += ['AJAXREQUEST' => '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', 'ajaxSingle' => $m[1], $m[1] => $pagina];
        // Só a ficha pagina aqui: a relação da pesquisa perde o filtro na página 2 e é coberta pela
        // partição por data em `particionar()`.
        $next = $this->request($this->base.'/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam', $fields);
        if (preg_match('/captcha/i', $this->mensagens($this->dom($next)))) {
            throw new \RuntimeException('O TJBA recusou a paginação da ficha.');
        }

        return $next;
    }

    private function textoScript(DOMXPath $x, DOMElement $form): string
    {
        $s = '';
        foreach ($x->query('.//script', $form) as $script) {
            $s .= $script->textContent;
        }

        return $s;
    }

    private function campos(DOMXPath $x, DOMElement $form): array
    {
        $out = [];
        foreach ($x->query('.//input[@name and not(@type="button") and not(@type="submit")]', $form) as $input) {
            $out[$input->getAttribute('name')] = $input->getAttribute('value') ?: ($input->getAttribute('type') === 'radio' ? 'on' : '');
        }
        foreach ($x->query('.//select[@name]', $form) as $select) {
            $o = $x->query('./option[@selected]', $select)->item(0) ?? $x->query('./option', $select)->item(0);
            $out[$select->getAttribute('name')] = $o?->getAttribute('value') ?? '';
        }

        return $out;
    }

    private function request(string $url, ?array $params = null, bool $evidencia = true): string
    {
        $http = Http::withOptions(['cookies' => $this->cookies])->connectTimeout(10)->timeout(90);
        $r = $params === null ? $http->get($url) : $http->asForm()->post($url, $params);
        if (! $r->successful() || strlen($r->body()) > 5000000) {
            throw new \RuntimeException('Origem indisponível (HTTP '.$r->status().').');
        }
        $html = mb_check_encoding($r->body(), 'UTF-8') ? $r->body() : mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1');
        if ($evidencia) {
            $this->evidencias[] = ['titulo' => 'TJBA — PJe', 'url' => $url, 'metodo' => $params === null ? 'GET' : 'POST',
                'params' => [], 'http' => $r->status(), 'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body()), 'html' => $html];
        }

        return $html;
    }

    private function dom(string $html): DOMXPath
    {
        $d = new DOMDocument;
        @$d->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($d);
    }

    private function texto(?\DOMNode $node): string
    {
        if (! $node) {
            return '';
        }
        $clone = $node->cloneNode(true);
        $x = new DOMXPath($clone->ownerDocument);
        foreach ($x->query('.//script|.//style', $clone) as $script) {
            $script->parentNode->removeChild($script);
        }

        return trim(preg_replace('/\s+/u', ' ', $clone->textContent));
    }

    private function mensagens(DOMXPath $x): string
    {
        $texts = [];
        foreach ($x->query('//*[contains(@class,"rich-messages")]') as $n) {
            $texts[] = $this->texto($n);
        }

        return implode(' ', $texts);
    }

    private function mascara(string $n): string
    {
        return substr($n, 0, 7).'-'.substr($n, 7, 2).'.'.substr($n, 9, 4).'.8.05.'.substr($n, 16);
    }

    private function resposta(string $status, ?string $mensagem, array $raw = [], bool $confirmado = false): RespostaProvider
    {
        return new RespostaProvider($status, 200, $raw, $mensagem, false, $this->custo, $this->evidencias, $confirmado ? true : null);
    }
}
