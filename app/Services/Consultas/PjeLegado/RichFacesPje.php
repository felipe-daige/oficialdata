<?php

namespace App\Services\Consultas\PjeLegado;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Núcleo da consulta pública do PJe 1.x (Seam/RichFaces 3.3.3): sessão HTTP, formulário `fPP`,
 * relação da busca e ficha com paginação RichFaces de partes e movimentos. Sem política — captcha,
 * teto, partição e cobrança ficam em cada provider (TJBA, TRF1).
 *
 * Contratos: docs/provedores/tjba/sistemas.md e docs/provedores/trf1/pje-consulta-publica.md.
 */
final class RichFacesPje
{
    /**
     * @param  string  $contexto  prefixo das rotas do portal: `/pje` (TJBA) ou `/consultapublica` (TRF1)
     * @param  (\Closure(array<string, mixed>): void)|null  $registrar  recebe cada página da origem (evidência)
     * @param  array<string, mixed>  $opcoesHttp  opções Guzzle extras (`proxy`, `force_ip_resolve`)
     * @param  array<string, string>  $cabecalhos
     * @param  int  $tentativasTransporte  tentativas por requisição quando a CONEXÃO cai (nunca por status
     *                                     HTTP). O TJCE derruba o TLS no meio da paginação da ficha
     *                                     (2026-10-23); repetir a página é mais barato que reler a ficha.
     * @param  \Closure|null  $transporte  `fn (string $url, ?array $params): ?array{http, corpo}` — quem leva a
     *                                     requisição quando não é o HTTP direto: a ponte do navegador honesto
     *                                     do TRF3, cujo Akamai segura o TLS de clientes não navegadores
     *                                     (15/11/2026). Resposta nula = "o transporte não trouxe a página".
     */
    public function __construct(
        private string $base,
        private string $contexto,
        private CookieJar $cookies,
        private string $titulo,
        private ?\Closure $registrar = null,
        private array $opcoesHttp = [],
        private array $cabecalhos = [],
        private int $timeout = 90,
        private int $tentativasTransporte = 1,
        private int $pausaTransporteMs = 0,
        private int $pausaEntreRequisicoesMs = 0,
        private ?\Closure $transporte = null,
    ) {}

    /**
     * Espaça as requisições do portal que corta o TLS em rajada (TJCE, 2026-10-24: ~8 seguidas da
     * ficha do 1º grau e o 2º grau já caía). Vale entre instâncias também: a ficha e o outro grau
     * usam núcleos novos, então o relógio é compartilhado por portal.
     */
    private function espacar(): void
    {
        if ($this->pausaEntreRequisicoesMs <= 0) {
            return;
        }
        $ultima = self::$ultimaPorPortal[$this->base] ?? null;
        if ($ultima !== null) {
            $faltam = $this->pausaEntreRequisicoesMs * 1_000_000 - (hrtime(true) - $ultima);
            if ($faltam > 0) {
                usleep(intdiv($faltam, 1000));
            }
        }
        self::$ultimaPorPortal[$this->base] = hrtime(true);
    }

    /** @var array<string, int> */
    private static array $ultimaPorPortal = [];

    public function urlConsulta(): string
    {
        return $this->base.$this->contexto.'/ConsultaPublica/listView.seam';
    }

    /**
     * Página da busca: campos do `fPP` como a página os traz (conjunto montado à mão volta zero no
     * TRF1) e o endereço do POST. O `action` do formulário chega decodificado pelo DOM; no JS do
     * A4J o mesmo endereço vem com `\x2D`.
     *
     * @return array{html: string, x: DOMXPath, campos: array<string, string>, acao: string, botao: string}
     */
    public function formulario(): array
    {
        $html = $this->request($this->urlConsulta(), null, false);
        $x = self::dom($html);
        $form = $x->query('//form[@id="fPP"]')->item(0);
        if (! $form instanceof DOMElement || ! preg_match('/executarPesquisa=function\(\).*?similarityGroupingId\x27:\x27([^\x27]+)/s', $html, $m)) {
            throw new \RuntimeException('Formulário PJe não reconhecido.');
        }

        return ['html' => $html, 'x' => $x, 'campos' => self::campos($x, $form),
            'acao' => $this->base.$form->getAttribute('action'), 'botao' => $m[1]];
    }

