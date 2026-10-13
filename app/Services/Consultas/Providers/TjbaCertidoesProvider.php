<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Tjba\ConferenciaDocumentoTjba;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use App\Support\EstadoCivilTjba;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Certidões de distribuição do TJBA pelo Portal de Certidões — `portalcertidoesws.tjba.jus.br`.
 *
 * Medido ao vivo em 2026-09-17, com certidões reais emitidas de graça nos dois graus. O portal
 * novo (`portalcertidoes.tjba.jus.br`, Angular v3.9.9) substituiu o sistema antigo do `www5`, e o
 * que ele expõe por baixo é uma **API REST aberta**: sem token, sem cookie, sem login.
 *
 * 🔴 **O reCAPTCHA é porteiro de TELA, não do contrato.** A SPA carrega um reCAPTCHA v2 invisible
 * (sitekey `6Lfw91oUAAAAAJSz1ayuPnv9kr-aii2LmBnSkTi3`), mas o corpo do POST — capturado do próprio
 * navegador — **não carrega token nenhum**, e a API responde `200` a um POST direto. Por isso esta
 * fonte é HTTP puro, sem Chrome e sem solucionador: não há captcha a vencer, há um captcha que não
 * é perguntado. Não reintroduzir navegador aqui "por segurança" — seria custo sem contrapartida.
 *
 * 🔴 **A origem NÃO confere o nome contra a Receita**, e o diz por escrito no próprio documento:
 * *"Não existe conexão com qualquer outra base de dados de instituição pública ou com a Receita
 * Federal que verifique a identidade do NOME com o CPF."* É o OPOSTO do TJDFT, onde o tribunal
 * resolve a razão social e nós só a repetimos ([[project-tjdft-nucer-api-publica]]). Aqui **a
 * pesquisa é pelo CNPJ** (provado: número de certidão de um alvo pedido no outro devolve `404`) e
 * o nome é só impresso. Consequência: mandar razão social vazia ou inventada imprimiria um nome
 * falso num documento com fé pública — por isso a fonte exige `razao_social` do cadastro e fica
 * INDISPONÍVEL sem ela, em vez de emitir.
 *
 * ⚠️ **`endereco` é obrigatório na origem** (vazio devolve `400`), mas é declaratório e não é
 * conferido. O alvo do motor não carrega endereço completo — carrega `municipio` e `uf`, e
 * `CANAPOLIS/MG` foi aceito em smoke. Vai o que o cadastro tem, nunca um endereço inventado.
 *
 * 🔴 **`504` NÃO é veredito.** Alvo grande estoura o gateway: a COELBA em cível com participação
 * `Ambas` deu `504` em ~120 s, e a mesma consulta em `Passiva` voltou `200` com **15.423**
 * processos em 40 s. Timeout volta `retry` (indisponível, sem cobrar e sem dizer nada sobre
 * existirem processos) — jamais "nada consta".
 *
 * Cível de segundo grau exige `tipoParticipacao`, como o portal público atual.
 * Reconferência 2026-10-04: INSS sem polo devolveu 400 em 45 s; com Ambas (3)
 * devolveu 200/negativa apesar de pesquisa PJe positiva. Erro de transporte corrigido
 * não comprova cobertura: a certidão não serve para afirmar carteira vazia.
 *
 * ⚠️ **O DAJE é código morto neste portal.** `emissor`, `numSerie` e `numDaje` existem na entidade
 * e voltam `null` em toda resposta; `validarDaje()` está no bundle **sem nenhum call site**, e o
 * template do documento carrega *"Certifico, finalmente, que esta certidão é sem custas."* A BA
 * **não** consome `App\Services\Pagamentos\PagamentoOrigem` — a spec nacional que a classificava
 * como praça paga foi corrigida em 2026-09-17.
 */
class TjbaCertidoesProvider implements ConsultaProvider
{
    /** Navegador declarado — a origem espera um cliente comum, como no TJDFT e no TJRS. */
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    /** Onde a SPA mora: a API recusa origem estranha, e é dela que herdamos `Origin`/`Referer`. */
    private const PORTAL = 'https://portalcertidoes.tjba.jus.br';

    /** `situacao` da resposta — é o VEREDITO, e tem campo próprio (não se deduz de lista vazia). */
    public const NEGATIVA = '0';

    public const POSITIVA = '1';

