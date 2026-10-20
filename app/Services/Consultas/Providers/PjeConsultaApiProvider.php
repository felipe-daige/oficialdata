<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Anubis\DesafioAnubis;
use App\Services\Consultas\Anubis\PassaporteAnubis;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeConsultaApi\FichaParser;
use App\Support\Egresso\Egresso;
use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A API pública do PJe da Justiça do Trabalho — `pje-consulta-api`, 22 TRTs no mesmo contrato.
 *
 * Contrato, censo e armadilhas: `docs/produtos/monitoramento-processos/proxy-residencial-e-os-24-trts.md`.
 *
 * ## Por que não é o PJe legado
 *
 * O PJe legado (TRF1, TRF3, TRF5, TJMG, TJMA, TJPE) exigia um NAVEGADOR no contêiner de RPA, porque
 * faz `A4J.AJAX.Submit` sem `reRender` e a tabela nunca chega ao `curl` — e parava em 30 processos,
 * os mais antigos. Foi retirado do projeto em 2026-09-14. Isto
 * aqui é outro software: `pjekz`, Angular, com REST público atrás. Medido em 2026-09-02 —
 * `pje1g.trf1.jus.br` e `pje1g.trf3.jus.br` devolvem `404` em `/pje-consulta-api/`, então as duas
 * famílias não se encontram e uma não substitui a outra.
 *
 * 🔴 **O bundle é idêntico byte a byte entre tribunais** (`main-es2015.f38c8781fb617120d6fc.js`
 * em TRT2 e TRT12). Um alvo, 22 instalações — é o que torna esta a maior expansão por unidade de
 * esforço do mapa.
 *
 * ## O fluxo, em três chamadas
 *
 * ```
 * 1) GET  /processos/dadosbasicos/{numeroCNJ}     header X-Grau-Instancia: 1|2   — SEM captcha
 *         -> [{"id": 8917261, "numero": "1001619-12.2026.5.02.0371", ...}]
 * 2) GET  /captcha?idProcesso={id}
 *         -> {"tokenDesafio": "835bb7…", "imagem": "<jpeg base64>"}
 * 3) GET  /processos/{id}?tokenDesafio={t}&resposta={6 chars}
 *         -> a ficha inteira
 * ```
 *
 * O passo 1 é o que salva dinheiro: ele diz se o processo existe NESTE tribunal **antes** de
 * comprar captcha. Processo de outro tribunal devolve `204` e a consulta fecha em
 * `nao_encontrado` sem gastar nada.
 *
 * ## 🔴 A armadilha: o captcha recusado devolve `200` com a ficha no lugar certo e o conteúdo errado
 *
 * `captchaToken` NÃO vale para outro processo — medido: reusar em outro `id` devolve `200` com um
 * **novo `tokenDesafio` no corpo**, no lugar onde a ficha deveria estar. Quem só olha o status HTTP
 * grava "processo não encontrado" para um processo que existe. É a mesma família de defeito que o
 * `txaInfraValidacao` do eproc produz, e por isso {@see self::desafioPendente()} existe e devolve
 * `retry`, nunca veredito.
 *
 * ## O captcha, e o solver
 *
 * `[a-z0-9]{6}`, imagem JPEG em base64. **2Captcha, não CapSolver** — mesma medição que
 * `EprocProvider` registra: no mesmo insumo o CapSolver come caractere e erra caixa. Aqui a caixa
 * nem importa (a origem aceita minúsculas), mas o caractere comido importa.
 *
 * ## 🔴 Saída RESIDENCIAL, e é obrigatória
 *
 * `403` de 919 bytes do CloudFront em TODO caminho, de qualquer IP de datacenter — inclusive da
 * nossa saída BR na Oracle (AS31898). Não é país, é ASN. Pelo IPRoyal residencial os mesmos
 * caminhos devolvem `200`.
 *
 * ⚠️ **Sessão pegajosa não é otimização.** Sem `_session-`, cada conexão sai por um nó diferente e
 * ~1 em 3 devolve `504` do PRÓPRIO proxy. Uma consulta são três chamadas: sem sessão fixa, a
 * chance de as três passarem é pequena. Por isso {@see self::sessao()} nasce uma vez por consulta
 * e {@see self::tentar()} troca de nó — não só repete a chamada — quando o nó morre.
 */
