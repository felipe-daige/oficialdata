<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TencentCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use App\Support\Egresso\Saida;
use App\Support\Oab;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Consulta pública de processos ativos. Contrato: docs/provedores/tjba/sistemas.md. */
class TjbaProjudiProvider implements ConsultaProvider
{
    private const BASE = 'https://projudi.tjba.jus.br';

    private const PESQUISA = '/projudi/buscas/ProcessosParte';

    private CookieJar $cookies;

    private array $evidencias = [];

    private float $custo = 0;

    private int $documentosConsultados = 0;

    private float $inicio = 0;

    /**
     * 🔴 Saída residencial PEGAJOSA para a consulta inteira, e o captcha resolvido por ELA (16/11/2026).
     * Do datacenter, com o ticket resolvido pelo 2Captcha noutro IP, a origem passou a encerrar a
     * sessão no POST ("A sessão expirou", 716 bytes) — 30 de 30 na busca nacional de 11–12/11. Com a
     * sessão e o solver na mesma saída, o ticket passou e a pesquisa voltou (docs/provedores/tjba/smokes.md).
     */
    private ?Saida $saida = null;

    public function nome(): string
    {
        return 'tjba_projudi';
    }

    /**
     * 🔴 O teto de TEMPO, e por que ele não é zelo: a relação pública do Projudi pagina de 28 em 28
     * e o provider percorre TODAS as páginas. Medido em 07/11/2026, **2 de 2**: EMBASA
     * (`13504675000110`) devolveu 12.478 processos em 446 páginas em ~625 s, e o Bradesco
     * (`60746948000112`) 17.239 em 616 páginas em ~708 s. O job desta fonte dava 600 s
     * (`consultas.orcamento_job`), então o cliente que pedisse um desses alvos teria o captcha
     * PAGO, o job morto no meio e NADA entregue — `feedback_sem_emissao_cobra_quando_ha_resposta`
     * ao contrário. Aqui a consulta para sozinha, declara o recorte e entrega o que leu.
     */
    private function tempoEsgotado(): bool
    {
        return microtime(true) - $this->inicio > (int) config('consultas.providers.tjba_projudi.tempo_max_s', 700);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->evidencias = [];
        $this->custo = 0;
        $this->documentosConsultados = 0;
        $this->inicio = microtime(true);
        $this->cookies = new CookieJar;
        if ($slug !== 'tjba-projudi/primeiro-grau' || ! config('consultas.providers.tjba_projudi.habilitado')) {
            return $this->resposta('fatal', 'Projudi TJBA desabilitado ou grau não homologado.');
        }
        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $oab = Oab::de($params['oab'] ?? null);
        $nome = trim((string) ($params['nome_parte'] ?? ''));
        $nominal = $numero === '' && $documento === '' && $oab === null;
        if (($numero !== '' && (strlen($numero) !== 20 || substr($numero, 13, 3) !== '805'))
            || ($numero === '' && $documento !== '' && ! preg_match('/^\d{11}(?:\d{3})?$/', $documento))
            || ($nominal && (mb_strlen($nome) > 100 || count(preg_split('/\s+/', $nome)) < 2))) {
            return $this->resposta('fatal', 'Informe número CNJ do TJBA, CPF/CNPJ numérico, OAB com UF ou nome completo.');
        }
        $this->saida = Egresso::para('tjba_projudi_primeiro_grau', Str::random(10));
        if ($this->saida->recusa() || $this->saida->url() === null) {
            return $this->resposta('fatal', 'A consulta ao Projudi TJBA exige a saída residencial, que está desligada.');
        }
        try {
            if ($numero !== '' && empty($params['ficha_url']) && config('consultas.providers.tjba_projudi.localizar_ficha_api')) {
                $params['ficha_url'] = $this->localizarFicha($numero);
            }
            $this->request('/projudi/AcessoPublico');
            $formulario = $this->request(self::PESQUISA);
            // Endereço colhido na relação oficial: completação em fila sem novo captcha.
            if ($numero !== '' && ! empty($params['ficha_url'])) {
                if (! preg_match('~^https://projudi\.tjba\.jus\.br(/projudi/listagens/DadosProcesso\?numeroProcesso=\d+)$~', $params['ficha_url'], $url)) {
                    throw new RuntimeException('Endereço da ficha não pertence à consulta pública oficial.');
                }
                $p = $this->lerFicha($this->request($url[1]), $numero);

                return $this->resposta('sucesso', null, ['data' => [['processos' => [$p], 'total_encontrado' => 1,
                    'pagina_atual' => 1, 'paginas' => 1, 'fichas_truncadas' => 0]]], true);
            }
            $x = $this->dom($formulario);
            $form = $x->query('//form[@name="busca"]')->item(0);
            if (! $form instanceof DOMElement) {
                throw new RuntimeException('Formulário público não reconhecido.');
            }
            $fields = $this->campos($x, $form);
            // Apenas busca pública: nunca enviar formProcessos/AdicionaAdvogadoOuProcurador.
            $fields['numeroProcesso'] = $numero;
            $fields['cpfCnpj'] = $numero === '' ? $documento : '';
            $fields['nome'] = $nominal ? $nome : '';
            $fields['oab'] = $numero === '' && $documento === '' && $oab !== null ? $oab->numero : '';
            $fields['estadoOAB'] = $fields['oab'] !== '' ? $oab->uf : '';
            $fields['complementoOAB'] = '';
            $fields['codStatusProcesso'] = '0';
            $fields['segredo'] = '0';
            if (! $x->query('//*[@data-captcha-id="189907471"]')->length) {
                throw new RuntimeException('Captcha mudou de contrato.');
            }
            $this->custo = (float) config('consultas.providers.tjba_projudi.custo_captcha', 0.04);
            $solucao = app(TencentCaptcha::class)->resolver('189907471', self::BASE.self::PESQUISA, $this->saida->campos());
            if ($solucao === null) {
                throw new RuntimeException('Captcha não resolvido.');
            }
            $fields['token'] = json_encode($solucao, JSON_THROW_ON_ERROR);
            $html = $this->request(self::PESQUISA, $fields);
            if ($numero !== '' && $this->dom($html)->query('//table[starts-with(@id,"tabelaPartes")]')->length) {
                $lista = [$this->lerFicha($html, $numero)];
                $total = 1;
                $paginas = 1;
            } else {
                $lista = [];
                $total = null;
                $paginas = 1;
                for ($pagina = 1; $pagina <= $paginas; $pagina++) {
                    $relacao = $this->relacao($html);
                    if ($relacao['pagina'] !== $pagina || ($total !== null && ($relacao['total'] !== $total || $relacao['paginas'] !== $paginas))) {
                        throw new RuntimeException('Total ou paginação mudou durante a consulta.');
                    }
                    $total = $relacao['total'];
                    $paginas = $relacao['paginas'];
                    $criterios = $relacao['criterios'];
                    if (($criterios['Status do Processo'] ?? null) !== 'ATIVO' || ($criterios['Segredo de Justiça'] ?? null) !== 'NÃO'
                        || ($documento !== '' && preg_replace('/\D/', '', $criterios['CPF/CNPJ'] ?? '') !== $documento)
                        || ($numero === '' && $documento === '' && $oab !== null && (($criterios['Número da OAB'] ?? '') !== $oab->numero || ($criterios['Estado OAB'] ?? '') !== $oab->uf))
                        || ($nominal && ($criterios['Nomes-Chave'] ?? '') !== $nome)) {
                        throw new RuntimeException('Critérios públicos não confirmaram o alvo e o escopo.');
                    }
                    if ($paginas > 1000 || $total > 100000) {
                        throw new RuntimeException('Relação excedeu o limite operacional.');
                    }
                    foreach (['cpfCnpj', 'oab', 'estadoOAB', 'complementoOAB', ...($nominal ? ['nome'] : [])] as $campo) {
                        if ($total > 0 && ($relacao['campos'][$campo] ?? null) !== $fields[$campo]) {
                            throw new RuntimeException('A origem não preservou o filtro da pesquisa.');
                        }
                    }
                    foreach ($relacao['processos'] as $p) {
                        if (isset($lista[$p['processo']])) {
                            throw new RuntimeException('A origem repetiu um processo na paginação.');
                        }
                        $lista[$p['processo']] = $p;
                    }
                    if ($pagina < $paginas) {
                        // Para ANTES de pedir a próxima página: o que já está em mãos é entregue
                        // com o recorte declarado, em vez de o job morrer com o captcha pago.
                        if ($this->tempoEsgotado()) {
                            $truncada = true;
                            $paginasLidas = $pagina;
                            break;
                        }
                        $proxima = $relacao['campos'];
                        $proxima['pagina'] = (string) ($pagina + 1);
                        $proxima['coluna'] = 'Processo.NUMEROPROCESSO';
                        $proxima['ordem'] = 'ASC';
                        $html = $this->request(self::PESQUISA, $proxima);
                    }
                    $paginasLidas = $pagina;
                }
                $lista = array_values($lista);
                // Sem recorte a soma TEM de fechar o total da origem — é a guarda contra filtro
                // ignorado. Com recorte declarado, o esperado é justamente trazer MENOS.
                if (! ($truncada ?? false) && count($lista) !== $total) {
                    throw new RuntimeException('A relação não corresponde ao total da origem.');
                }
                if (($truncada ?? false) && count($lista) >= $total) {
                    throw new RuntimeException('Recorte declarado sem relação menor que o total da origem.');
                }
                if ($numero !== '' && $total > 0 && ($total !== 1 || preg_replace('/\D/', '', $lista[0]['processo']) !== $numero)) {
                    throw new RuntimeException('Número pesquisado não confirmado.');
                }
                $teto = ($params['somente_relacao'] ?? false) ? 0 : (int) config('consultas.providers.tjba_projudi.max_fichas', 3);
                foreach ($lista as $i => &$p) {
                    if ($numero !== '' || $i < $teto) {
                        $p = array_merge($p, $this->lerFicha($this->request('/projudi/listagens/DadosProcesso?numeroProcesso='.$p['codigo']), preg_replace('/\D/', '', $p['processo'])));
                    }
                }
                unset($p);
            }
            foreach ($lista as &$p) {
                $p['busca_nominal'] = $nominal;
                $p['identidade_confirmada'] = ! $nominal;
            }
            unset($p);

            return $this->resposta($total ? 'sucesso' : 'nao_encontrado', null, ['data' => [[
                'processos' => $lista, 'total_encontrado' => $total, 'pagina_atual' => 1, 'paginas' => $paginas,
                'relacao_truncada' => (bool) ($truncada ?? false), 'paginas_lidas' => (int) ($paginasLidas ?? $paginas),
                'busca_nominal' => $nominal, 'escopo' => 'Processos públicos ativos do Projudi TJBA',
                'fichas_truncadas' => count(array_filter($lista, fn ($p) => $p['movimentacoes_nao_servidas'] ?? true)),
            ]]], true);
        } catch (\Throwable $e) {
            $motivo = get_class($e) === RuntimeException::class ? ' '.$e->getMessage() : '';

            return $this->resposta('retry', 'O Projudi TJBA não confirmou uma consulta completa.'.$motivo);
        }
    }