    /** Polo pesquisado: `3` = ambos (o padrão do produto), `1` = só passivo (a degradação do 504). */
    private const AMBAS = '3';

    private const PASSIVA = '1';

    /**
     * Os TRÊS acervos do portal, cada um com endpoint próprio.
     *
     * ⚠️ Não são "graus": o Juizado Especial é porta e acervo separados. Medido em 2026-09-17 na
     * COELBA, no mesmo polo: 15.423 processos no 1º grau cível contra 5.310 no juizado cível.
     */
    private const PRIMEIRO_GRAU = 'primeiro_grau';

    private const SEGUNDO_GRAU = 'segundo_grau';

    private const JUIZADO = 'juizado';

    private const ENDPOINTS = [
        'PJ' => [
            self::PRIMEIRO_GRAU => 'api/pessoaJuridicaPrimeiroGrau/',
            self::SEGUNDO_GRAU => 'api/pessoaJuridica/',
            self::JUIZADO => 'api/pessoaJuridicaJuizado/',
        ],
        'PF' => [
            self::PRIMEIRO_GRAU => 'api/pessoaFisicaPrimeiroGrau/',
            self::SEGUNDO_GRAU => 'api/pessoaFisica/',
            self::JUIZADO => 'api/pessoaFisicaJuizado/',
        ],
    ];

    /**
     * Quem oferece escolha de polo.
     *
     * 🔴 O juizado EXIGE: sem `tipoParticipacao` ele devolve `400 NullPointerException` — foi o
     * primeiro sintoma quando o ramo foi medido. O cível de 2º grau também oferece seleção de polo.
     */
    private const COM_PARTICIPACAO = [self::PRIMEIRO_GRAU, self::JUIZADO];

    public function __construct(
        private RpaClient $rpa = new RpaClient,
        private ConferenciaDocumentoTjba $conferencia = new ConferenciaDocumentoTjba,
    ) {}