class PjeConsultaApiProvider implements ConsultaProvider
{
    /** Nós residenciais queimam; trocar de nó é a correção, repetir no mesmo não é. */
    private const TENTATIVAS_POR_CHAMADA = 4;

    /** Sessão pegajosa da consulta em curso. Nasce em `consultar()`, morre com ela. */
    private ?string $sessao = null;

    /**
     * 🔴 Também é identidade para o Anubis (TRT23): a `restriction` do passaporte inclui o
     * Accept-Language, medido em 2026-10-16. O `RenovadorAnubis` usa esta MESMA constante.
     */
    public const ACCEPT_LANGUAGE = 'pt-BR,pt;q=0.9';

    public const MSG_ANUBIS = 'O tribunal está exigindo a verificação anti-robô (Anubis); a renovação automática roda em seguida.';

    /** A origem devolveu o desafio do Anubis nesta consulta? Nasce em `consultar()`. */
    private bool $barradoPeloAnubis = false;

    public function __construct(
        private readonly FichaParser $parser = new FichaParser,
        private ?TwoCaptcha $solver = null,
        private ?PassaporteAnubis $passaporte = null,
    ) {}

    private function passaporte(): PassaporteAnubis
    {
        return $this->passaporte ??= app(PassaporteAnubis::class);
    }

    private function solver(): TwoCaptcha
    {
        return $this->solver ??= app(TwoCaptcha::class);
    }

    public function nome(): string
    {
        return 'pje_consulta_api';
    }

    /**
     * Teste de PORTA do botão manual (20/10/2026), nunca automático: UM GET em `dadosbasicos` com o
     * número zerado, pela mesma saída, cabeçalhos e passaporte da consulta. A origem valida o número
     * antes de procurar — `400 ARQ-033`, medido no TRT6 e no TRT9; rota inexistente é `404 ARQ-013`.
     * Prova que a API atende; não prova consulta. Sem retry nem captcha: no residencial cada volta é
     * banda paga. `bytes` = o que o curl viu (sem o TLS).
     *
     * @return array{estado: string, http: int, bytes: int, via: string}
     */
    public function porta(string $slug): array
    {
        $portal = $this->portalDe($slug);
        if ($portal === null) {
            return ['estado' => 'CONFIGURACAO_INVALIDA', 'http' => 0, 'bytes' => 0, 'via' => 'nenhuma'];
        }
        $via = Egresso::para($portal['ponto'])->url() === null ? 'direto' : 'residencial';
        $numero = '0000000-00.0000.5.'.str_pad(preg_replace('/\D/', '', $portal['chave']), 2, '0', STR_PAD_LEFT).'.0000';
        $bytes = 0;
        $this->sessao = Str::random(12);

        try {
            $resposta = $this->cliente($portal, 0)
                ->withOptions(['on_stats' => function (TransferStats $stats) use (&$bytes) {
                    foreach (['size_download', 'size_upload', 'header_size', 'request_size'] as $medida) {
                        $bytes += (int) ($stats->getHandlerStat($medida) ?? 0);
                    }
                }])
                ->get($this->url($portal, 'processos/dadosbasicos/'.$numero));
        } catch (\Throwable $e) {
            // `402` do IPRoyal = saldo nosso acabou, não a origem.
            return ['estado' => str_contains($e->getMessage(), '402') ? 'SEM_SALDO_PROXY' : 'ERRO_REDE', 'http' => 0, 'bytes' => $bytes, 'via' => $via];
        } finally {
            $this->sessao = null;
        }

        $http = $resposta->status();
        $estado = match (true) {
            $http === 400 && $resposta->json('codigoErro') === 'ARQ-033' => 'PORTA_OK',
            $http === 200 && DesafioAnubis::ehDesafio($resposta->body()) => 'BLOQUEADO',
            in_array($http, [401, 403, 429], true) => 'BLOQUEADO',
            $http >= 500 => 'ERRO_REDE',
            default => 'CONTRATO_ALTERADO',
        };

        return ['estado' => $estado, 'http' => $http, 'bytes' => $bytes, 'via' => $via];
    }

