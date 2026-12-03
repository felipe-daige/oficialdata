<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\ParteConsultada;
use App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Consulta PÚBLICA do Projudi (TJGO), "Pública processual" (`BuscaProcesso?TipoConsultaProcesso=24`),
 * por CPF/CNPJ ou número — a que DESCOBRE processos, sem login.
 *
 * ## Por que é OUTRO provider, e não o `ProjudiPublicoProvider` do TJPR
 *
 * O TJGO roda Projudi "de fábrica" (não o fork SCMPP): sem frameset, sem `_tj` renovado por
 * página, form em `CpfCnpjParte`/`ProcessoNumero`/`NomeParte`, token em `g-recaptcha-response`
 * (nome herdado do reCAPTCHA, mas o valor é do **Cloudflare Turnstile** — sitekey
 * `0x4AAAAAABeYdOewv6AT0dzB`). Nenhuma linha do provider do TJPR serve aqui. O que se reaproveita
 * é o CONTRATO acima: `data[0].processos[]`.
 *
 * ## Medido em 2026-09-22 (residencial), docs/provedores/tjgo/projudi-smokes.md
 *
 * Turnstile resolvido com `CapSolver::resolverTurnstile()` (proxy residencial — o padrão seguro
 * por default, igual TJSP; **não medido** se passaria sem proxy, e não vale a pena gastar um
 * token só para descobrir isso). Alvo `00000000000191` (Banco do Brasil): 15 processos na página
 * 1 de 1.945 — sucesso de primeira, sem "Captcha inválida".
 *
 * Paginação/sessão homologadas em 23/09/2026. A sessão preservada evita novo captcha;
 * expiração exige refazer o formulário. Em 08/10, número passou a tratar ficha direta e
 * OAB ganhou formulário próprio (tipo 1), complemento obrigatório e paginação GET.
 * CNJ completo tenta ficha pública direta sem captcha; resposta inconclusiva mantém o fluxo
 * contratado, salvo `somente_gratuito`, que interrompe antes de qualquer custo.
 * Contrato e smokes: docs/provedores/tjgo/projudi.md e projudi-smokes.md.
 */
class ProjudiTjgoProvider implements ConsultaProvider
{
    /** Ponto de egresso (chave da fonte) em `App\Support\Egresso`. */
    private const PONTO = 'tjgo_projudi_processos';

    /** Slug → grau pedido (`null` = os dois: monitoramento, vigilância, OAB e busca nacional). */
    private const GRAUS = [
        'projudi_tjgo/tjgo' => null,
        'projudi_tjgo/tjgo/primeiro-grau' => 1,
        'projudi_tjgo/tjgo/segundo-grau' => 2,
    ];

    /**
     * Fichas que ainda podem sair pelo residencial nesta consulta por grau; `null` fora dela (sem teto
     * próprio). Cada ficha tem 127 a 287 KB e o proxy é pago por GB.
     */
    private ?int $fichasResidenciais = null;

    public function __construct(
        private readonly ProjudiTjgoResultadoParser $parser = new ProjudiTjgoResultadoParser,
        private ?ParteConsultada $parteConsultada = null,
        private ?CapSolver $capsolver = null,
    ) {}

    public function nome(): string
    {
        return 'projudi_tjgo';
    }

    private function parteConsultada(): ParteConsultada
    {
        return $this->parteConsultada ??= app(ParteConsultada::class);
    }

    private function capsolver(): CapSolver
    {
        return $this->capsolver ??= app(CapSolver::class);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if (! array_key_exists($slug, self::GRAUS)) {
            return new RespostaProvider('fatal', 0, [], "Consulta do TJGO desconhecida: {$slug}.", billable: false, price: 0.0);
        }

        $grau = self::GRAUS[$slug];
        $resposta = $grau === null ? $this->executar($params) : $this->porGrau($params, $grau);
        $alvoNome = trim((string) ($params['alvo_nome'] ?? ''));

        if ($alvoNome === '' || ! isset($resposta->raw['data'][0]['processos'])) {
            return $resposta;
        }

        $raw = $resposta->raw;
        foreach ($raw['data'][0]['processos'] as &$processo) {
            if (! is_array($processo) || trim((string) ($processo['parte_consultada'] ?? '')) !== '') {
                continue;
            }
            if (($achado = $this->parteConsultada()->resolver($processo, $alvoNome)) !== null) {
                [$processo['parte_consultada'], $processo['parte_consultada_polo']] = $achado;
            }
        }
        unset($processo);

        return new RespostaProvider(
            $resposta->status, $resposta->httpCode, $raw, $resposta->mensagem,
            billable: $resposta->billable, price: $resposta->price,
            paginas: $resposta->paginas, origemRespondeu: $resposta->origemRespondeu,
        );
    }

    /** Páginas da relação (15 cada) lidas por página de um grau. */
    public static function janelaPorGrau(): int
    {
        return max(1, (int) config('consultas.providers.projudi_tjgo.janela_por_grau', 10));
    }