    public function nome(): string
    {
        return 'tjba_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $carteira = $slug === 'tjba-certidoes/carteira';
        if (! in_array($slug, ['tjba-certidoes/emitir', 'tjba-certidoes/carteira'], true)) {
            return $this->resposta('fatal', "Slug desconhecido no TJBA: {$slug}");
        }

        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $razao = trim((string) ($params['razao_social'] ?? ''));
        $endereco = trim((string) ($params['endereco'] ?? ''));
        $modelo = (string) ($params['modelo'] ?? '');
        $instancia = (string) ($params['instancia'] ?? self::PRIMEIRO_GRAU);
        $pf = strtoupper((string) ($params['tipo_pessoa'] ?? 'PJ')) === 'PF';

        // Descoberta documental homologada nas listas positivas PJ cível/recuperação de primeiro grau.
        if ($carteira && ($pf || $instancia !== self::PRIMEIRO_GRAU || ! in_array($modelo, ['1', '4'], true))) {
            return $this->resposta('fatal', 'A descoberta pela certidão está validada para CNPJ cível ou recuperação/falência de primeiro grau.');
        }

        if ($carteira && ($params['resolver_cadastro'] ?? false)) {
            if (! preg_match('/^\d{14}$/', $documento) || ! Documento::valido($documento)) {
                return $this->resposta('fatal', 'Informe CNPJ válido para a descoberta documental.');
            }
            $cadastro = app(MinhaReceitaProvider::class)->consultar('cadastro', ['cnpj' => $documento]);
            if ($cadastro->status !== 'sucesso' || Documento::normalizar((string) ($cadastro->raw['cnpj'] ?? '')) !== $documento) {
                return $this->resposta('retry', 'O cadastro não confirmou o CNPJ para a identificação da certidão.');
            }
            $razao = trim((string) ($cadastro->raw['razao_social'] ?? ''));
            $municipio = trim((string) ($cadastro->raw['municipio'] ?? ''));
            $uf = trim((string) ($cadastro->raw['uf'] ?? ''));
            $endereco = $municipio !== '' && $uf !== '' ? $municipio.'/'.$uf : '';
        }

        if ($documento === '' || $modelo === '') {
            return $this->resposta('fatal', 'Pedido ao TJBA sem documento ou sem modelo de certidão.');
        }

        // Ver o docblock: a origem imprime o que mandamos e não confere nada. Sem nome do cadastro,
        // não se emite — um documento com fé pública em nome inventado é pior que fonte ausente.
        // PF pede SETE campos onde PJ pede três, e todos entram no documento. O que falta é dito
        // aqui, não descoberto pelo `400` do tribunal — o erro dele é de banco e não nomeia campo.
        if ($pf) {
            $faltando = array_keys(array_filter([
                'nome' => $razao === '',
                'RG' => trim((string) ($params['rg'] ?? '')) === '',
                'órgão expedidor' => trim((string) ($params['orgao_expedidor'] ?? '')) === '',
                'nacionalidade' => trim((string) ($params['nacionalidade'] ?? '')) === '',
                'nome da mãe' => trim((string) ($params['nome_mae'] ?? '')) === '',
                'endereço' => $endereco === '',
            ]));

            if ($faltando !== []) {
                return $this->resposta(
                    'fatal',
                    'O TJBA exige, para pessoa física, dados que não estão no cadastro do alvo: '
                        .implode(', ', $faltando).'. A certidão não foi pedida, e nada foi cobrado.',
                );
            }
        }

        if ($razao === '' || $endereco === '') {
            return $this->resposta(
                'fatal',
                'O TJBA imprime a razão social e o endereço exatamente como os recebe, sem conferir na '
                    .'Receita. Sem esses dados no cadastro do alvo a certidão sairia com identificação '
                    .'inventada, então ela não foi pedida. Nada foi cobrado.',
            );
        }

        $participacao = (in_array($instancia, self::COM_PARTICIPACAO, true)
            || ($instancia === self::SEGUNDO_GRAU && $modelo === '1'))
            ? (string) ($params['tipo_participacao'] ?? self::AMBAS)
            : null;

        $envio = $this->emitir($instancia, $modelo, $documento, $razao, $endereco, $participacao, $pf, $params);

        // 🔴 A degradação de polo: `Ambas` varre os dois polos e é o que o produto promete, mas é
        // ela que estoura em alvo grande. `Passiva` responde à pergunta mais importante ("é ré?")
        // e volta — então em vez de devolver INDISPONÍVEL, tenta-se o recorte menor e o resultado
        // DECLARA que foi recortado. Fallback não homologado no segundo grau.
        $degradou = false;

        if ($envio === null && $participacao === self::AMBAS && $instancia !== self::SEGUNDO_GRAU) {
            $envio = $this->emitir($instancia, $modelo, $documento, $razao, $endereco, self::PASSIVA, $pf, $params);
            $degradou = $envio !== null;
        }

        if ($envio === null) {
            return $this->resposta(
                'retry',
                'O TJBA não concluiu a pesquisa no tempo da requisição. Isso não diz nada sobre existirem '
                    .'processos contra a parte — a consulta sequer terminou. Nada foi cobrado.',
            );
        }

        if (! $envio->successful()) {
            return $this->pedidoRecusado($envio, $instancia, $modelo);
        }

        $dados = (array) $envio->json();
        $situacao = (string) ($dados['situacao'] ?? '');
        $numero = trim((string) ($dados['numCertidao'] ?? ''));

        if ($numero === '' || ! in_array($situacao, [self::NEGATIVA, self::POSITIVA], true)) {
            return $this->resposta(
                'retry',
                'O TJBA respondeu sem número de certidão ou sem situação legível.',
                origemRespondeu: true,
            );
        }

        $processos = $this->processos($dados);

        if ($carteira) {
            if ($degradou || $situacao !== self::POSITIVA
                || (string) ($dados['modeloCertidao'] ?? '') !== $modelo
                || Documento::normalizar((string) ($dados['cnpj'] ?? '')) !== $documento
                || (string) ($dados['tipoParticipacao'] ?? '') !== self::AMBAS) {
                return $this->resposta('indeterminado', 'A certidão não confirmou a lista positiva nos dois polos. Isso não comprova ausência de processos.');
            }
            $unicos = [];
            foreach ((array) ($dados['viewCertidaoCivelUnijudList'] ?? []) as $item) {
                $cnj = preg_replace('/\D/', '', (string) ($item['processo'] ?? ''));
                if (strlen($cnj) !== 20 || substr($cnj, 13, 3) !== '805'
                    || Documento::normalizar((string) ($item['cpfCnpj'] ?? '')) !== $documento
                    || (int) ($item['instancia'] ?? 0) !== 1
                    || ! in_array($item['sistema'] ?? null, ['PJE', 'SAIPRO', 'SAJPG'], true)) {
                    return $this->resposta('retry', 'Uma linha da certidão não confirmou CNJ, documento, sistema ou instância.');
                }
                $unicos[$cnj] = ['processo' => $cnj, 'sistema_origem' => $item['sistema'],
                    'grau' => 1, 'classe' => $item['classe'] ?? '', 'vara' => $item['unidade'] ?? '',
                    'movimentacoes_nao_servidas' => true, 'leitura_rasa' => true,
                    'escopo_certidao' => ['numero' => $numero, 'documento' => $documento, 'modelo' => $modelo, 'carteira_integral_tjba' => false]];
            }
            if ($unicos === [] || count($processos) !== count((array) ($dados['viewCertidaoCivelUnijudList'] ?? []))) {
                return $this->resposta('indeterminado', 'A certidão positiva não entregou uma relação reconhecida.');
            }

            return $this->resposta('sucesso', null, ['certidao_numero' => $numero,
                'documento_consultado' => $documento, 'quantidade_linhas' => count($processos),
                'quantidade_processos' => count($unicos), 'processos' => array_values($unicos),
                'total_encontrado' => count($unicos), 'pagina_atual' => 1, 'paginas' => 1, 'relacao_truncada' => false,
                'carteira_integral_tjba' => false, 'modelo' => $modelo,
                'escopo' => ($modelo === '4' ? 'Recuperação/falência/concordata' : 'Cível').' primeiro grau; polos ativo/passivo; PJE/SAIPRO/SAJPG'], origemRespondeu: true);
        }

        $documentoOficial = $this->documentoOficial($instancia, $pf, $documento, $numero, $situacao, $params, count($processos));

        return $this->resposta('sucesso', null, $documentoOficial + [
            'certidao_numero' => $numero,
            'situacao' => $situacao,
            'emissao_data' => trim((string) ($dados['dataCriacaoString'] ?? $dados['dataCriacao'] ?? '')),
            'documento_certidao' => Documento::normalizar((string) ($dados['cnpj'] ?? $dados['cpf'] ?? '')),
            'documento_consultado' => $documento,
            'razao_social_certidao' => trim((string) ($dados['razaoSocial'] ?? $dados['nome'] ?? '')),
            'instancia' => $instancia,
            'modelo' => $modelo,
            // Qual polo a resposta realmente cobre — é o que a ressalva de leitura vai dizer.
            'tipo_participacao' => (string) ($dados['tipoParticipacao'] ?? $participacao ?? ''),
            'polo_degradado' => $degradou,
            'quantidade_processos' => count($processos),
            'processos' => $processos,
            // O QR vem da própria origem, em PNG base64 — é a âncora de conferência do documento.
            'qrcode_base64' => $this->qrcode($dados),
            'verificacao_url' => $this->verificacao($instancia, $dados['cnpj'] ?? $dados['cpf'] ?? $documento, $numero, $pf),
        ], origemRespondeu: true);
    }