    /**
     * @param  string  $slug  `pje-consulta-api/{tribunal}/{grau}` — ex.: `pje-consulta-api/trt2/primeiro-grau`
     * @param  array{processo?: ?string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $portal = $this->portalDe($slug);

        if ($portal === null) {
            return $this->falha('Tribunal sem portal `pje-consulta-api` configurado.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?: null;

        if ($numero === null) {
            // 🔴 Esta origem NÃO busca por parte, e isso é medido, não presumido:
            // `/processos/consultaterceiros` aceita `cpfParte`/`cnpjParte`/`oabAdvProcesso`, mas
            // devolve `400 SJT-004 "Token de autenticação não informado"` sem login, e a rota do
            // SPA tem `canActivate`. Aceitar documento aqui prometeria descoberta que não existe.
            return $this->falha('A consulta ao PJe da Justiça do Trabalho precisa do número do processo.');
        }

        // Uma sessão de saída para as TRÊS chamadas. Ver o cabeçalho da classe.
        $this->sessao = Str::random(12);
        $this->barradoPeloAnubis = false;

        try {
            $resposta = $this->consultarProcesso($portal, $numero);

            // 🔴 Desafio do Anubis no meio do caminho: nunca veredito. O passaporte já foi
            // invalidado em `tentar()`; o `pje:anubis-renovar` renova no próximo ciclo.
            return $this->barradoPeloAnubis
                ? $this->retry(self::MSG_ANUBIS, $resposta->price ?? 0.0)
                : $resposta;
        } finally {
            $this->sessao = null;
        }
    }

    /** @param array{base: string, grau: int, via_proxy_residencial: bool, ponto: string, chave: string, anubis: bool} $portal */
    private function consultarProcesso(array $portal, string $numero): RespostaProvider
    {
        $basicos = $this->dadosBasicos($portal, $numero);

        if ($basicos === null) {
            return $this->falha('O PJe não respondeu à identificação do processo.');
        }

        // `204`, ou `200` com lista vazia: o processo não está NESTE tribunal e neste grau. Fecha
        // aqui, ANTES de comprar captcha — é o que faz a consulta errada custar R$ 0,00.
        if ($basicos === []) {
            return $this->vazio('Este processo não consta no acervo deste tribunal.', 0.0);
        }

        // 🔴 O `dadosbasicos` é NACIONAL: qualquer host de TRT resolve o número de qualquer outro
        // e devolve `200` com o `id` do tribunal DONO. A ficha, não — medido: pedir a ficha do
        // `0000522-87.2016.5.12.0040` ao TRT2 devolve `404 CPU-003 "Processo não encontrado"`,
        // depois de o captcha já ter sido comprado.
        //
        // A origem diz onde ele mora em `integracaoExterna`. Sem esta checagem, toda consulta a
        // número de outra região viraria R$ 0,015 jogados fora e um `retry` que parece falha nossa.
        if (($dono = $this->donoExterno($basicos)) !== null) {
            return $this->vazio("Este processo não é deste tribunal — o acervo dele é do {$dono}.", 0.0);
        }

        $id = (int) ($basicos['id'] ?? 0);

        if ($id === 0) {
            return $this->retry('O PJe identificou o processo sem devolver o endereço da ficha.', 0.0);
        }

        $desafio = $this->captcha($portal, $id);

        if ($desafio === null) {
            return $this->retry('O PJe não entregou o código de confirmação.', 0.0);
        }

        $resposta = $this->solver()->resolverImagem($desafio['imagem'], [
            // A origem aceita minúscula para maiúscula — medido no eproc da mesma família de
            // captcha, e confirmado aqui: nenhum solver acerta caixa, e não precisa.
            'case' => false,
        ]);

        if ($resposta === null) {
            // Nunca chutar: o palpite errado devolve `200` com desafio novo, indistinguível de
            // ausência para quem não lê o corpo — e teria custado o token do mesmo jeito.
            return $this->retry('Não foi possível resolver o código de confirmação do PJe.', 0.0);
        }

        $ficha = $this->fichaCompleta($portal, $id, $desafio['token'], $resposta);

        if ($ficha === null) {
            return $this->retry('O PJe não respondeu à ficha do processo.');
        }

        if ($this->desafioPendente($ficha)) {
            // `retry`, NUNCA `nao_encontrado`: o `dadosbasicos` já provou que o processo existe.
            // Chamar isto de "nada consta" apagaria acervo do cliente — ver o cabeçalho da classe.
            return $this->retry('O PJe recusou o código de confirmação.');
        }

        $registro = $this->parser->ficha($ficha, $portal['grau']);

        if ($registro === []) {
            return $this->retry('O PJe respondeu num formato não reconhecido.');
        }

        return $this->sucesso([
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 1,
            'processos' => [$registro],
        ]);
    }