    /**
     * Linhas de `fPP:processosTable`. `$extra` lê da linha o que o portal publica além do número
     * (o TRF1 traz classe, partes e última movimentação; o TJBA não usa).
     *
     * @param  (\Closure(DOMElement, DOMXPath): array<string, mixed>)|null  $extra
     * @return list<array<string, mixed>>
     */
    public function relacao(DOMXPath $x, string $padraoCnj, ?\Closure $extra = null): array
    {
        $ficha = '~'.preg_quote($this->contexto, '~').'/ConsultaPublica/DetalheProcessoConsultaPublica/listView\.seam\?ca=[a-f0-9]+~';
        $lista = [];
        foreach ($x->query('//table[@id="fPP:processosTable"]/tbody/tr') as $row) {
            if (! preg_match($padraoCnj, self::texto($row), $m)) {
                throw new \RuntimeException('Registro sem CNJ.');
            }
            $link = $x->query('.//*[@onclick]', $row)->item(0);
            if (! $link instanceof DOMElement || ! preg_match($ficha, $link->getAttribute('onclick'), $u)) {
                throw new \RuntimeException('Ficha não reconhecida.');
            }
            $item = ['processo' => $m[0], 'url' => $this->base.$u[0],
                'partes' => '', 'ultimas_movimentacoes' => [], 'movimentacoes_nao_servidas' => true];
            $lista[] = $extra === null ? $item : array_merge($item, $extra($row, $x));
        }

        return $lista;
    }

    /** Total que a origem declara; rótulo sem número com a tabela vazia é zero. */
    public static function totalDeclarado(DOMXPath $x, array $lista): int
    {
        // O nó do rótulo, não o texto corrido: colado nele, o CNJ da última linha viraria "total".
        $rotulo = $x->query('//text()[contains(.,"resultados encontrados")]')->item(0)?->nodeValue;
        if ($rotulo !== null && preg_match('/([\d.]+)\s+resultados encontrados/u', $rotulo, $c)) {
            return (int) str_replace('.', '', $c[1]);
        }
        if ($rotulo !== null && $lista === []) {
            // Pesquisa aceita sem nenhum processo: a origem escreve o rótulo sem número. Medido em
            // 2026-10-05 (TJBA): fatias assim somaram zero dentro de um pai de total exato.
            return 0;
        }
        throw new \RuntimeException('O PJe não confirmou o resultado da pesquisa.');
    }