    /**
     * O PDF OFICIAL, junto da emissão quando dá — e o motivo quando não dá.
     *
     * 🔴 **O documento é do TRIBUNAL, não nosso.** O robô abre o portal, consulta pelo número e clica
     * "Imprimir": o PDF é o que o `pdfMake` do TJBA gera. Aqui só se decide QUANDO, e se ele confere.
     *
     * Quatro desfechos, e cada um diz ao motor o que fazer:
     *  - `pronto`: veio no prazo e conferiu — `arquivo_rpa` é adotado junto do veredito;
     *  - `pendente`: não veio no prazo (ou o robô falhou) — o motor despacha o job que insiste;
     *  - `grande_demais`: acima do teto de processos o próprio portal não monta a tela (medido: a
     *    cível da COELBA, 18.880 processos, não renderiza em 2 min nem sem limite de memória);
     *  - `divergente`: o PDF contradiz a API — nenhum dos dois é apresentado como veredito.
     *
     * ⚠️ O texto do PDF (até 500 KB numa positiva grande) é usado AQUI e descartado: não vai no
     * `raw`, que o motor persiste.
     *
     * @return array<string, mixed>
     */
    private function documentoOficial(
        string $instancia,
        bool $pf,
        string $documento,
        string $numero,
        string $situacao,
        array $params,
        int $quantidadeProcessos,
    ): array {
        $esperado = [
            'instancia' => $instancia,
            'tipo_pessoa' => $pf ? 'PF' : 'PJ',
            'documento' => $documento,
            'numero' => $numero,
            'situacao' => $situacao,
            'natureza' => (string) ($params['natureza'] ?? ''),
        ];

        $limite = (int) config('consultas.providers.tjba_certidoes.documento_limite_processos', 6000);

        if ($quantidadeProcessos > $limite) {
            return ['documento_estado' => 'grande_demais', 'documento_tribunal' => $esperado];
        }

        $prazo = (int) config('consultas.providers.tjba_certidoes.documento_prazo_s', 20);
        $r = $prazo > 0 ? $this->rpa->tjbaDocumento($instancia, $documento, $numero, $prazo) : ['estado' => 'FALHA'];

        if (($r['estado'] ?? null) !== 'SUCESSO' || blank($r['arquivo'] ?? null)) {
            return ['documento_estado' => 'pendente', 'documento_tribunal' => $esperado];
        }

        $motivo = $this->conferencia->conferir($r['texto'] ?? null, $esperado);

        if ($motivo !== null) {
            return ['documento_estado' => 'divergente', 'documento_divergencia' => $motivo, 'documento_tribunal' => $esperado];
        }

        return ['documento_estado' => 'pronto', 'arquivo_rpa' => (string) $r['arquivo'], 'documento_tribunal' => $esperado];
    }