    /**
     * Um grau só (02/12/2026). A relação não traz instância, então a página N do grau é a N-ésima JANELA
     * fixa da relação, com a ficha de TODAS as linhas aberta pela rota pública por número (sem captcha e
     * sem proxy: 17 fichas em 3,1 s, medido em 02/12/2026).
     *
     * A leitura da janela fica guardada por `sessao_ttl_min` para o OUTRO grau: as duas consultas leem a
     * mesma relação e pagam um captcha. O mesmo grau pedido de novo lê a origem de novo.
     */
    private function porGrau(array $params, int $grau): RespostaProvider
    {
        $porNumero = trim((string) ($params['processo'] ?? '')) !== '';
        $pagina = max(1, (int) ($params['pagina'] ?? 1));
        $chave = 'tjgo_projudi:janela:'.sha1(json_encode([array_diff_key($params, ['alvo_nome' => 1]), $pagina, self::janelaPorGrau()]));
        $guardada = $porNumero ? null : Cache::get($chave);

        if (is_array($guardada) && ($guardada['grau'] ?? null) !== $grau) {
            Cache::forget($chave);
            $janela = ['custo' => 0.0] + $guardada['janela'];
        } else {
            $this->fichasResidenciais = max(0, (int) config('consultas.providers.projudi_tjgo.fichas_residenciais_por_janela', 8));
            try {
                $janela = $porNumero ? $this->comoJanela($this->executar($params), 1, 1) : $this->lerJanela($params, $pagina);
            } finally {
                $this->fichasResidenciais = null;
            }
            if ($janela instanceof RespostaProvider) {
                return $janela;
            }
            if (! $porNumero) {
                // As evidências vão junto: o job arquiva a página da origem como prova, e o outro grau também
                // é uma consulta vendida (10 páginas de lista = 361 KB no BB, medido em 03/12/2026).
                Cache::put($chave, ['grau' => $grau, 'janela' => $janela],
                    now()->addMinutes(max(1, (int) config('consultas.providers.projudi_tjgo.sessao_ttl_min', 15))));
            }
        }

        $doGrau = [];
        $semGrau = 0;
        foreach ($janela['processos'] as $processo) {
            if ($processo['leitura_rasa'] ?? false) {
                $semGrau++;
            } elseif ($this->pertenceAoGrau($processo, $grau)) {
                $doGrau[] = $processo;
            }
        }

        $temMais = $janela['paginas'] > $pagina;

        if ($doGrau === [] && $semGrau > 0 && ! $temMais) {
            return $this->retry("O TJGO não abriu a ficha de {$semGrau} processo(s), e sem ela não há como dizer o grau.", $janela['custo']);
        }
        if ($doGrau === [] && ! $temMais && $janela['restritos'] === 0 && $pagina === 1) {
            return new RespostaProvider('nao_encontrado', $janela['http'],
                ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0]]],
                "Nenhum processo consta no {$grau}º grau do TJGO para o que foi consultado.",
                billable: false, price: $janela['custo'], paginas: $janela['evidencias'], origemRespondeu: true);
        }

        if (! $porNumero && (bool) config('consultas.providers.projudi_tjgo.abrir_responsaveis', false)) {
            $doGrau = $this->comResponsaveisPublicos($doGrau);
        }

        return new RespostaProvider('sucesso', $janela['http'], ['data' => [[
            'processos' => $doGrau,
            'pagina_atual' => $pagina,
            'paginas' => $janela['paginas'],
            'fichas_truncadas' => 0,
            'resultados_restritos' => $janela['restritos'],
            'grau' => $grau,
            'itens_lidos' => count($janela['processos']) + $janela['restritos'],
            'paginas_origem' => $janela['paginas_origem'],
            'processos_sem_grau' => $semGrau,
        ]]], billable: false, price: $janela['custo'], paginas: $janela['evidencias'], origemRespondeu: true);
    }

    /**
     * As páginas `(N-1)·J+1 … N·J` da relação, com as fichas. Página que falha é pedida mais uma vez e,
     * falhando de novo, derruba a janela: página pulada nunca mais seria lida.
     *
     * @return array<string, mixed>|RespostaProvider
     */
    private function lerJanela(array $params, int $pagina): array|RespostaProvider
    {
        $tamanho = self::janelaPorGrau();
        $primeira = ($pagina - 1) * $tamanho + 1;
        $janela = null;

        for ($origem = $primeira; $origem < $primeira + $tamanho; $origem++) {
            $custo = $janela['custo'] ?? 0.0;
            $resposta = $this->executar(['pagina' => $origem] + $params);

            if ($resposta->status === 'retry' && $origem > $primeira) {
                $custo += $resposta->price;
                $resposta = $this->executar(['pagina' => $origem] + $params);
            }

            $lida = $this->comoJanela($resposta, $tamanho, $pagina);
            if ($lida instanceof RespostaProvider) {
                return $origem === $primeira ? $lida
                    : $this->retry("O TJGO não devolveu a página {$origem} da relação.", $custo + $lida->price);
            }

            if ($janela !== null) {
                $vistos = array_column($janela['processos'], 'processo');
                $lida['processos'] = [...$janela['processos'], ...array_filter($lida['processos'],
                    fn (array $p) => ! in_array($p['processo'] ?? null, $vistos, true))];
                $lida['restritos'] += $janela['restritos'];
                $lida['evidencias'] = [...$janela['evidencias'], ...$lida['evidencias']];
            }
            $lida['custo'] += $custo;
            $janela = $lida;

            if ($origem >= $janela['paginas_origem']) {
                break;
            }
        }

        return $janela;
    }

    /** @return array<string, mixed>|RespostaProvider */
    private function comoJanela(RespostaProvider $resposta, int $tamanho, int $pagina): array|RespostaProvider
    {
        if ($resposta->status !== 'sucesso') {
            return $resposta;
        }

        $dados = $resposta->raw['data'][0] ?? [];
        $origem = max(1, (int) ($dados['paginas'] ?? 1));

        return [
            'processos' => array_values((array) ($dados['processos'] ?? [])),
            'restritos' => (int) ($dados['resultados_restritos'] ?? 0),
            'paginas_origem' => $origem,
            'paginas' => max($pagina, (int) ceil($origem / $tamanho)),
            'custo' => (float) $resposta->price,
            'http' => $resposta->httpCode,
            'evidencias' => (array) $resposta->paginas,
        ];
    }

    /**
     * No TJGO o recurso corre nos autos de origem, com o mesmo número: o processo que subiu pertence aos
     * DOIS graus, e deixá-lo em um só daria falso "nada consta" no outro. 2º grau = está no tribunal, já
     * foi julgado lá ou tem recurso distribuído a órgão dele. 1º grau = tudo que nasceu em comarca ou
     * juizado (a Turma Recursal é dos juizados); só a originária do tribunal fica de fora.
     */
    private function pertenceAoGrau(array $processo, int $grau): bool
    {
        $atual = $processo['grau'] ?? null;

        if ($grau === 1) {
            return $atual !== 2 || trim((string) ($processo['serventia_origem'] ?? '')) !== '';
        }
        if ($atual === 2 || ($processo['julgado_segundo_grau'] ?? false) === true) {
            return true;
        }

        $juizado = preg_match('/Juizado|Turma\s+Recursal/iu', (string) ($processo['vara'] ?? '')) === 1;
        foreach ((array) ($processo['recursos'] ?? []) as $recurso) {
            $orgao = trim((string) ($recurso['orgao'] ?? ''));
            // Recurso autuado sem órgão na trilha: de vara comum vai ao tribunal; de juizado, à Turma.
            if ($orgao === '' ? ! $juizado : $this->parser->grauDaServentia($orgao) === 2) {
                return true;
            }
        }

        return false;
    }

    /** Juiz e relator pelo serviço público do TJGO (R$ 0), só de quem será entregue. */
    private function comResponsaveisPublicos(array $processos): array
    {
        $servico = app(\App\Services\Consultas\Tjgo\ResponsaveisPublicosTjgo::class);

        return array_map(fn (array $p) => isset($p['juiz']) || isset($p['relator'])
            ? $p : $p + $servico->consultar((string) ($p['processo'] ?? ''))['magistrados'], $processos);
    }

    /**
     * Fichas pela rota pública por número, em rodadas paralelas: sem captcha, sem proxy, sem sessão.
     * Diferente de {@see fichaPublicaPorNumero()}, aceita serventia sem grau (Turma Recursal): o número
     * confere e a ficha é pública, e é ela que diz onde os autos estão.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return array<int, array<string, mixed>> índice da linha → ficha
     */
    private function fichasPublicas(array $linhas, string $base): array
    {
        $saida = Egresso::para('tjgo_ficha_publica_numero');
        if (! (bool) config('consultas.providers.projudi_tjgo.numero_direto', false) || $saida->recusa() || $saida->url() !== null) {
            return [];
        }

        $fichas = [];
        foreach (array_chunk($linhas, max(1, (int) config('consultas.providers.projudi_tjgo.fichas_paralelas', 5)), true) as $rodada) {
            $respostas = Http::pool(fn (Pool $pool) => array_map(
                fn (int $i) => $saida->aplicar($pool->as((string) $i)->withOptions(['allow_redirects' => false]))
                    ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
                    ->withHeaders(['User-Agent' => $this->userAgent()])
                    ->get($base.'/BuscaProcesso', ['PaginaAtual' => '2', 'ProcessoNumero' => (string) $linhas[$i]['processo']]),
                array_keys($rodada),
            ));

            foreach ($respostas as $i => $r) {
                if (! $r instanceof Response || ! $r->successful()) {
                    continue;
                }
                $ficha = $this->parser->ficha(mb_convert_encoding((string) $r->body(), 'UTF-8', 'ISO-8859-1'));
                if ($this->fichaConfere($linhas[(int) $i], $ficha) && ($ficha['segredo_justica'] ?? '') === 'Não') {
                    $fichas[(int) $i] = $ficha;
                }
            }

            usleep(max(0, (int) config('consultas.providers.projudi_tjgo.pausa_ms', 350)) * 1000);
        }

        return $fichas;
    }

    private function executar(array $params): RespostaProvider
    {
        $config = (array) config('consultas.providers.projudi_tjgo');

        if (! (bool) ($config['habilitado'] ?? false)) {
            return $this->falha('A consulta ao TJGO ainda não está habilitada.');
        }

        if (Egresso::para(self::PONTO)->recusa()) {
            return $this->falha('A consulta ao TJGO exige a saída residencial, que está desligada.');
        }

        $numero = $this->numeroFormatado((string) ($params['processo'] ?? ''));
        if (trim((string) ($params['processo'] ?? '')) !== '' && $numero === null) {
            return $this->falha('Informe um número CNJ completo ou o número curto com dígito verificador.');
        }
        $oab = trim((string) ($params['oab'] ?? ''));
        $documento = \App\Support\Documento::normalizar((string) ($params['documento'] ?? '')) ?: null;
        if ($numero === null && $documento !== null && ! preg_match('/^(?:\d{11}|\d{14})$/', $documento)) {
            return $this->falha('A consulta pública do TJGO exige CPF ou CNPJ numérico completo.');
        }
        $nome = trim((string) ($params['nome_parte'] ?? ''));
        // Um único critério evita que dados auxiliares restrinjam a busca sem intenção.
        if ($numero !== null) {
            $documento = null;
            $nome = $oab = '';
        } elseif ($documento !== null) {
            $nome = $oab = '';
        } elseif ($oab !== '') {
            $nome = '';
        }

        if ($oab !== '' && $this->inscricaoOab($oab) === null) {
            return $this->falha('Informe a OAB com UF e complemento cadastrado no TJGO (N, A, B ou S), por exemplo GO47081A.');
        }

        if ($numero === null && $documento === null && $nome === '' && $oab === '') {
            return $this->falha('A consulta ao Projudi (TJGO) precisa do número do processo, do CPF/CNPJ, do nome da parte ou da OAB com UF.');
        }

        $statusProcesso = trim((string) ($params['status_processo'] ?? ''));
        if ($statusProcesso !== '' && ($statusProcesso !== 'arquivado' || ($oab === '' && $documento === null))) {
            return $this->falha('O filtro de arquivados exige uma consulta por documento ou OAB completa.');
        }

        // Página pedida pelo `ExpansaoPaginasService` (via `FontePaginada`, herdado de
        // `EsajProcessosFonteBase` — `TjgoProjudiProcessosFonte` não precisa declarar nada). 1 é a
        // busca normal; N>1 é expansão sob demanda, cobrada de novo.
        $pagina = max(1, (int) ($params['pagina'] ?? 1));
        $base = rtrim((string) $config['url'], '/');
        $incluirResponsaveis = ! ($oab !== '' && ($params['carteira_oab'] ?? false));
        $chaveSessao = 'tjgo_projudi:sessao:'.sha1(json_encode([$numero, $documento, $nome, $oab]));
        if ($statusProcesso !== '') {
            $chaveSessao .= ':'.$statusProcesso;
        }

        if ($numero !== null && $pagina === 1 && (bool) ($config['numero_direto'] ?? false)) {
            $direta = $this->fichaPublicaPorNumero($numero, $base,
                $incluirResponsaveis && (bool) ($config['abrir_responsaveis'] ?? false));
            if ($direta !== null) {
                return $direta;
            }
        }
        if ($params['somente_gratuito'] ?? false) {
            return $this->falha('A ficha pública gratuita não confirmou o processo; nenhum captcha ou proxy pago foi usado.');
        }

        // 🔴 Página N>1 REAPROVEITA a sessão da busca (medido 2026-09-23): mesmo jar, mesmo token,
        // mesmo IP residencial — páginas 2–6 vieram com 15 processos novos cada, ~8 s por página, e
        // seguiram vindo depois de 60 s parado. Refazer página inicial + formulário + captcha +
        // busca custava ~19 s e um Turnstile POR página. Sessão que a origem já esqueceu cai no
        // fluxo completo abaixo — nunca vira falha para o cliente.
        if ($pagina > 1 && is_array($guardada = Cache::get($chaveSessao))) {
            $resposta = $this->naSessaoGuardada($guardada, $pagina, $base, $chaveSessao, $incluirResponsaveis);
            if ($resposta !== null) {
                return $resposta;
            }
            Cache::forget($chaveSessao);
        }

        return $this->buscaCompleta($config, $numero, $documento, $nome, $pagina, $base, $chaveSessao, $oab, $incluirResponsaveis, $statusProcesso);
    }

    /** Ficha pública por CNJ completo; uma resposta inconclusiva não confirma ausência. */
    private function fichaPublicaPorNumero(string $numero, string $base, bool $incluirResponsaveis = false): ?RespostaProvider
    {
        if (! preg_match('/^(?:\d{7}-\d{2}\.\d{4}\.8\.09\.\d{4}|\d{1,7}-\d{1,2})$/', $numero)) {
            return null;
        }
        $saida = Egresso::para('tjgo_ficha_publica_numero');
        // Este caminho foi medido sem proxy. Sobreposição paga não cabe numa tentativa gratuita.
        if ($saida->recusa() || $saida->url() !== null) {
            return null;
        }
        try {
            $r = $saida->aplicar(Http::withOptions(['allow_redirects' => false]))
                ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
                ->withHeaders(['User-Agent' => $this->userAgent()])
                ->get($base.'/BuscaProcesso', ['PaginaAtual' => '2', 'ProcessoNumero' => $numero]);
            if (! $r->successful()) {
                return null;
            }
            $html = mb_convert_encoding($r->body(), 'UTF-8', 'ISO-8859-1');
            $ficha = $this->parser->ficha($html);
            if (! $this->numeroConfere($numero, (string) ($ficha['processo'] ?? ''))
                || ($ficha['segredo_justica'] ?? '') !== 'Não'
                || empty($ficha['situacao']) || ! in_array($ficha['grau'] ?? null, [1, 2], true)
                || empty($ficha['ultimas_movimentacoes'])) {
                return null;
            }

            $responsaveis = $incluirResponsaveis
                ? app(\App\Services\Consultas\Tjgo\ResponsaveisPublicosTjgo::class)->consultar($ficha['processo'])
                : ['magistrados' => [], 'paginas' => []];
            $ficha += $responsaveis['magistrados'];

            return new RespostaProvider('sucesso', $r->status(), ['data' => [[
                'processos' => [$ficha], 'pagina_atual' => 1, 'paginas' => 1,
                'fichas_truncadas' => 0, 'resultados_restritos' => 0, 'consulta_numero_direta' => true,
            ]]], billable: false, price: 0.0, paginas: array_merge([['sigla' => 'TJGO', 'titulo' => 'TJGO: ficha pública por número', 'url' => $base.'/BuscaProcesso', 'metodo' => 'GET', 'params' => ['PaginaAtual' => '2', 'ProcessoNumero' => $numero], 'http' => $r->status(), 'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body()), 'html' => $html]], $responsaveis['paginas']), origemRespondeu: true);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array{proxy: string, cookies: array, token: string, faixas?: list<array>} $guardada */
    private function naSessaoGuardada(array $guardada, int $pagina, string $base, string $chaveSessao, bool $incluirResponsaveis = true): ?RespostaProvider
    {
        $proxyUrl = Egresso::para(self::PONTO, (string) ($guardada['proxy'] ?? ''))->url();
        $token = (string) ($guardada['token'] ?? '');
        if ($proxyUrl === null || $token === '') {
            return null;
        }

        $jar = new CookieJar(false, (array) ($guardada['cookies'] ?? []));
        $pedida = $this->paginaDaRelacao($jar, $proxyUrl, $base, $token, $pagina);

        if ($pedida === null) {
            return null;
        }

        // As faixas JÁ validadas voltam junto: faixa nova não abre ficha depois que o token vence
        // (~5 min — medido em 2026-09-23), e a já validada continua abrindo.
        $faixas = array_map(fn ($c) => new CookieJar(false, (array) $c), (array) ($guardada['faixas'] ?? []));

        if ($guardada['busca_nominal'] ?? false) {
            foreach ($pedida['relacao']['processos'] as &$registro) {
                $registro['busca_nominal'] = true;
                $registro['identidade_confirmada'] = false;
            }
            unset($registro);
        }

        // Nenhum captcha comprado nesta chamada: custo de provedor 0.
        [$resposta, $faixas] = $this->resposta($pedida['relacao'], $pagina, $proxyUrl, $base, $token, [$pedida['evidencia']], $pedida['http'], 0.0, $jar, $faixas, $incluirResponsaveis);

        $this->guardarSessao($chaveSessao, (string) $guardada['proxy'], $jar, $token, $faixas, (bool) ($guardada['busca_nominal'] ?? false));

        return $resposta;
    }

    private function buscaCompleta(array $config, ?string $numero, ?string $documento, string $nome, int $pagina, string $base, string $chaveSessao, string $oab = '', bool $incluirResponsaveis = true, string $statusProcesso = ''): RespostaProvider
    {
        $sessao = Str::random(10);
        $saida = Egresso::para(self::PONTO, $sessao);
        $proxyUrl = $saida->url();
        $proxyCampos = $saida->campos();
        if ($saida->recusa() || $proxyUrl === null || $proxyCampos === null) {
            return $this->falha('A consulta ao TJGO exige a saída residencial, que está desligada.');
        }

        $custo = (float) $config['custo_captcha'];
        $jar = new CookieJar;

        // 1) Landing — só para abrir sessão como um visitante real abriria.
        if ($this->pegar($base.'/', $jar, $proxyUrl, $base.'/') === null) {
            return $this->retry('O portal do TJGO não respondeu a página inicial.', 0.0);
        }

        // 2) Formulário da "Pública processual" (TipoConsultaProcesso=24) — sitekey do Turnstile
        // é lido AQUI, nunca hardcoded: a origem pode trocar sem aviso.
        $tipoConsulta = $oab === '' ? '24' : '1';
        $formUrl = $base.'/BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso='.$tipoConsulta;
        $form = $this->pegar($formUrl, $jar, $proxyUrl, $base.'/');
        if ($form === null) {
            return $this->retry('O formulário de consulta do TJGO não respondeu.', 0.0);
        }
        if (! preg_match('#sitekey:\s*"([^"]+)"#', $form, $mSk)) {
            return $this->retry('O TJGO não devolveu o sitekey do Turnstile esperado.', 0.0);
        }

        $camposOab = $oab === '' ? [] : $this->camposOab($oab, $form);
        if ($oab !== '' && $camposOab === null) {
            return $this->retry('O TJGO não informou a UF da OAB no formulário.', 0.0);
        }
        $camposStatus = [];
        if ($statusProcesso === 'arquivado') {
            // O código é o desc2 do autocomplete oficial, não o ID da opção nem um palpite.
            $status = $this->pegar($base.'/ProcessoStatus?'.http_build_query([
                'AJAX' => 'ajax', 'Passo' => '1', 'PaginaAtual' => '2', 'nomeBusca1' => 'Arquivado',
                'PosicaoPaginaAtual' => '0', 'tempFluxo1' => 'undefined', 'tempFluxo2' => 'undefined',
            ]), $jar, $proxyUrl, $formUrl);
            $opcoes = $status === null ? null : json_decode($status, true);
            $arquivados = is_array($opcoes) ? array_values(array_filter($opcoes,
                fn ($opcao) => is_array($opcao) && ($opcao['desc1'] ?? '') === 'Arquivado'
                    && ctype_digit((string) ($opcao['desc2'] ?? '')))) : [];
            if (count($arquivados) !== 1) {
                return $this->retry('O TJGO não confirmou o filtro de arquivados; nenhum captcha comprado.', 0.0);
            }
            $camposStatus = ['ProcessoStatus' => 'Arquivado', 'ProcessoStatusCodigo' => (string) $arquivados[0]['desc2']];
        }

        // 3) Turnstile pela saída residencial — proxy-bound por default (padrão seguro, TJSP).
        $token = $this->capsolver()->resolverTurnstile($mSk[1], $formUrl, $proxyCampos);
        if ($token === null || $token === '') {
            return $this->retry('Não foi possível resolver o Turnstile do TJGO.', 0.0);
        }

        // 4) POST da busca — mesma sessão residencial, mesmo jar (cookie amarrado ao IP).
        $campos = [
            'PaginaAtual' => '2',
            'PaginaAnterior' => '4',
            'TipoConsultaProcesso' => '24',
            'BuscaPublica' => '1',
            'ServletRedirect' => 'null',
            'QuantidadeRegistrosPagina' => '',
            'ProcessoNumero' => $numero ?? '',
            'Inquerito' => '',
            'NomeParte' => $nome,
            'PesquisarNomeExato' => 'false',
            'CpfCnpjParte' => $documento ?? '',
            'g-recaptcha-response' => $token,
            'imgSubmeter' => 'Buscar',
        ];

        if ($oab !== '') {
            $campos = ['PaginaAtual' => '2', 'imgSubmeter' => 'Buscar', 'g-recaptcha-response' => $token] + $camposOab;
        }
        $campos = array_replace($campos, $camposStatus);

        try {
            $resp = $this->cliente($jar, $proxyUrl)
                ->asForm()
                ->withHeaders(['Referer' => $formUrl, 'Origin' => $base])
                ->post($base.'/BuscaProcesso', $campos);
        } catch (\Throwable) {
            return $this->retry('Falha de transporte ao consultar o TJGO.', $custo);
        }

        $bruto = (string) $resp->body();
        $html = mb_convert_encoding($bruto, 'UTF-8', 'ISO-8859-1');

        // O token foi comprado: a partir daqui, todo desfecho carrega o custo do captcha.
        $relacao = $this->parser->processos($html, $base);

        $paginas = [[
            'url' => $base.'/BuscaProcesso',
            'metodo' => 'POST',
            'params' => array_merge($campos, ['g-recaptcha-response' => '[token]']),
            'http' => $resp->status(),
            'bytes' => strlen($bruto),
            'sha256' => hash('sha256', $bruto),
            'html' => $html,
        ]];
        $http = $resp->status();

        // Documento com um único resultado também abre a ficha diretamente, sem relação.
        if (($numero !== null || $documento !== null) && ($ficha = $this->parser->ficha($html)) !== []) {
            if ($numero !== null && ! $this->numeroConfere($numero, (string) ($ficha['processo'] ?? ''))) {
                return $this->retry('O TJGO devolveu a ficha de outro processo.', $custo);
            }
            if ($documento !== null && ($pagina !== 1
                || ! preg_match('/^\d{7}-\d{2}\.\d{4}\.8\.09\.\d{4}$/', $ficha['processo'])
                || ($ficha['segredo_justica'] ?? '') !== 'Não'
                || empty($ficha['situacao']) || ! in_array($ficha['grau'] ?? null, [1, 2], true)
                || empty($ficha['ultimas_movimentacoes']))) {
                return $this->retry('O TJGO não confirmou uma ficha pública completa para a página documental solicitada.', $custo);
            }
            if ((bool) ($config['abrir_responsaveis'] ?? false)
                && preg_match('/Id_Processo=(\d+)/', $html, $id)
                && preg_match('#name="CodigoHashEOutros" type="hidden" value="(\d+)"#', $html, $hash)) {
                $ficha['id_processo'] = $id[1];
                $ficha += $this->magistrados([$jar], [0], [0 => $hash[1]], [0 => $ficha], $proxyUrl, $base)[0] ?? [];
            }

            return new RespostaProvider('sucesso', $http, ['data' => [[
                'processos' => [$ficha], 'pagina_atual' => 1, 'paginas' => 1, 'fichas_truncadas' => 0,
                'resultados_restritos' => 0,
            ]]], billable: false, price: $custo, paginas: $paginas, origemRespondeu: true);
        }
        if ($relacao['processos'] === [] && ! $relacao['nada_consta']) {
            return $this->retry('Resposta inesperada do TJGO (nem relação, nem ficha, nem "nada consta").', $custo);
        }

        // Página N>1 sem sessão guardada: o `buscaPublica(N)` do PRÓPRIO JS da origem — mesmo jar,
        // mesmo token da busca que acabou de rodar.
        if ($pagina > 1) {
            $pedida = $this->paginaDaRelacao($jar, $proxyUrl, $base, $token, $pagina);
            if ($pedida === null) {
                return $this->retry("Resposta inesperada do TJGO ao buscar a página {$pagina}.", $custo);
            }
            $relacao = $pedida['relacao'];
            $paginas[] = $pedida['evidencia'];
            $http = $pedida['http'];
        }

        if ($nome !== '') {
            foreach ($relacao['processos'] as &$registro) {
                $registro['busca_nominal'] = true;
                $registro['identidade_confirmada'] = false;
            }
            unset($registro);
        }
        [$resposta, $faixas] = $this->resposta($relacao, $pagina, $proxyUrl, $base, $token, $paginas, $http, $custo, $jar, [], $incluirResponsaveis);

        if ($resposta->status === 'sucesso' && $relacao['total_paginas'] > $pagina) {
            $this->guardarSessao($chaveSessao, $sessao, $jar, $token, $faixas, $nome !== '');
        }

        return $resposta;
    }

    /**
     * `GET` da página N da relação, na sessão dada (o `buscaPublica(N-1)` do JS da origem).
     *
     * @return array{relacao: array, evidencia: array, http: int}|null null quando a origem não
     *                                                                 devolveu relação nem "nada consta"
     */
    private function paginaDaRelacao(CookieJar $jar, string $proxyUrl, string $base, string $token, int $pagina): ?array
    {
        $url = $base.'/BuscaProcesso?PaginaAtual=2&Paginacao=true&PosicaoPaginaAtual='.($pagina - 1)
            .'&PassoBusca=1&TipoConsulta=null&ServletRedirect=null&g-recaptcha-response='.urlencode($token);

        try {
            $resp = $this->cliente($jar, $proxyUrl)->withHeaders(['Referer' => $base.'/BuscaProcesso'])->get($url);
        } catch (\Throwable) {
            return null;
        }

        $bruto = (string) $resp->body();
        $html = mb_convert_encoding($bruto, 'UTF-8', 'ISO-8859-1');
        $relacao = $this->parser->processos($html, $base);

        if ($relacao['processos'] === [] && ! $relacao['nada_consta']) {
            return null;
        }

        return [
            'relacao' => $relacao,
            'http' => $resp->status(),
            'evidencia' => [
                'url' => $url,
                'metodo' => 'GET',
                'params' => ['g-recaptcha-response' => '[token]'],
                'http' => $resp->status(),
                'bytes' => strlen($bruto),
                'sha256' => hash('sha256', $bruto),
                'html' => $html,
            ],
        ];
    }

    /**
     * @param  list<CookieJar>  $faixas  faixas já validadas de uma página anterior (vazio = criar)
     * @return array{0: RespostaProvider, 1: list<CookieJar>} a resposta e as faixas usadas
     */
    private function resposta(array $relacao, int $pagina, string $proxyUrl, string $base, string $token, array $paginas, int $http, float $custo, CookieJar $principal, array $faixas = [], bool $incluirResponsaveis = true): array
    {
        $restritos = array_values(array_filter($relacao['processos'], fn ($linha) => $linha['ficha_restrita'] ?? false));
        $publicos = array_values(array_filter($relacao['processos'], fn ($linha) => ! ($linha['ficha_restrita'] ?? false)));
        [$processos, $truncadas, $faixas] = $this->comFichas($publicos, $proxyUrl, $base, $token, $principal, $faixas, $incluirResponsaveis);
        foreach ($processos as $processo) {
            if (! preg_match('/^\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}$/', (string) ($processo['processo'] ?? ''))) {
                return [$this->retry('O TJGO não confirmou o CNJ completo de todos os resultados.', $custo), $faixas];
            }
        }
        $unicos = [];
        foreach ($processos as $processo) {
            $numero = $processo['processo'];
            $unicos[$numero] = ($unicos[$numero] ?? []) + $processo;
        }
        $duplicados = count($processos) - count($unicos);
        $processos = array_values($unicos);

        // `pagina_atual`/`paginas`: sem eles o `EsajProcessosFonteBase::mapearSucesso()` (herdado)
        // nunca calcula `tem_mais_paginas` de verdade.
        $raw = ['data' => [[
            'processos' => $processos,
            'pagina_atual' => $pagina,
            'paginas' => $relacao['total_paginas'],
            'fichas_truncadas' => $truncadas,
            'resultados_restritos' => count($restritos),
            'registros_duplicados' => $duplicados,
        ]]];

        return [new RespostaProvider(
            'sucesso', $http, $raw,
            billable: false, price: $custo, paginas: $paginas, origemRespondeu: true,
        ), $faixas];
    }

    /**
     * Guarda a sessão da busca para a expansão de páginas: cookies, token e a sessão do proxy
     * residencial (o cookie da origem é amarrado ao IP — outro IP, outra sessão) — e as FAIXAS
     * das fichas, já validadas pelo token enquanto ele valia. TTL curto: `sessao_ttl_min`; o que a
     * origem esquecer antes disso cai no fluxo completo.
     *
     * @param  list<CookieJar>  $faixas
     */
    private function guardarSessao(string $chave, string $sessaoProxy, CookieJar $jar, string $token, array $faixas = [], bool $buscaNominal = false): void
    {
        Cache::put($chave, [
            'busca_nominal' => $buscaNominal,
            'proxy' => $sessaoProxy,
            'cookies' => $jar->toArray(),
            'token' => $token,
            'faixas' => array_map(fn (CookieJar $f) => $f->toArray(), $faixas),
        ], now()->addMinutes(max(1, (int) config('consultas.providers.projudi_tjgo.sessao_ttl_min', 15))));
    }

    /**
     * Abre a FICHA de cada linha e, dela, o "Responsáveis pelo Processo" (juiz/relator) — em
     * FAIXAS PARALELAS, cada uma com sessão própria. É a ficha que diz o grau: no TJGO o recurso
     * corre dentro dos autos de origem (ver `ProjudiTjgoResultadoParser::ficha()`).
     *
     * ## Por que faixas, e não uma fila (medido em 2026-09-23)
     *
     * O TJGO leva ~2,6 s para COMEÇAR a responder cada pedido (servidor lento, não banda). Em fila,
     * 15 fichas + 15 "Responsáveis" davam ~100 s por página. Em 5 faixas: 25 s, 15/15 fichas e
     * 15/15 magistrados. Sessão NOVA abre a ficha só com `Id_Processo` + o token da busca — faixa
     * não custa captcha.
     *
     * 🔴 Faixa = sessão própria, e não 5 pedidos na sessão da busca: o "Responsáveis" mostra o
     * ÚLTIMO processo aberto NA SESSÃO, não o do hash pedido (paralelo numa sessão só: 15/15
     * trocados). Dentro da faixa, ficha → "Responsáveis" em sequência; e a resposta é conferida
     * pelo `Id_Processo` antes de aceitar.
     *
     * 🔴 O token do Turnstile vence em ~5 min, e faixa NOVA só abre ficha enquanto ele vale — faixa
     * já validada e a sessão principal seguem abrindo (medido em 2026-09-23, 6 min após a compra).
     * Por isso as faixas voltam guardadas para a página seguinte (`$faixas`), e a ficha que nenhuma
     * faixa abriu é tentada por último na sessão PRINCIPAL, ficha → "Responsáveis" em sequência.
     *
     * Linha sem ficha (teto, falha, ficha de outro número) sai RASA: a gravação só completa o que
     * falta, nunca sobrescreve o que uma ficha já trouxe. Desligado por `abrir_fichas`.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @param  list<CookieJar>  $faixas  faixas já validadas (vazio = criar novas)
     * @return array{0: list<array<string, mixed>>, 1: int, 2: list<CookieJar>} processos, quantas
     *                                                                          fichas o teto cortou e as faixas usadas
     */
    private function comFichas(array $linhas, string $proxyUrl, string $base, string $token, CookieJar $principal, array $faixas = [], bool $incluirResponsaveis = true): array
    {
        $config = (array) config('consultas.providers.projudi_tjgo');

        $numerosCurtos = count(array_filter($linhas, fn ($linha) => ! str_contains((string) ($linha['processo'] ?? ''), '.'))) > 0;
        if (! $numerosCurtos && ! (bool) ($config['abrir_fichas'] ?? false)) {
            return [$linhas, 0, $faixas];
        }

        $teto = $numerosCurtos ? count($linhas) : max(0, (int) ($config['max_fichas'] ?? 15));
        $paralelas = max(1, (int) ($config['fichas_paralelas'] ?? 5));
        $comMagistrado = $incluirResponsaveis && (bool) ($config['abrir_responsaveis'] ?? false);

        $processos = $linhas;
        $abrir = [];
        // Consulta de um grau: todas as fichas pela rota grátis; o que ela não abrir vai pelo residencial
        // até `fichas_residenciais_por_janela`, e o resto sai raso (contado, nunca classificado).
        $publicas = $this->fichasResidenciais === null ? [] : $this->fichasPublicas($linhas, $base);
        foreach ($linhas as $i => $linha) {
            if (isset($publicas[$i])) {
                $processos[$i] = ['processo' => $publicas[$i]['processo']] + $linha + $publicas[$i];
            } elseif ($this->fichasResidenciais !== null && ($this->fichasResidenciais-- <= 0)) {
                $processos[$i] = $linha + ['leitura_rasa' => true];
            } elseif ($i < $teto && (string) ($linha['id_processo'] ?? '') !== '') {
                if (! $comMagistrado && (bool) ($config['numero_direto'] ?? false)
                    && ($direta = $this->fichaPublicaPorNumero((string) ($linha['processo'] ?? ''), $base)) !== null) {
                    $ficha = $direta->raw['data'][0]['processos'][0];
                    $processos[$i] = ['processo' => $ficha['processo']] + $linha + $ficha;

                    continue;
                }
                $abrir[] = $i;
            } else {
                $processos[$i] = $linha + ['leitura_rasa' => true];
            }
        }

        if ($faixas === [] && $abrir !== []) {
            $faixas = $this->faixas(min($paralelas, count($abrir)), $proxyUrl, $base);
        }
        $paralelas = max(1, min($paralelas, count($faixas)));

        foreach (array_chunk($abrir, $paralelas) as $rodada) {
            // Fôlego entre rodadas: origem pública e gratuita, rajada é o que faz portal ganhar defesa.
            usleep(max(0, (int) ($config['pausa_ms'] ?? 350)) * 1000);

            $corpoFicha = fn (int $i) => [
                'PaginaAtual' => '-1',
                'TipoConsulta' => 'null',
                'PassoBusca' => '1',
                'ServletRedirect' => 'null',
                'TituloDaPagina' => 'Consulta Todos Processos',
                'Id_Processo' => (string) $linhas[$i]['id_processo'],
                'g-recaptcha-response' => $token,
            ];

            $hashes = [];
            $pendentes = $rodada;

            // Uma 2ª tentativa para a ficha que não veio (ou veio de OUTRO número): medido em
            // 2026-09-23, 2 de 15 falharam na 1ª rodada paralela.
            for ($tentativa = 1; $tentativa <= 2 && $pendentes !== []; $tentativa++) {
                $fichas = $this->emFaixas($faixas, $rodada, $proxyUrl, $corpoFicha, $base, $pendentes);
                $falharam = [];

                foreach ($pendentes as $i) {
                    $html = $fichas[$i] ?? '';
                    $ficha = $html === '' ? [] : $this->parser->ficha($html);

                    // 🔴 Ficha de OUTRO número nunca é colada: a sessão da origem é estado.
                    if (! $this->fichaConfere($linhas[$i], $ficha)) {
                        $falharam[] = $i;

                        continue;
                    }

                    // A linha vence no que as duas trazem: polo e distribuição já vêm dela.
                    $processos[$i] = ['processo' => $ficha['processo']] + $linhas[$i] + $ficha;
                    if (preg_match('#name="CodigoHashEOutros" type="hidden" value="(\d+)"#', $html, $m)) {
                        $hashes[$i] = $m[1];
                    }
                }

                $pendentes = $falharam;
            }

            if ($comMagistrado && $hashes !== []) {
                foreach ($this->magistrados($faixas, $rodada, $hashes, $linhas, $proxyUrl, $base) as $i => $magistrado) {
                    $processos[$i] += $magistrado;
                }
            }

            // Última chance, na sessão PRINCIPAL (validada, não vence com o token): uma de cada
            // vez, ficha → "Responsáveis", porque ali o "Responsáveis" é o do último aberto.
            foreach ($pendentes as $i) {
                $html = $this->emFaixas([$principal], [$i], $proxyUrl, $corpoFicha, $base)[$i] ?? '';
                $ficha = $html === '' ? [] : $this->parser->ficha($html);

                if (! $this->fichaConfere($linhas[$i], $ficha)) {
                    if ((bool) ($config['numero_direto'] ?? false)
                        && ($direta = $this->fichaPublicaPorNumero((string) ($linhas[$i]['processo'] ?? ''), $base)) !== null) {
                        $processos[$i] = ['processo' => $direta->raw['data'][0]['processos'][0]['processo']]
                            + $linhas[$i] + $direta->raw['data'][0]['processos'][0];

                        continue;
                    }
                    $processos[$i] = $linhas[$i] + ['leitura_rasa' => true];

                    continue;
                }

                $processos[$i] = ['processo' => $ficha['processo']] + $linhas[$i] + $ficha;
                if ($comMagistrado && preg_match('#name="CodigoHashEOutros" type="hidden" value="(\d+)"#', $html, $m)) {
                    $processos[$i] += $this->magistrados([$principal], [$i], [$i => $m[1]], $linhas, $proxyUrl, $base)[$i] ?? [];
                }
            }
        }

        return [array_values($processos), max(0, count($linhas) - $teto), $faixas];
    }

    /**
     * O "Responsáveis" de cada ficha aceita, na MESMA faixa que a abriu. Uma 2ª tentativa quando
     * a página volta sem a tabela ou de outro processo (medido: 1 de 15 veio sem tabela e, pedida
     * de novo, trouxe o juiz). Falha não derruba a ficha — ela fica, só sem magistrado.
     *
     * @param  list<CookieJar>  $faixas
     * @param  list<int>  $rodada
     * @param  array<int, string>  $hashes
     * @return array<int, array{juiz?: string, relator?: string}>
     */
    private function magistrados(array $faixas, array $rodada, array $hashes, array $linhas, string $proxyUrl, string $base): array
    {
        $saida = [];
        $pendentes = array_values(array_filter($rodada, fn (int $i) => isset($hashes[$i])));

        for ($tentativa = 1; $tentativa <= 2 && $pendentes !== []; $tentativa++) {
            // A faixa de cada processo é a posição dele na RODADA — a mesma que abriu a ficha.
            $paginas = $this->emFaixas($faixas, $rodada, $proxyUrl, fn (int $i) => [
                'PaginaAtual' => '-4',
                'Id_Movimentacao' => '',
                'Id_MovimentacaoArquivo' => '',
                'TipoBloqueio' => '',
                'PassoBusca' => '1',
                'PassoEditar' => '-1',
                'MovimentacaoDataRealizacaoTipo' => '',
                'Id_ProcessoTipo' => '',
                'ProcessoTipo' => '',
                'CodigoHashEOutros' => $hashes[$i],
                'inputResponsaveis' => '',
            ], $base, $pendentes);

            $falharam = [];
            foreach ($pendentes as $i) {
                $html = $paginas[$i] ?? '';
                $deQuem = $this->parser->idDosResponsaveis($html);

                if (! str_contains($html, 'id="Responsaveis"')
                    || ($deQuem !== null && $deQuem !== (string) $linhas[$i]['id_processo'])) {
                    $falharam[] = $i;

                    continue;
                }

                $saida[$i] = $this->parser->responsaveis($html);
            }
            $pendentes = $falharam;
        }

        return $saida;
    }

    /**
     * Um `POST /BuscaProcesso` por item da rodada, em paralelo — o item N vai na faixa N.
     *
     * @param  list<CookieJar>  $faixas
     * @param  list<int>  $rodada  índices das linhas; a posição na rodada escolhe a faixa
     * @param  callable(int): array<string, string>  $corpo
     * @param  list<int>|null  $so  subconjunto da rodada a pedir (mantendo a faixa de cada um)
     * @return array<int, string> índice da linha → HTML (UTF-8); ausente quando o pedido falhou
     */
    private function emFaixas(array $faixas, array $rodada, string $proxyUrl, callable $corpo, string $base, ?array $so = null): array
    {
        $pedidos = [];
        foreach ($rodada as $posicao => $i) {
            if ($so === null || in_array($i, $so, true)) {
                $pedidos[$i] = $faixas[$posicao % count($faixas)];
            }
        }

        $respostas = Http::pool(function (Pool $pool) use ($pedidos, $proxyUrl, $corpo, $base) {
            $saida = [];
            foreach ($pedidos as $i => $jar) {
                $saida[] = $pool->as((string) $i)
                    ->withOptions(['cookies' => $jar, 'allow_redirects' => true, 'proxy' => $proxyUrl])
                    ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
                    ->withHeaders([
                        'User-Agent' => $this->userAgent(),
                        'Referer' => $base.'/BuscaProcesso',
                        'Origin' => $base,
                    ])
                    ->asForm()
                    ->post($base.'/BuscaProcesso', $corpo($i));
            }

            return $saida;
        });

        $html = [];
        foreach ($respostas as $i => $resposta) {
            if ($resposta instanceof Response && $resposta->successful()) {
                $html[(int) $i] = mb_convert_encoding((string) $resposta->body(), 'UTF-8', 'ISO-8859-1');
            }
        }

        return $html;
    }

    /**
     * N sessões novas, pela mesma saída residencial (mesmo IP). Cada uma só visita a página inicial:
     * a ficha abre com `Id_Processo` + o token da busca, sem refazer a busca nem o captcha.
     *
     * @return list<CookieJar>
     */
    private function faixas(int $quantas, string $proxyUrl, string $base): array
    {
        $faixas = [];
        for ($k = 0; $k < max(1, $quantas); $k++) {
            $faixas[] = new CookieJar;
        }

        Http::pool(fn (Pool $pool) => array_map(
            fn (CookieJar $jar) => $pool->withOptions(['cookies' => $jar, 'allow_redirects' => true, 'proxy' => $proxyUrl])
                ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
                ->withHeaders(['User-Agent' => $this->userAgent(), 'Referer' => $base.'/'])
                ->get($base.'/'),
            $faixas,
        ));

        return $faixas;
    }

    private function pegar(string $url, CookieJar $jar, string $proxyUrl, string $referer): ?string
    {
        try {
            $r = $this->cliente($jar, $proxyUrl)->withHeaders(['Referer' => $referer])->get($url);

            return $r->successful() ? (string) $r->body() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function cliente(CookieJar $jar, string $proxyUrl)
    {
        return Http::withOptions(['cookies' => $jar, 'allow_redirects' => true, 'proxy' => $proxyUrl])
            ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
            ->withHeaders(['User-Agent' => $this->userAgent()]);
    }

    private function userAgent(): string
    {
        return (string) config('consultas.providers.projudi_tjgo.user_agent',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36');
    }

    private function fichaConfere(array $linha, array $ficha): bool
    {
        // O ID opaco usado nos links muda entre telas; não é uma chave estável de comparação.
        return $this->numeroConfere((string) ($linha['processo'] ?? ''), (string) ($ficha['processo'] ?? ''));
    }

    private function numeroFormatado(string $valor): ?string
    {
        if (! preg_match('/^[\d.\s-]+$/', $valor)) {
            return null;
        }
        $digitos = preg_replace('/\D/', '', $valor);
        if ($digitos === '') {
            return null;
        }
        if (strlen($digitos) === 20) {
            return preg_replace('/^(\d{7})(\d{2})(\d{4})(\d)(\d{2})(\d{4})$/', '$1-$2.$3.$4.$5.$6', $digitos);
        }

        return preg_match('/^\d{1,7}-\d{1,2}$/', trim($valor)) ? trim($valor) : null;
    }

    private function numeroConfere(string $pedido, string $recebido): bool
    {
        if (preg_match('/^(\d{1,7})-(\d{1,2})$/', $pedido, $m)) {
            return str_starts_with($recebido, str_pad($m[1], 7, '0', STR_PAD_LEFT).'-'.str_pad($m[2], 2, '0', STR_PAD_LEFT).'.');
        }

        return $pedido !== '' && $pedido === $recebido;
    }

    /** @return array{numero: string, uf: string, complemento: string}|null */
    private function inscricaoOab(string $valor): ?array
    {
        $limpo = strtoupper(preg_replace('/[\s.\/\-]+/', '', $valor) ?? '');
        $limpo = preg_replace('/^OAB/', '', $limpo) ?? '';
        if (! preg_match('/^(?:([A-Z]{2})(\d{1,7})([NABS]?)|(\d{1,7})([NABS]?)([A-Z]{2}))$/', $limpo, $m)) {
            return null;
        }
        $inscricao = ['numero' => ($m[1] ?? '') !== '' ? $m[2] : $m[4],
            'uf' => ($m[1] ?? '') !== '' ? $m[1] : $m[6],
            'complemento' => ($m[1] ?? '') !== '' ? ($m[3] ?? '') : ($m[5] ?? '')];

        return $inscricao['complemento'] !== '' && in_array($inscricao['uf'], \App\Support\Uf::TODAS, true) ? $inscricao : null;
    }

    private function camposOab(string $valor, string $form): ?array
    {
        $oab = $this->inscricaoOab($valor);
        if ($oab === null || ! preg_match('/<select[^>]*id="OabUf"[^>]*>(.*?)<\/select>/si', $form, $m)) {
            return null;
        }
        $uf = preg_quote($oab['uf'], '/');
        if (! preg_match('/<option\s+value="(\d+)"[^>]*>\s*'.$uf.'\s*<\/option>/i', $m[1], $opcao)) {
            return null;
        }

        return ['OabNumero' => $oab['numero'], 'OabUf' => $opcao[1],
            'OabComplemento' => $oab['complemento'], 'SituacaoAdvogadoProcesso' => '3',
            'ProcessoStatus' => '', 'ProcessoStatusCodigo' => '', 'Id_ProcessoStatusCodigo' => '',
            'Serventia' => '', 'Id_Serventia' => ''];
    }

    private function retry(string $mensagem, float $custo): RespostaProvider
    {
        return new RespostaProvider('retry', 200, [], $mensagem, billable: false, price: $custo);
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0.0);
    }
}