    // ------------------------------------------------------------------ os três saltos

    /**
     * Passo 1 — existe, e qual o `id`? Sem captcha e sem custo.
     *
     * Devolve o primeiro registro, `[]` quando o tribunal não tem o processo, `null` quando a
     * origem não respondeu. Os três desfechos são diferentes de propósito: `[]` é veredito da
     * origem, `null` é falha nossa, e confundi-los transformaria indisponibilidade em "nada
     * consta".
     *
     * @param  array{base: string, grau: int, via_proxy_residencial: bool, ponto: string, chave: string, anubis: bool}  $portal
     * @return array<string, mixed>|null
     */
    private function dadosBasicos(array $portal, string $numero): ?array
    {
        $resposta = $this->tentar($portal, 'processos/dadosbasicos/'.$numero);

        if ($resposta === null) {
            return null;
        }

        if ($resposta->status() === 204) {
            return [];
        }

        $corpo = $resposta->json();

        if (! is_array($corpo)) {
            return null;
        }

        foreach ($corpo as $item) {
            if (is_array($item) && ($item['id'] ?? null) !== null) {
                return $item;
            }
        }

        return [];
    }

    /**
     * O TRT a que o processo pertence, quando NÃO é o que estamos consultando.
     *
     * `integracaoExterna` só aparece quando o processo é de outra região — o host dono responde
     * o mesmo registro sem esse bloco. É declaração da própria origem, e por isso vale mais que
     * derivar o segmento `5.NN` do número: quem responde sobre o acervo é o tribunal.
     *
     * @param  array<string, mixed>  $basicos
     */
    private function donoExterno(array $basicos): ?string
    {
        $externa = $basicos['integracaoExterna'] ?? null;

        if (! is_array($externa)) {
            return null;
        }

        return trim((string) ($externa['nomeOrgao'] ?? '')) ?: null;
    }

    /**
     * Passo 2 — o desafio para ESTE processo.
     *
     * @param  array{base: string, grau: int, via_proxy_residencial: bool, ponto: string, chave: string, anubis: bool}  $portal
     * @return array{token: string, imagem: string}|null
     */
    private function captcha(array $portal, int $id): ?array
    {
        $resposta = $this->tentar($portal, 'captcha', ['idProcesso' => $id]);

        if ($resposta === null) {
            return null;
        }

        $corpo = $resposta->json();
        $token = trim((string) ($corpo['tokenDesafio'] ?? ''));
        $imagem = trim((string) ($corpo['imagem'] ?? ''));

        return $token !== '' && $imagem !== '' ? ['token' => $token, 'imagem' => $imagem] : null;
    }