    /** A API localiza; só a ficha oficial, validada pelo CNJ, comprova os movimentos. */
    private function localizarFicha(string $numero): ?string
    {
        $r = Http::timeout(25)->get('https://consultaprocessualapi.tjba.jus.br/api/processos/numProcessoCnj/'.$numero);
        if ($r->status() === 204) {
            return null;
        }
        if ($r->status() !== 200 || strlen($r->body()) > 5000000) {
            throw new RuntimeException('A API oficial não confirmou a localização da ficha.');
        }
        $lista = $r->json();
        if (! is_array($lista) || ! array_is_list($lista)) {
            throw new RuntimeException('Lista de localização da ficha não reconhecida.');
        }
        $codigos = [];
        foreach ($lista as $item) {
            if (! is_array($item) || preg_replace('/\D/', '', (string) ($item['numProcessoCnj'] ?? '')) !== $numero) {
                throw new RuntimeException('A API de localização não confirmou o CNJ solicitado.');
            }
            if (($item['segredoJustica'] ?? 'N') !== 'N' || (int) ($item['nivelSigilo'] ?? 0) > 0) {
                throw new RuntimeException('A API de localização indicou restrição de acesso.');
            }
            // Prefixo de origem homologado em seis fichas; registros recursais 33 não são convertidos.
            if (($item['sistemaOrigem'] ?? null) === 'PROJUDI'
                && preg_match('/^340000000(\d{13})$/', (string) ($item['id'] ?? ''), $m)) {
                $codigos[$m[1]] = true;
            }
        }
        if (count($codigos) > 1) {
            throw new RuntimeException('A API indicou mais de uma ficha de origem para o CNJ.');
        }

        return $codigos === [] ? null : self::BASE.'/projudi/listagens/DadosProcesso?numeroProcesso='.array_key_first($codigos);
    }