    /**
     * Um POST à origem. Devolve `null` quando ela não concluiu — timeout de conexão ou o `504` do
     * nginx, que é o mesmo desfecho para quem chama: a pesquisa não terminou.
     */
    private function emitir(
        string $instancia,
        string $modelo,
        string $documento,
        string $razao,
        string $endereco,
        ?string $participacao,
        bool $pf,
        array $params,
    ): ?Response {
        $corpo = array_filter($pf ? [
            'processoList' => [],
            'modeloCertidao' => $modelo,
            'tipoParticipacao' => $participacao,
            'nome' => $razao,
            'cpf' => $documento,
            'rg' => trim((string) ($params['rg'] ?? '')),
            'orgaoExpedidor' => trim((string) ($params['orgao_expedidor'] ?? '')),
            'nacionalidade' => trim((string) ($params['nacionalidade'] ?? '')),
            // 🔴 CÓDIGO, não a palavra — ver `EstadoCivilTjba`.
            'estadoCivil' => EstadoCivilTjba::codigo($params['estado_civil'] ?? null),
            'endereco' => $endereco,
            'filiacao1' => trim((string) ($params['nome_mae'] ?? '')),
            'filiacao2' => trim((string) ($params['nome_pai'] ?? '')),
        ] : [
            'processoList' => [],
            'modeloCertidao' => $modelo,
            'tipoParticipacao' => $participacao,
            'razaoSocial' => $razao,
            'cnpj' => $documento,
            'endereco' => $endereco,
        ], static fn ($v) => $v !== null);

        try {
            $resposta = Http::withHeaders([
                'User-Agent' => self::UA,
                'Accept' => 'application/json, text/plain, */*',
                'Accept-Language' => 'pt-BR,pt;q=0.9',
                'Origin' => self::PORTAL,
                'Referer' => self::PORTAL.'/',
            ])
                ->timeout((int) config('consultas.providers.tjba_certidoes.timeout', 120))
                ->asJson()
                ->post($this->url($instancia, $pf), $corpo);
        } catch (\Throwable) {
            return null;
        }

        // 504 é o gateway desistindo da consulta pesada — mesmo desfecho do timeout nosso.
        return $resposta->status() === 504 ? null : $resposta;
    }

    private function url(string $instancia, bool $pf): string
    {
        $base = rtrim((string) config('consultas.providers.tjba_certidoes.url', 'https://portalcertidoesws.tjba.jus.br'), '/');
        $mapa = self::ENDPOINTS[$pf ? 'PF' : 'PJ'];

        return $base.'/'.($mapa[$instancia] ?? $mapa[self::PRIMEIRO_GRAU]);
    }