    /**
     * Ficha pública (`ca=`): cabeçalho, as coleções de partes pedidas e as movimentações, paginadas
     * até o total que a origem declara. `$opcionais` são coleções que nem toda ficha traz.
     *
     * @param  list<string>  $partes  sufixos dos ids das tabelas de partes
     * @param  list<string>  $opcionais
     * @return array<string, mixed>
     */
    public function ficha(string $url, string $numero, array $partes, array $opcionais = []): array
    {
        $html = $this->request($url);
        $x = self::dom($html);
        if (! str_contains(self::texto($x->query('//body')->item(0)), $numero)) {
            throw new \RuntimeException('Ficha não confirmou o número.');
        }
        $p = [];
        foreach (['Número Processo' => 'processo', 'Data da Distribuição' => 'distribuicao',
            'Classe Judicial' => 'classe', 'Assunto' => 'assunto', 'Jurisdição' => 'foro', 'Órgão Julgador' => 'vara'] as $label => $key) {
            $node = $x->query('//div[contains(@class,"propertyView")][div[contains(@class,"name")][normalize-space(.)="'.$label.'"]]/div[contains(@class,"value")]')->item(0);
            if ($node) {
                $p[$key] = self::texto($node);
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
        $colecoes = [];
        foreach ($partes as $sufixo) {
            $colecoes[$sufixo] = $this->colecao($html, $sufixo, false);
        }
        foreach ($opcionais as $sufixo) {
            if ($x->query('//table[contains(@id, ":'.$sufixo.'") and contains(@class,"rich-table")]')->item(0)) {
                $colecoes[$sufixo] = $this->colecao($html, $sufixo, false);
            }
        }
        $p['partes_colecoes'] = $colecoes;
        $p['ultimas_movimentacoes'] = $movs;
        $p['total_movimentacoes'] = count($movs);
        $p['movimentacoes_nao_servidas'] = false;

        return $p;
    }

    public function colecao(string $html, string $sufixo, bool $movimentos): array
    {
        $x = self::dom($html);
        $table = $x->query('//table[contains(@id, ":'.$sufixo.'") and contains(@class,"rich-table")]')->item(0);
        if (! $table instanceof DOMElement) {
            throw new \RuntimeException('Coleção da ficha ausente.');
        }
        $id = $table->getAttribute('id');
        $contagem = self::texto($table).' '.self::texto($x->query('./following-sibling::span[1]', $table)->item(0));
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
            $contagemPagina = self::texto($n).' '.self::texto($x->query('./following-sibling::span[1]', $n)->item(0));
            // Página sem o total vale o da 1ª: o Datascroller do TRF1 re-renderiza só a tabela, sem o
            // <span> irmão (2026-10-16). Total presente e diferente continua sendo erro.
            if ($pagina > 1 && ! preg_match('/\d+\s+resultados encontrados/', $contagemPagina)) {
                $contagemPagina = $total.' resultados encontrados';
            }
            if (! preg_match('/(\d+)\s+resultados encontrados/', $contagemPagina, $contagemAtual)
                || (int) $contagemAtual[1] !== $total) {
                throw new \RuntimeException('O total da ficha mudou durante a leitura.');
            }
            $assinatura = hash('sha256', self::texto($n));
            if (isset($assinaturas[$assinatura])) {
                throw new \RuntimeException('A paginação repetiu a mesma página.');
            }
            $assinaturas[$assinatura] = true;
            foreach ($x->query('//table[@id="'.$id.'"]/tbody/tr') as $row) {
                $cell = $x->query('./td[1]', $row)->item(0);
                $text = self::texto($cell);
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
            $x = self::dom($html);
        }
        throw new \RuntimeException('Paginação da ficha não concluída.');
    }

    private function paginar(string $html, string $table, int $pagina): string
    {
        $x = self::dom($html);
        $sliderForm = $x->query('//table[@id="'.$table.'"]/following-sibling::div[1]//form[.//input[contains(@class,"rich-inslider-field")]]')->item(0);
        if ($sliderForm instanceof DOMElement) {
            $script = str_replace("\\'", "'", self::textoScript($x, $sliderForm));
            if (! preg_match("/similarityGroupingId':'([^']+)'/", $script, $action)
                || ! preg_match("/actionUrl':'([^']+)'/", $script, $url)) {
                throw new \RuntimeException('Slider da ficha não reconhecido.');
            }
            $fields = self::campos($x, $sliderForm);
            $input = $x->query('.//input[contains(@class,"rich-inslider-field")]', $sliderForm)->item(0);
            $fields[$input->getAttribute('name')] = $pagina;
            preg_match("/containerId':'([^']+)'/", $script, $container);
            $fields += ['AJAXREQUEST' => $container[1] ?? '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', $action[1] => $action[1]];

            // O TRF1 escreve `\\x2D` no jsessionid do slider; sem decodificar, a borda devolve 400.
            return $this->request($this->base.self::decodificarUrlJs($url[1]), $fields);
        }
        // O TRF1 embrulha o submit em `if (function(event){…}(event))`; o TJBA, não.
        if (! preg_match("/new Richfaces\\.Datascroller\\('(".preg_quote($table, '/')."[^']*)', function\\(event\\)\\{(?:if \\(function\\(event\\)\\{)?A4J\\.AJAX\\.Submit\\('([^']+)'[^;]+/s", $html, $m)) {
            throw new \RuntimeException('Controle de paginação ausente.');
        }
        $form = $x->query('//form[@id="'.$m[2].'"]')->item(0);
        // Respostas AJAX não repetem o formulário; ViewState e identidade são suficientes no scroller.
        $fields = $form instanceof DOMElement ? self::campos($x, $form) : [$m[2] => $m[2]];
        $state = $x->query('//input[@name="javax.faces.ViewState"]')->item(0);
        if (! $state) {
            throw new \RuntimeException('ViewState ausente.');
        }
        $fields['javax.faces.ViewState'] = $state->getAttribute('value');
        $fields += ['AJAXREQUEST' => '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', 'ajaxSingle' => $m[1], $m[1] => $pagina];
        // Só a ficha pagina aqui: a relação da busca não tem paginador útil (o TJBA perde o filtro na
        // página 2; o TRF1 não tem página 2) e é coberta pela partição por data em cada provider.
        $next = $this->request($this->base.$this->contexto.'/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam', $fields);
        if (preg_match('/captcha/i', self::mensagens(self::dom($next)))) {
            throw new \RuntimeException('A origem recusou a paginação da ficha.');
        }

        return $next;
    }

    /** `\x2D` (e `\\x2D`, dentro de string JS escapada) → `-`. */
    public static function decodificarUrlJs(string $url): string
    {
        return preg_replace_callback('/\\\\+x([0-9A-Fa-f]{2})/', fn ($m) => chr(hexdec($m[1])), $url);
    }

    /**
     * Queda de conexão vai ao log com o tempo da tentativa: perto do `timeout` é requisição presa até
     * o limite; poucos segundos é a origem derrubando o TLS. Sem isto, a leitura de 162,8 s do TJMG em
     * 27/10/2026 não dizia qual dos dois. Nunca a URL inteira: ela carrega `jsessionid` e o `ca` da ficha.
     */
    private function registrarQueda(string $url, string $metodo, int $tentativa, int $inicio, \Throwable $e): void
    {
        Log::warning('pje.transporte.queda', [
            'portal' => $this->titulo,
            'metodo' => $metodo,
            'caminho' => (string) preg_replace('/;jsessionid=.*$/', '', (string) parse_url($url, PHP_URL_PATH)),
            'tentativa' => $tentativa,
            'de' => max(1, $this->tentativasTransporte),
            'segundos' => round((hrtime(true) - $inicio) / 1e9, 1),
            'curl' => preg_match('/cURL error (\d+)/', $e->getMessage(), $m) ? (int) $m[1] : null,
        ]);
    }

    public function request(string $url, ?array $params = null, bool $evidencia = true): string
    {
        if ($this->transporte !== null) {
            return $this->viaTransporte($url, $params, $evidencia);
        }

        $http = Http::withOptions(['cookies' => $this->cookies] + $this->opcoesHttp)
            ->withHeaders($this->cabecalhos)->connectTimeout(10)->timeout($this->timeout);
        $this->espacar();
        for ($tentativa = 1; ; $tentativa++) {
            $inicio = hrtime(true);
            try {
                $r = $params === null ? $http->get($url) : $http->asForm()->post($url, $params);
                break;
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                $this->registrarQueda($url, $params === null ? 'GET' : 'POST', $tentativa, $inicio, $e);
                if ($tentativa >= max(1, $this->tentativasTransporte)) {
                    throw $e;
                }
                usleep(1000 * $tentativa * max(0, $this->pausaTransporteMs));
            }
        }
        if (! $r->successful() || strlen($r->body()) > 5000000) {
            throw new \RuntimeException('Origem indisponível (HTTP '.$r->status().').');
        }
        $html = mb_check_encoding($r->body(), 'UTF-8') ? $r->body() : mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1');
        if ($evidencia && $this->registrar !== null) {
            ($this->registrar)(['titulo' => $this->titulo, 'url' => $url, 'metodo' => $params === null ? 'GET' : 'POST',
                'params' => [], 'http' => $r->status(), 'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body()), 'html' => $html]);
        }

        return $html;
    }

    /** Mesmo contrato do HTTP direto: 2xx, até 5 MB, UTF-8 garantido e evidência da página. */
    private function viaTransporte(string $url, ?array $params, bool $evidencia): string
    {
        $this->espacar();
        $r = ($this->transporte)($url, $params);
        if ($r === null) {
            throw new \RuntimeException('O navegador não trouxe a página da origem.');
        }
        if ($r['http'] < 200 || $r['http'] > 299 || strlen($r['corpo']) > 5000000) {
            throw new \RuntimeException('Origem indisponível (HTTP '.$r['http'].').');
        }
        $html = mb_check_encoding($r['corpo'], 'UTF-8') ? $r['corpo'] : mb_convert_encoding($r['corpo'], 'UTF-8', 'ISO-8859-1');
        if ($evidencia && $this->registrar !== null) {
            ($this->registrar)(['titulo' => $this->titulo, 'url' => $url, 'metodo' => $params === null ? 'GET' : 'POST',
                'params' => [], 'http' => $r['http'], 'bytes' => strlen($r['corpo']), 'sha256' => hash('sha256', $r['corpo']), 'html' => $html]);
        }

        return $html;
    }

    public static function dom(string $html): DOMXPath
    {
        $d = new DOMDocument;
        @$d->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($d);
    }

    public static function texto(?DOMNode $node): string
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

    public static function mensagens(DOMXPath $x): string
    {
        $texts = [];
        foreach ($x->query('//*[contains(@class,"rich-messages")]') as $n) {
            $texts[] = self::texto($n);
        }

        return implode(' ', $texts);
    }

    /** O aviso de pesquisa vazia que o TRF3 dá (o TJCE devolve a tabela vazia calado), medido em 15/11/2026. */
    private const SEM_RESULTADO = '/^(Sua pesquisa não encontrou nenhum processo disponível\.\s*)+$/u';

    /**
     * A resposta é "nenhum processo", declarada pela origem: a ÚNICA mensagem é o aviso de pesquisa
     * vazia e a tabela veio sem linha. Qualquer outro texto continua falha — nunca vira nada consta.
     */
    public static function semResultadoDeclarado(DOMXPath $x): bool
    {
        $msg = trim(self::mensagens($x));
        $aviso = self::texto($x->query('//div[contains(@class,"alert-danger")]')->item(0));

        return $msg !== '' && preg_match(self::SEM_RESULTADO, $msg) === 1
            && ($aviso === '' || preg_match(self::SEM_RESULTADO, $aviso) === 1)
            && $x->query('//table[@id="fPP:processosTable"]//a[contains(@onclick,"DetalheProcessoConsultaPublica")]')->length === 0;
    }

    public static function campos(DOMXPath $x, DOMElement $form): array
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

    private static function textoScript(DOMXPath $x, DOMElement $form): string
    {
        $s = '';
        foreach ($x->query('.//script', $form) as $script) {
            $s .= $script->textContent;
        }

        return $s;
    }
}