    public function relacao(string $html): array
    {
        $x = $this->dom($html);
        $corpo = $this->texto($x->query('//body')->item(0));
        if (! preg_match('/([\d.]+)\s+resultados encontrados\s*-\s*página\s+(\d+)\s+de\s+(\d+)/u', $corpo, $m)) {
            if (str_contains($html, '/projudi/SessionExpired')) {
                throw new RuntimeException('A origem encerrou a sessão antes de devolver a pesquisa (ticket do captcha recusado).');
            }
            if (str_contains($corpo, 'CAPTCHA inválido')) {
                throw new RuntimeException('A origem recusou o captcha.');
            }
            if (! $this->vazioDeclarado($x)) {
                throw new RuntimeException('Contagem pública ausente.');
            }
            // Vazio: a origem não imprime "0 resultados" — o cabeçalho da relação vem em branco.
            $m = [1 => '0', 2 => '1', 3 => '1'];
        }
        $form = $x->query('//form[@id="formEnvia"]')->item(0);
        if (! $form instanceof DOMElement && (int) $m[1] !== 0) {
            throw new RuntimeException('Formulário de paginação ausente.');
        }
        $lista = [];
        $criterios = [];
        foreach ($x->query('//table[@id="tbCriteriosBuscaProcessos"]//tr[td[2]]') as $row) {
            $td = $x->query('./td', $row);
            $criterios[rtrim($this->texto($td->item(0)), ': ')] = $this->texto($td->item(1));
        }
        foreach ($x->query('//a[contains(@href,"/projudi/listagens/DadosProcesso?numeroProcesso=")]') as $link) {
            $cnj = $this->texto($link);
            if (! preg_match('/^\d{7}-\d{2}\.\d{4}\.8\.05\.\d{4}$/', $cnj)
                || ! preg_match('~^/projudi/listagens/DadosProcesso\?numeroProcesso=(\d+)$~', $link->getAttribute('href'), $codigo)) {
                throw new RuntimeException('Registro público não reconhecido.');
            }
            $lista[] = ['processo' => $cnj, 'codigo' => $codigo[1], 'sistema_origem' => 'projudi',
                'ficha_url' => self::BASE.$link->getAttribute('href'), 'leitura_rasa' => true,
                'grau' => 1, 'ultimas_movimentacoes' => [], 'movimentacoes_nao_servidas' => true];
        }

        return ['total' => (int) str_replace('.', '', $m[1]), 'pagina' => (int) $m[2], 'paginas' => (int) $m[3],
            'processos' => $lista, 'criterios' => $criterios, 'campos' => $form ? $this->campos($x, $form) : []];
    }