    /**
     * A origem recusou o pedido.
     *
     * 🔴 `origemRespondeu: true` em todos: alguém do outro lado falou, então a recusa não vota no
     * breaker — é a cicatriz da CNDT, em que três alvos com dígito ruim tiraram a fonte da venda
     * para a base inteira ([[project-cndt-http-api-stateless]]).
     */
    private function pedidoRecusado(Response $resposta, string $instancia, string $modelo): RespostaProvider
    {
        return $this->resposta(
            'retry',
            'O TJBA recusou o pedido de certidão ('.$resposta->status().'). Nada foi cobrado.',
            origemRespondeu: true,
        );
    }

    /**
     * Os processos da certidão positiva, das três relações que a origem devolve.
     *
     * São três porque são três sistemas de origem (`viewCertidaoCivelList`, `…PJeList`,
     * `…UnijudList`, mais a criminal), e **a ausência de uma relação não é relação vazia**: o
     * campo vem `null` quando aquele acervo não se aplica ao modelo pedido
     * ([[project-falso-nada-consta-lista]]). Quem decide o veredito é `situacao`; isto aqui só
     * conta e lista o que veio.
     *
     * @return list<array<string, mixed>>
     */
    private function processos(array $dados): array
    {
        $processos = [];

        foreach ($dados as $chave => $valor) {
            if (! str_ends_with((string) $chave, 'List') || ! is_array($valor)) {
                continue;
            }

            foreach ($valor as $item) {
                if (! is_array($item)) {
                    continue;
                }

                // ⚠️ Duas grafias para a MESMA coisa: o 1º/2º grau manda `processo`/`classe`/
                // `comarca`/`unidade`; o juizado manda `nomeProcesso`/`tipoAcaoProcesso`/
                // `nomeComarca`/`nomeUnidade`. Ler só a primeira deixaria a positiva do juizado
                // com a contagem certa e todas as linhas VAZIAS na tela.
                $processos[] = [
                    'processo' => trim((string) ($item['processo'] ?? $item['nomeProcesso'] ?? '')),
                    'classe' => trim((string) ($item['classe'] ?? $item['tipoAcaoProcesso'] ?? '')),
                    'assunto' => trim((string) ($item['assunto'] ?? '')),
                    'comarca' => trim((string) ($item['comarca'] ?? $item['nomeComarca'] ?? '')),
                    'unidade' => trim((string) ($item['unidade'] ?? $item['nomeUnidade'] ?? '')),
                    'sistema' => trim((string) ($item['sistema'] ?? '')),
                    'instancia' => $item['instancia'] ?? null,
                    // A API real manda `dataUltimaDistribuicao` em epoch ms (medido 2026-10-05);
                    // `dataDistribuicao` fica como grafia tolerada, mas nunca apareceu na resposta.
                    'distribuicao' => is_numeric($item['dataUltimaDistribuicao'] ?? null)
                        ? \Carbon\Carbon::createFromTimestampMs((int) $item['dataUltimaDistribuicao'], 'America/Sao_Paulo')->format('d/m/Y')
                        : trim((string) ($item['dataDistribuicao'] ?? '')),
                ];
            }
        }

        return $processos;
    }

    /** O PNG do QR como a origem o manda, sem o prefixo `data:` — é o que o arquivador guarda. */
    private function qrcode(array $dados): ?string
    {
        $qr = (string) ($dados['qrcode'] ?? '');

        if ($qr === '') {
            return null;
        }

        return str_contains($qr, ',') ? substr($qr, strpos($qr, ',') + 1) : $qr;
    }

    /** A página de conferência do PRÓPRIO tribunal — a procedência do documento. */
    private function verificacao(string $instancia, string $documento, string $numero, bool $pf): string
    {
        $doc = Documento::normalizar($documento);

        $prefixo = match ($instancia) {
            self::PRIMEIRO_GRAU => $pf ? 'primeiroGrauPf/' : 'primeiroGrauPj/',
            self::JUIZADO => $pf ? 'juizadoPf/' : 'juizadoPj/',
            default => '',
        };

        return self::PORTAL.'/#/qrcode/'.$prefixo.$doc.'/'.$numero;
    }

    private function resposta(
        string $status,
        ?string $mensagem = null,
        array $dados = [],
        bool $origemRespondeu = false,
    ): RespostaProvider {
        return new RespostaProvider(
            status: $status,
            httpCode: $status === 'sucesso' ? 200 : 0,
            raw: $status === 'sucesso' ? ['data' => [$dados]] : ['errors' => array_filter([$mensagem])],
            mensagem: $mensagem,
            billable: false,
            origemRespondeu: $origemRespondeu,
        );
    }
}