    /**
     * Passo 3 — a ficha, endereçada pelo `id` e não pelo número.
     *
     * ⚠️ Pelo NÚMERO a origem devolve `500 ARQ-505 "Tipo de argumento inválido"`. O `id` é interno
     * do tribunal e sai do passo 1 — é por isso que os três saltos não podem virar dois.
     *
     * @param  array{base: string, grau: int, via_proxy_residencial: bool, ponto: string, chave: string, anubis: bool}  $portal
     * @return array<string, mixed>|null
     */
    private function fichaCompleta(array $portal, int $id, string $token, string $resposta): ?array
    {
        $http = $this->tentar($portal, 'processos/'.$id, [
            'tokenDesafio' => $token,
            'resposta' => $resposta,
        ]);

        if ($http === null) {
            return null;
        }

        $corpo = $http->json();

        return is_array($corpo) ? $corpo : null;
    }

    /**
     * O corpo é um desafio novo em vez da ficha?
     *
     * 🔴 É a checagem que separa "código recusado" de "processo não existe". Sem ela, um captcha
     * errado vira resposta negativa gravada no acervo do cliente.
     *
     * @param  array<string, mixed>  $ficha
     */
    private function desafioPendente(array $ficha): bool
    {
        return trim((string) ($ficha['tokenDesafio'] ?? '')) !== '';
    }

    // ------------------------------------------------------------------ HTTP