    /**
     * O vazio da origem (medido em 16/11/2026, CNPJ da casa): sem a linha "N resultados encontrados",
     * mas com a página de relação inteira — critérios informados, `formEnvia` e o cabeçalho da tabela
     * — e nenhum processo. Página sem essas peças (formulário de volta, erro) NÃO é vazio. Quem
     * confere que os critérios são os do alvo é o laço da consulta, igual ao de uma relação cheia.
     */
    private function vazioDeclarado(DOMXPath $x): bool
    {
        return $x->query('//table[@id="tbCriteriosBuscaProcessos"]//tr[td[2]]')->length > 0
            && $x->query('//form[@id="formEnvia"]')->length === 1
            && $x->query('//form[@id="formProcessos"]//a[contains(@href,"Processo.NUMEROPROCESSO")]')->length > 0
            && $x->query('//a[contains(@href,"/projudi/listagens/DadosProcesso?numeroProcesso=")]')->length === 0;
    }

    public function ficha(string $html, string $numero): array
    {
        $x = $this->dom($html);
        $link = $x->query('//a[contains(@href,"/projudi/listagens/DadosProcesso?numeroProcesso=")]')->item(0);
        if (! $link || preg_replace('/\D/', '', $this->texto($link)) !== $numero) {
            throw new RuntimeException('Ficha não confirmou o número CNJ.');
        }
        $p = ['processo' => $this->texto($link), 'sistema_origem' => 'projudi', 'grau' => 1, 'leitura_rasa' => false, 'partes_rotulos' => [], 'ultimas_movimentacoes' => []];
        foreach ($x->query('//table[starts-with(@id,"tabelaPartes")]') as $table) {
            $rotulo = $this->texto($x->query('ancestor::tr[1]/td[1]', $table)->item(0));
            if ($rotulo === '') {
                throw new RuntimeException('Polo da parte não reconhecido.');
            }
            $p['partes_rotulos'][] = $rotulo;
            $nomes = [];
            foreach ($x->query('./tr[@id]|./tbody/tr[@id]', $table) as $row) {
                $td = $x->query('./td', $row);
                $nome = $this->texto($td->item(1));
                $nome = trim(preg_replace('/Parte credenciada ao Domicílio CNJ.*$/u', '', $nome));
                if ($nome !== '') {
                    $nomes[] = $nome;
                }
                $id = substr($row->getAttribute('id'), 2);
                foreach ($x->query('//span[@id="spanAdv'.$id.'"]//tr[td[2]]') as $adv) {
                    $celulas = $x->query('./td', $adv);
                    $inscricao = $this->texto($celulas->item(1));
                    if (preg_match('/^\d+[A-Z]?-?[A-Z]{2}$/', $inscricao)) {
                        $p['advogados'][] = ['nome' => $this->texto($celulas->item(0)), 'oab' => $inscricao, 'parte' => $nome];
                    }
                }
            }
            $p[$rotulo] = implode('; ', $nomes);
        }
        foreach (['Juízo' => 'vara', 'Assunto' => 'assunto', 'Classe' => 'classe', 'Fase Processual' => 'fase', 'Situação' => 'situacao', 'Valor da Causa' => 'valor', 'Segredo de Justiça' => 'segredo'] as $label => $key) {
            foreach ($x->query('//tr[td]') as $row) {
                $td = $x->query('./td', $row);
                if (rtrim($this->texto($td->item(0)), ': ') === $label) {
                    $p[$key] = $this->texto($td->item(1));
                    break;
                }
            }
        }
        if (isset($p['segredo']) && mb_strtoupper($p['segredo']) !== 'NÃO') {
            throw new RuntimeException('Ficha não confirmou acesso público.');
        }
        if (preg_match('/^(.*?)\s+Juiz:\s*(.*?)\s+Histórico de Juízes$/u', $p['vara'] ?? '', $j)) {
            $p['vara'] = $j[1];
            $p['juiz'] = $j[2];
        }
        foreach ($x->query('//tr/td') as $td) {
            if ($this->texto($td) !== 'Data de Distribuição') {
                continue;
            }
            $valor = $this->texto($x->query('following-sibling::td[1]', $td)->item(0));
            if (preg_match('/^(\d{1,2}) de (\p{L}+) de (\d{4}) às (\d{2}:\d{2}:\d{2})/u', $valor, $d)) {
                $mes = array_search(mb_strtolower($d[2]), ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'], true);
                if ($mes !== false) {
                    $p['distribuicao'] = sprintf('%02d/%02d/%s %s', $d[1], $mes + 1, $d[3], $d[4]);
                }
            }
        }
        if (str_contains(mb_strtolower($p['vara'] ?? ''), 'turma recursal')) {
            throw new RuntimeException('Acervo recursal ainda não homologado.');
        }
        if (isset($p['valor'])) {
            $p['valor_acao'] = (float) str_replace(',', '.', preg_replace('/[^\d,]/', '', $p['valor']));
        }
        if (! str_contains($this->texto($x->query('//body')->item(0)), 'Eventos do Processo')) {
            throw new RuntimeException('Tabela de eventos ausente.');
        }
        $eventos = [];
        $p['documentos_publicos'] = [];
        foreach ($x->query('//tr[td]') as $row) {
            $td = $x->query('./td', $row);
            $seq = $this->texto($td->item(0));
            $data = $this->texto($td->item(2));
            if ($td->length !== 5 || ! ctype_digit($seq) || ! preg_match('/^\d{2}\/\d{2}\/\d{2}$/', $data)) {
                continue;
            }
            $dt = \DateTimeImmutable::createFromFormat('!d/m/y', $data);
            if (! $dt || $dt->format('d/m/y') !== $data || isset($eventos[(int) $seq])) {
                throw new RuntimeException('Evento inválido ou repetido.');
            }
            $eventos[(int) $seq] = ['numero' => (int) $seq, 'evento' => (int) $seq, 'data' => $dt->format('d/m/Y'),
                'movimento' => $this->texto($td->item(1)), 'movimentado_por' => $this->texto($td->item(3))];
            foreach ($x->query('.//a[@href]', $td->item(4)) as $acao) {
                if (! preg_match('~^javascript:\s*mostra\([\'"]((?:obs|sub)\d+)[\'"]\)\s*;?$~i', trim($acao->getAttribute('href')), $ref)) {
                    continue;
                }
                $blocos = $x->query('//*[@id="'.$ref[1].'"]');
                if ($blocos->length !== 1) {
                    throw new RuntimeException('Observação pública da movimentação ausente ou ambígua.');
                }
                if (str_starts_with($ref[1], 'sub')) {
                    foreach ($x->query('.//a[@href]', $blocos->item(0)) as $arquivo) {
                        $href = $arquivo->getAttribute('href');
                        if (preg_match('~^/projudi/listagens/DownloadArquivo\?arquivo=(\d+)$~', $href, $id)) {
                            $p['documentos_publicos'][] = ['evento' => (int) $seq, 'id' => $id[1],
                                'nome' => $this->texto($arquivo), 'url' => self::BASE.$href, 'estado' => 'pendente'];
                        }
                    }

                    continue;
                }
                $observacao = $this->texto($blocos->item(0));
                if ($observacao !== '') {
                    $eventos[(int) $seq]['teor'] = $observacao;
                }
            }
        }
        // 🔴 CONTIGUIDADE, não "começa em 1". A regra antiga exigia `min === 1` e descartava ficha
        // íntegra: medido em 06/11/2026 no `0241834-44.2024.8.05.0001`, a ficha pública traz **130
        // eventos contínuos, do 14 ao 143**, 456.832 bytes, zero linhas com sequencial 1..13 em
        // formato algum e nenhuma paginação a seguir — a origem não publica os 13 primeiros (ela
        // mesma avisa "Não cobre sigilosos"). Não é truncamento nosso nem mudança de forma.
        //
        // Quem protege hash e alerta é o buraco NO MEIO (dois eventos com data/texto iguais
        // distinguidos pela sequência oficial); começar acima de 1 não ameaça nenhum dos dois.
        // Com a regra antiga, o positivo válido virava `retry` com `processos: 0` — e `retry` não
        // estorna, vira pendência, então cada tentativa da escada queimava outro captcha pago com
        // desfecho determinístico igual.
        if ($eventos === []) {
            throw new RuntimeException('Histórico público incompleto: sequência de eventos não contínua.');
        }
        $menor = min(array_keys($eventos));
        $maior = max(array_keys($eventos));
        if (count($eventos) !== $maior - $menor + 1) {
            throw new RuntimeException('Histórico público incompleto: sequência de eventos não contínua.');
        }
        krsort($eventos);
        $p['ultimas_movimentacoes'] = array_values($eventos);
        $p['movimentacoes_nao_servidas'] = false;
        if ($menor > 1) {
            // O recorte DECLARADO, ao lado de `leitura_rasa`/`movimentacoes_nao_servidas` que já
            // existem: entregar o achado com o limite escrito, em vez de jogá-lo fora.
            $p['eventos_nao_publicados'] = ['de' => 1, 'ate' => $menor - 1];
            $p['janela_movimentacoes'] = 'eventos_publicos_parciais';
            // ⚠️ SEM `total` de propósito. `LinhaDoTempoProcesso` e a ficha, quando veem
            // `total > visiveis`, afirmam "o tribunal só os entrega mediante login" — verdade na
            // porta do eproc e FALSA aqui: o Projudi não publica estes eventos a ninguém pela
            // consulta pública. Sem `total`, a frase que sai é a de `eventos_publicos_parciais`.
            $p['eventos_janela'] = ['menor' => $menor, 'maior' => $maior, 'visiveis' => count($eventos)];
        }

        return $p;
    }

    /** Documentos HTML/PDF que a própria ficha pública oferece, com CNJ confirmado. */
    private function lerFicha(string $html, string $numero): array
    {
        $p = $this->ficha($html, $numero);
        $limite = max(0, (int) config('consultas.providers.tjba_projudi.max_documentos', 20));
        foreach ($p['documentos_publicos'] as &$arquivo) {
            if (! config('consultas.providers.tjba_projudi.documentos_html')
                || $this->documentosConsultados >= $limite || ! preg_match('/\.(?:html?|pdf)$/i', $arquivo['nome'])) {
                continue;
            }
            $this->documentosConsultados++;
            try {
                $doc = $this->request('/projudi/listagens/DownloadArquivo?arquivo='.$arquivo['id'], timeout: 10);
                if (str_starts_with($doc, '%PDF-')) {
                    $texto = \App\Services\Consultas\Pdf\TextoPdf::identityH($doc);
                    if (substr_count($texto, '?') > max(10, mb_strlen($texto) * 0.01)) {
                        throw new RuntimeException('Texto do PDF insuficiente.');
                    }
                } else {
                    $x = $this->dom($doc);
                    $texto = $this->texto($x->query('//body')->item(0));
                }
                if (! preg_match('/\d{7}-\d{2}\.\d{4}\.8\.05\.\d{4}/', $texto, $cnj)
                    || preg_replace('/\D/', '', $cnj[0]) !== $numero || mb_strlen($texto) > 200000) {
                    throw new RuntimeException('Documento não confirmou o processo.');
                }
                $arquivo['estado'] = 'lido';
                $arquivo['sha256'] = hash('sha256', $doc);
                foreach ($p['ultimas_movimentacoes'] as &$mov) {
                    if ($mov['evento'] === $arquivo['evento']) {
                        $mov['teor'] = trim(($mov['teor'] ?? '')."\n\nDocumento público: ".$arquivo['nome']."\n".$texto);
                    }
                }
                unset($mov);
            } catch (\Throwable) {
                // Sessão expirada, permissão ou documento inválido não apagam os eventos já confirmados.
                $arquivo['estado'] = 'pendente';
            }
        }
        unset($arquivo);
        $p['documentos_publicos_pendentes'] = count(array_filter($p['documentos_publicos'], fn ($a) => $a['estado'] !== 'lido'));

        return $p;
    }

    private function campos(DOMXPath $x, DOMElement $form): array
    {
        $out = [];
        foreach ($x->query('.//input[@name and not(@disabled)]', $form) as $input) {
            $tipo = $input->getAttribute('type');
            if (in_array($tipo, ['submit', 'image', 'button'], true) || (in_array($tipo, ['checkbox', 'radio'], true) && ! $input->hasAttribute('checked'))) {
                continue;
            }
            $out[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        foreach ($x->query('.//select[@name and not(@disabled)]', $form) as $select) {
            $opt = $x->query('./option[@selected]', $select)->item(0) ?? $x->query('./option', $select)->item(0);
            $out[$select->getAttribute('name')] = $opt?->hasAttribute('value') ? $opt->getAttribute('value') : $this->texto($opt);
        }

        return $out;
    }

    private function request(string $path, ?array $params = null, int $timeout = 45): string
    {
        $http = Http::withOptions(['cookies' => $this->cookies])->connectTimeout(10)->timeout($timeout);
        $http = $this->saida?->aplicar($http) ?? $http;
        $r = $params === null ? $http->get(self::BASE.$path) : $http->asForm()->post(self::BASE.$path, $params);
        if (! $r->successful() || strlen($r->body()) > 5000000) {
            throw new RuntimeException('Origem indisponível.');
        }
        $pdf = str_starts_with($r->body(), '%PDF-');
        $html = $pdf ? $r->body() : (mb_check_encoding($r->body(), 'UTF-8') ? $r->body() : mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1'));
        $this->evidencias[] = ['titulo' => 'TJBA — Projudi', 'url' => self::BASE.$path,
            'metodo' => $params === null ? 'GET' : 'POST', 'params' => [], 'http' => $r->status(),
            'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body()), 'html' => $pdf ? null : $html];

        return $html;
    }

    private function dom(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($doc);
    }

    private function texto(?\DOMNode $node): string
    {
        if (! $node) {
            return '';
        }
        $clone = $node->cloneNode(true);
        $x = new DOMXPath($clone->ownerDocument);
        foreach ($x->query('.//br', $clone) as $br) {
            $br->parentNode->replaceChild($clone->ownerDocument->createTextNode(' '), $br);
        }
        foreach ($x->query('.//script|.//style', $clone) as $script) {
            $script->parentNode->removeChild($script);
        }

        return trim(preg_replace('/\s+/u', ' ', $clone->textContent));
    }

    private function resposta(string $status, ?string $mensagem, array $raw = [], bool $confirmado = false): RespostaProvider
    {
        return new RespostaProvider($status, 200, $raw, $mensagem, false, $this->custo, $this->evidencias, $confirmado ? true : null);
    }
}