    /**
     * Uma chamada, com TROCA DE NÓ a cada tentativa.
     *
     * ⚠️ Repetir no mesmo nó não adianta: quando o `504` vem do próprio proxy
     * (`X-Response-Origin: proxy-server`), o nó residencial é que não alcança a origem. Por isso a
     * sessão é reconstruída a cada volta — é o retry POR NÓ que o doc exige, e não um retry por
     * status.
     *
     * `403` não entra no laço: é veredito de borda, e insistir só queima banda residencial, que é
     * cobrada por GB.
     *
     * @param  array{base: string, grau: int, via_proxy_residencial: bool, ponto: string, chave: string, anubis: bool}  $portal
     * @param  array<string, mixed>  $query
     */
    private function tentar(array $portal, string $caminho, array $query = []): ?Response
    {
        for ($i = 0; $i < self::TENTATIVAS_POR_CHAMADA; $i++) {
            try {
                $resposta = $this->cliente($portal, $i)->get($this->url($portal, $caminho), $query);
            } catch (\Throwable) {
                continue;
            }

            // Anubis: `200` em HTML no lugar do JSON. Repetir não adianta — o desafio volta igual.
            if ($portal['anubis'] && $resposta->successful() && DesafioAnubis::ehDesafio($resposta->body())) {
                $this->passaporte()->invalidar($portal['chave']);
                $this->barradoPeloAnubis = true;

                return null;
            }

            if ($resposta->successful() || $resposta->status() === 204) {
                return $resposta;
            }

            if ($resposta->status() === 403) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param  array{base: string, grau: int, via_proxy_residencial: bool, ponto: string, chave: string, anubis: bool}  $portal
     * @param  int  $tentativa  entra na sessão pegajosa: nó novo a cada volta
     */
    private function cliente(array $portal, int $tentativa)
    {
        $http = Http::timeout((int) config('consultas.providers.pje_consulta_api.timeout', 45))
            ->withHeaders([
                // 🔴 O grau é CABEÇALHO, não caminho. Os dois graus moram no mesmo host, e trocar
                // este número é a diferença entre a Vara e o Gabinete do Desembargador. Sem ele a
                // origem assume o 1º grau e o 2º grau viraria `204` — "nada consta" num acervo
                // que responde.
                'X-Grau-Instancia' => (string) $portal['grau'],
                'Content-type' => 'application/json',
                // ⚠️ User-Agent de NAVEGADOR REAL, e não é zelo: o UA padrão do Chromium headless
                // (`HeadlessChrome`) leva `403` do AWS WAF pelo MESMO IP residencial em que o
                // `curl` passa. Medido em 2026-09-02.
                'User-Agent' => (string) config('consultas.providers.pje_consulta_api.user_agent'),
                'Accept-Language' => self::ACCEPT_LANGUAGE,
                // O SPA sempre chama a API a partir da própria página. Regra de borda que confere
                // origem recusa requisição sem isto.
                'Referer' => $portal['base'].'/consultaprocessual/',
            ]);

        // Passaporte do Anubis (portal com `anubis: true`). Sem ele, tenta assim mesmo: se o
        // tribunal tirou o Anubis, nada trava; se não tirou, `tentar()` reconhece o desafio.
        if ($portal['anubis'] && ($cookie = $this->passaporte()->cookie($portal['chave'])) !== null) {
            $http = $http->withHeaders(['Cookie' => $cookie]);
        }

        // Saída residencial com sessão pegajosa por tentativa (nó novo a cada volta) — declarada
        // pelo `via_proxy_residencial` do portal e resolvida em App\Support\Egresso.
        return Egresso::para($portal['ponto'], $this->sessao.$tentativa)->aplicar($http);
    }

    /** @param array{base: string, grau: int, via_proxy_residencial: bool, ponto: string, chave: string, anubis: bool} $portal */
    private function url(array $portal, string $caminho): string
    {
        return $portal['base'].'/pje-consulta-api/api/'.ltrim($caminho, '/');
    }

    // ------------------------------------------------------------------ config

    /** @return array{base: string, grau: int, via_proxy_residencial: bool, ponto: string, chave: string, anubis: bool}|null */
    private function portalDe(string $slug): ?array
    {
        $partes = explode('/', trim($slug, '/'));

        if (count($partes) < 3 || $partes[0] !== 'pje-consulta-api') {
            return null;
        }

        $portal = config("consultas.providers.pje_consulta_api.portais.{$partes[1]}");

        if (! is_array($portal) || ($base = (string) ($portal['url'] ?? '')) === '') {
            return null;
        }

        return [
            'base' => rtrim($base, '/'),
            'grau' => $partes[2] === 'segundo-grau' ? 2 : 1,
            'via_proxy_residencial' => (bool) ($portal['via_proxy_residencial'] ?? true),
            // Ponto de egresso = chave da fonte (`trt15_pje_consulta_api_primeiro_grau`).
            'ponto' => $partes[1].'_pje_consulta_api_'.str_replace('-', '_', $partes[2]),
            'chave' => $partes[1],
            'anubis' => (bool) ($portal['anubis'] ?? false),
        ];
    }

    // ------------------------------------------------------------------ respostas

    /** @param array<string, mixed> $data */
    private function sucesso(array $data): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [$data]], billable: false, price: $this->custoCaptcha());
    }

    private function vazio(string $mensagem, ?float $custo = null): RespostaProvider
    {
        return new RespostaProvider(
            'nao_encontrado',
            200,
            ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0]]],
            $mensagem,
            billable: false,
            price: $custo ?? $this->custoCaptcha(),
        );
    }

    private function retry(string $mensagem, ?float $custo = null): RespostaProvider
    {
        return new RespostaProvider('retry', 200, [], $mensagem, billable: false, price: $custo ?? $this->custoCaptcha());
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0.0);
    }

    /**
     * O que a consulta custou do NOSSO caixa.
     *
     * 🔴 **Um captcha por PROCESSO** — o `captchaToken` não reusa entre processos, medido. Uma
     * varredura de 10 processos custa 10 tokens, e é o número que a escada de preço precisa
     * enxergar. Declarado mesmo quando a ficha não vem: o token foi comprado do mesmo jeito.
     *
     * O `nao_encontrado` do passo 1 é a exceção — ali nada foi comprado, e ele passa `0.0`.
     */
    private function custoCaptcha(): float
    {
        return (float) config('consultas.providers.pje_consulta_api.custo_captcha', 0.015);
    }
}
