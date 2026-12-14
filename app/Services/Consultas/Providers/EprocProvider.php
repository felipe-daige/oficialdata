<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\FichaParser;
use App\Services\Consultas\Eproc\ParteConsultada;
use App\Support\Egresso\Egresso;
use App\Support\Oab;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * eproc lido direto da consulta pública, por HTTP — R$ 0,00 de origem, um captcha por consulta.
 *
 * ## Por que existe, e por que não é mais uma porta do `EsajProvider`
 *
 * O `EsajProvider` já fala com UM eproc: a `consulta_unificada` do TJSP, que é uma instalação
 * atípica (Turnstile, `instancias` com códigos próprios, 10 eventos e ponto final). O eproc
 * PADRÃO — o que roda em TRF6, TJAC, TJRJ, TJMG, TJSC, STM e nos militares — é outro contrato:
 * captcha de imagem embutido, `externo_controlador.php`, e a trilha INTEIRA disponível.
 * Pendurar o segundo no primeiro faria o TJSP decidir o desenho de mais oito tribunais.
 *
 * ## Medido em 2026-09-02 no TRF6 (`eproc1g.trf6.jus.br`), via proxy BR
 *
 * | eixo | resultado |
 * |---|---|
 * | por número | ficha + **79 eventos, do 1 ao 79, sem buraco** |
 * | por CNPJ | relação com **61 processos**, cada linha com o `hash` da ficha |
 * | documento | `acessar_documento_publico` responde `200` **sem login** |
 *
 * 🔴 **Por que isto importa mais que o número:** a fonte PJe do TRF6, que está no ar, devolve
 * `nao_encontrado` para processo NATIVO do TRF6 — 0 de 3 no censo, contra 2 de 2 nos herdados do
 * TRF1. E o DJEN mostra **232 de 250** publicações do TRF6 saindo pelo eproc. A fonte que
 * temos hoje responde "não consta" para a maioria do acervo.
 *
 * ## O captcha
 *
 * Vem como `data:image/png;base64` DENTRO do `divInfraCaptcha` — não há endpoint de imagem para
 * chamar. Some com a sessão, então extrair, resolver e postar têm de compartilhar o pote de
 * cookies.
 *
 * 🔴 **2Captcha, não CapSolver.** Medido no mesmo insumo: para `Tnaa` o CapSolver devolveu `naa`
 * (comeu um caractere) e para `4aKJ` devolveu `4akj`; o 2Captcha devolveu `tnaa` em 5,3 s. É a
 * mesma reprovação que `docs/provedores/tst/cndt-tst.md` já registrou para o captcha do PJe/TST.
 *
 * ✅ **E o que salva a caixa: o eproc NÃO valida maiúscula.** `tnaa` foi aceito para `Tnaa` — o
 * POST devolveu a ficha. Nenhum dos dois solvers acerta caixa nesta fonte; se um dia um eproc
 * validar, esta fonte para de funcionar e {@see self::erroDeValidacao()} é quem vai dizer isso em
 * voz alta, em vez de virar "nada consta".
 *
 * ## A armadilha do erro invisível
 *
 * Captcha errado devolve **`200` com o formulário de volta**, e a razão fica escondida em
 * `<textarea id="txaInfraValidacao" style="display:none">Código da imagem (captcha) incorreto.</textarea>`.
 * Quem não ler esse textarea lê a resposta como "processo não existe" — o desfecho que um produto
 * de prazo não pode produzir.
 *
 * ## O charset
 *
 * A origem entrega **latin-1 de verdade** (`charset=iso-8859-1`, e `mb_check_encoding(…, 'UTF-8')`
 * é `false`). Ler como UTF-8 não estoura: o `preg_replace('/\s+/u')` do parser devolve `null` e o
 * campo vira string vazia — some TODO evento com acento, em silêncio. Medido: 12 eventos de 79
 * sobrevivem sem a conversão. Por isso {@see self::corpo()} converte antes de qualquer parse.
 *
 * ## O que muda por instalação, medido no TJRJ (2026-09-17)
 *
 * Três chaves de `portais.{tribunal}.{caderno}`, todas desligadas por padrão — nenhum portal que já
 * funciona muda de comportamento:
 *
 * - **`captcha: turnstile`** — o `divInfraCaptcha` traz Cloudflare Turnstile no lugar da imagem, e
 *   o formulário não tem `txtInfraCaptcha`. O token vai em `cf-turnstile-response`, resolvido SEM
 *   proxy (o do TJRJ não amarra o token ao IP, ao contrário do da unificada do TJSP).
 * - **`fixar_no`** — o host resolve para vários nós do balanceador e nem todos atendem a consulta
 *   pública. No TJRJ, dois de três respondem `403` de 199 bytes a TUDO, direto ou pelo proxy
 *   residencial. O nó que serve o formulário é fixado para o POST e as fichas da mesma consulta.
 * - **`ficha_exige_sessao`** — o `hash` da linha só abre numa sessão que já passou pelo captcha
 *   (no TJMG abre sem cookie nenhum). Qualquer sessão serve, não só a da busca que o gerou: por
 *   isso a sessão fica guardada NESTA instância e a completação paga um token, não um por ficha.
 */
class EprocProvider implements ConsultaProvider
{
    /**
     * Sessões que passaram pelo captcha, por portal — só dos que declaram `ficha_exige_sessao`.
     *
     * Vivem na instância, e não em cache: o pote de cookies é objeto da consulta, e quem precisa
     * reusá-lo (`CompletarFichasProcessuaisJob`) usa o mesmo provider na fatia inteira.
     *
     * @var array<string, array{jar: CookieJar, portal: array<string, mixed>}>
     */
    private array $sessoes = [];

    /** Sessões descartáveis do transporte honesto, encerradas ao terminar a consulta. */
    private array $sessoesNavegador = [];

    /** Só a RELAÇÃO, sem abrir ficha — ver `EsajProvider::$somenteRelacao`. */
    private bool $somenteRelacao = false;

    /**
     * @param  (\Closure(string): list<string>)|null  $dns  os IPv4 de um host; injetável porque o teste não resolve DNS
     */
    public function __construct(
        private readonly FichaParser $parser = new FichaParser,
        private readonly ParteConsultada $parteConsultada = new ParteConsultada,
        private ?TwoCaptcha $solver = null,
        private ?CapSolver $capsolver = null,
        private ?\Closure $dns = null,
    ) {}

    /** O solver do Turnstile, resolvido tarde pelo mesmo motivo do de imagem. */
    private function capsolver(): CapSolver
    {
        return $this->capsolver ??= app(CapSolver::class);
    }

    /**
     * O solver, resolvido tarde para o teste poder injetar o dele.
     *
     * 🔴 **2Captcha, e não CapSolver, é medição — não preferência.** No mesmo captcha o CapSolver
     * devolveu `naa` para `Tnaa` e `4akj` para `4aKJ`; o 2Captcha devolveu `tnaa`. Trocar aqui
     * sem remedir devolve esta fonte ao estado de "responde formulário e ninguém entende por quê".
     */
    private function solver(): TwoCaptcha
    {
        return $this->solver ??= app(TwoCaptcha::class);
    }

    public function nome(): string
    {
        return 'eproc';
    }

    /**
     * @param  string  $slug  `eproc/{tribunal}/{caderno}` — ex.: `eproc/trf6/primeiro-grau`
     * @param  array{processo?: ?string, documento?: ?string}  $params
     */
    /**
     * Envelopa `executar()` só para carimbar a parte consultada.
     *
     * É wrapper, e não uma linha em cada `return`, porque `executar()` sai por sete caminhos
     * diferentes (ficha endereçada, ficha na sessão, um processo, relação, fallback público…) e
     * qualquer um esquecido devolveria a coluna vazia em silêncio — que é exatamente o defeito que
     * isto conserta.
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        try {
            $resposta = str_starts_with($slug, 'eproc/tjto/')
                ? app(TjtoEprocProvider::class)->consultar($slug, $params)
                : $this->executar($slug, $params);
        } finally {
            foreach (array_keys($this->sessoesNavegador) as $sessao) {
                app(\App\Services\Consultas\Eproc\NavegadorTransporte::class)->fechar($sessao);
            }
            $this->sessoesNavegador = [];
        }
        $alvoNome = trim((string) ($params['alvo_nome'] ?? ''));

        if ($alvoNome === '' || ! isset($resposta->raw['data'][0]['processos'])) {
            return $resposta;
        }

        $raw = $resposta->raw;

        foreach ($raw['data'][0]['processos'] as &$processo) {
            if (! is_array($processo)) {
                continue;
            }

            // Já veio da origem (não é o caso do eproc hoje)? A origem manda; não sobrescrever.
            if (trim((string) ($processo['parte_consultada'] ?? '')) !== '') {
                continue;
            }

            if (($achado = $this->parteConsultada->resolver($processo, $alvoNome)) !== null) {
                [$processo['parte_consultada'], $processo['parte_consultada_polo']] = $achado;
            }
        }
        unset($processo);

        // 🔴 Reconstruir o DTO copia TODOS os campos, não só os quatro do começo: `paginas`
        // alimenta a expansão paga do `FontePaginada` e `origemRespondeu` alimenta o breaker de
        // saúde. Perder qualquer um dos dois aqui seria dano invisível — nada falharia, a página 2
        // simplesmente deixaria de existir e a origem pareceria muda.
        return new RespostaProvider(
            $resposta->status, $resposta->httpCode, $raw, $resposta->mensagem,
            billable: $resposta->billable, price: $resposta->price,
            paginas: $resposta->paginas, origemRespondeu: $resposta->origemRespondeu,
        );
    }

    private ?int $fichasRestantesNominais = null;

    private function executar(string $slug, array $params): RespostaProvider
    {
        $portal = $this->portalDe($slug);

        if ($portal === null) {
            return $this->falha('Tribunal sem portal eproc configurado.');
        }
        if (! $portal['habilitado']) {
            return $this->falha('A consulta deste grau ainda não está habilitada. Consulte o portal oficial.');
        }

        // Origem que só fala com a saída residencial: sem ela, toda requisição levaria `403` do
        // balanceador. Recusar aqui poupa a requisição E o token de captcha que viria depois.
        if (Egresso::para($portal['ponto'], $portal['proxy_sessao'])->recusa()) {
            return $this->falha('A consulta a este tribunal exige a saída residencial, que está desligada.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?: null;
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? '')) ?: null;
        $this->somenteRelacao = (bool) ($params['somente_relacao'] ?? false);
        $this->fichasRestantesNominais = null;
        $nome = trim((string) ($params['nome_parte'] ?? ''));
        if ($nome !== '' && ! $portal['busca_nome']) {
            return $this->falha('A busca por nome não foi homologada neste portal eproc.');
        }
        if ($nome !== '' && (mb_strlen($nome) > 200 || count(preg_split('/\s+/', $nome)) < 2)) {
            return $this->falha('Informe o nome completo da parte.');
        }

        // ═══ Ficha endereçada: o caminho SEM captcha ═══
        //
        // A linha da relação traz um `hash` próprio, e ele abre a ficha FORA da sessão da busca
        // (medido em 2026-09-16 no TJMG: hash de dois dias antes, sem cookie, `200` com a capa
        // inteira em 0,7 s). É o que permite completar depois, de graça, o que o teto de fichas da
        // busca deixou só com a linha — ver `CompletarFichasProcessuaisJob`.
        if (($endereco = trim((string) ($params['ficha_url'] ?? ''))) !== '') {
            $original = $endereco;
            if (preg_match('~^https?://~i', $endereco)) {
                // Ficha descoberta na segunda porta precisa voltar ÀQUELA porta na completação.
                // Só aceitamos hosts/caminhos já configurados: endereço persistido não é licença
                // para a aplicação consultar um destino arbitrário.
                $destinos = [$portal];
                if ($portal['fallback_publico'] !== null) {
                    $destinos[] = array_replace($portal, $portal['fallback_publico']);
                }
                $encontrado = false;
                foreach ($destinos as $destino) {
                    $prefixo = $this->url($destino, '');
                    if (str_starts_with($endereco, $prefixo.'externo_controlador.php?acao=processo_seleciona_publica')) {
                        $portal = $destino;
                        $endereco = substr($endereco, strlen($prefixo));
                        $encontrado = true;
                        break;
                    }
                }
                if (! $encontrado) {
                    return $this->falha('Endereço de ficha fora dos portais oficiais configurados.');
                }
            }
            $resposta = $portal['ficha_exige_sessao']
                ? $this->fichaNaSessao($portal, $endereco, $numero)
                : $this->fichaEnderecada($portal, $endereco);
            if ($resposta->status !== 'sucesso') {
                return $resposta;
            }
            $raw = $resposta->raw;
            $registro = $raw['data'][0]['processos'][0] ?? [];
            if ($numero !== null && preg_replace('/\D/', '', (string) ($registro['processo'] ?? '')) !== $numero) {
                return $this->retry('A ficha não corresponde ao processo solicitado.', $resposta->price ?? 0.0);
            }
            $raw['data'][0]['processos'][0]['ficha_url'] = $original;

            return new RespostaProvider('sucesso', $resposta->httpCode, $raw, billable: false, price: $resposta->price);
        }

        // Terceiro eixo: a carteira do advogado, pelo `txtStrOAB` do mesmo formulário. OAB mal
        // escrita é recusada AQUI — no portal ela viraria "Nenhum registro" depois de pagar o captcha.
        $oab = null;
        if (($oabInformada = trim((string) ($params['oab'] ?? ''))) !== '') {
            if (($lida = Oab::de($oabInformada)) === null) {
                return $this->falha('OAB inválida: informe a UF e o número da inscrição.');
            }
            $oab = $lida->paraEproc();
        }

        if ($numero === null && $documento === null && $oab === null && $nome === '') {
            return $this->falha('A consulta ao eproc precisa do número do processo, do CPF/CNPJ da parte ou da OAB do advogado.');
        }

        $chave = $numero !== null && $portal['chave_habilitada']
            ? trim((string) ($params['eproc_chave'] ?? '')) : '';

        $resposta = $this->buscarNaOrigem($portal, $numero, $documento, $chave, $oab, $nome);

        // Outra porta OFICIAL, com sessão própria. Não tenta outra origem para um resultado
        // válido (inclusive ausência), nem repassa a chave a um host diferente.
        if ($resposta->status === 'retry' && $portal['fallback_publico'] !== null) {
            $fallback = array_replace($portal, $portal['fallback_publico'], ['fallback_publico' => null]);
            $alternativa = $this->buscarNaOrigem($fallback, $numero, $documento, oab: $oab, nome: $nome);
            $raw = $alternativa->raw;
            if (isset($raw['data'][0]['processos'])) {
                foreach ($raw['data'][0]['processos'] as &$processo) {
                    if (! empty($processo['ficha_url'])) {
                        $processo['ficha_url'] = $this->url($fallback, $processo['ficha_url']);
                    }
                }
                unset($processo);
            }

            return new RespostaProvider(
                $alternativa->status, $alternativa->httpCode, $raw,
                $alternativa->mensagem, billable: false,
                price: ($resposta->price ?? 0) + ($alternativa->price ?? 0),
            );
        }

        return $resposta;
    }

    /** Formulário, captcha e POST — a consulta que gasta um token. */
    private function buscarNaOrigem(array $portal, ?string $numero, ?string $documento, string $chave = '', ?string $oab = null, string $nome = ''): RespostaProvider
    {
        // Um pote por consulta: o captcha é preso à sessão, e a ficha e o documento que vêm depois
        // só abrem dentro dela. Ver o cabeçalho da classe.
        $jar = parse_url($portal['base'], PHP_URL_HOST) === 'eprocwebcon.tjsc.jus.br'
            ? new \App\Services\Consultas\Eproc\TjscCookieJar
            : new CookieJar;

        [$portal, $formulario] = $this->formulario($portal, $jar);

        if ($formulario === null) {
            return $this->falha('O eproc não respondeu ao formulário de consulta.');
        }

        // TRF2: nomes sorteados a cada carga. Casar pelo rótulo ANTES de comprar captcha; campo que
        // não casa não vira POST com nome adivinhado.
        $mapa = null;
        if ($portal['campos_sorteados']) {
            $mapa = \App\Services\Consultas\Eproc\CamposSorteados::mapear($this->corpo($formulario));
            if ($mapa === null) {
                return $this->falha('O formulário do eproc mudou: um campo de busca não foi reconhecido pelo rótulo.');
            }
        }

        $captcha = $this->resolverCaptcha($portal, $this->corpo($formulario));

        if ($captcha === null) {
            // Sem token não se chuta: postar em branco devolve o mesmo `200` de captcha errado, e
            // aí gastaríamos uma chamada para produzir uma resposta indistinguível de ausência.
            return $this->falha('Não foi possível resolver o código de confirmação do eproc.');
        }

        $custo = $this->custoCaptcha($portal);
        $resposta = $this->buscar($portal, $jar, $captcha, $numero, $documento, $chave, $oab, $nome, $mapa);

        if ($resposta === null || ! $resposta->successful()) {
            return $this->retry('O eproc não respondeu à consulta.', $custo);
        }

        $html = $this->corpo($resposta);

        if (($erro = $this->erroDeValidacao($html)) !== null) {
            if ($chave !== '') {
                // Chave opcional recusada não impede o acompanhamento público. Nunca expor a
                // mensagem bruta desta tentativa: a origem pode repetir a credencial nela.
                $publica = $this->buscarNaOrigem($portal, $numero, null);

                return new RespostaProvider(
                    $publica->status, $publica->httpCode, $publica->raw,
                    $publica->mensagem, billable: false, price: $custo + ($publica->price ?? 0),
                );
            }

            // `retry`, NUNCA `nao_encontrado`: o processo pode existir e nós é que não passamos na
            // porta. Chamar isto de "nada consta" apagaria acervo do cliente.
            return $this->retry($erro, $custo);
        }

        if ($portal['ficha_exige_sessao']) {
            $this->sessoes[$portal['chave']] = ['jar' => $jar, 'portal' => $portal];
        }

        if ($numero === null && $documento === null && $oab === null && $nome !== '') {
            return $this->porNome($portal, $jar, $html, $custo);
        }

        $resultado = $numero !== null
            ? $this->umProcesso($portal, $jar, $html, $custo)
            : $this->relacao($portal, $jar, $html, $custo);

        if ($numero !== null && $resultado->status === 'sucesso'
            && preg_replace('/\D/', '', (string) ($resultado->raw['data'][0]['processos'][0]['processo'] ?? '')) !== $numero) {
            $resultado = $this->retry('O eproc não confirmou o número do processo solicitado.', $custo);
        }

        if ($chave !== '' && $resultado->status !== 'sucesso') {
            $publica = $this->buscarNaOrigem($portal, $numero, null);

            return new RespostaProvider($publica->status, $publica->httpCode, $publica->raw,
                $publica->mensagem, billable: false, price: $custo + ($publica->price ?? 0));
        }

        if ($chave !== '' && $resultado->status === 'sucesso') {
            $raw = $resultado->raw;
            $registro = $raw['data'][0]['processos'][0];
            $raw['data'][0]['chave_ampliou_historico'] = ! isset($registro['janela_movimentacoes'])
                && (int) ($registro['eventos_janela']['visiveis'] ?? 0) > 0;

            return new RespostaProvider('sucesso', $resultado->httpCode, $raw, billable: false, price: $custo);
        }

        return $resultado;
    }

    // ------------------------------------------------------------------ desfechos

    /**
     * A ficha aberta pelo endereço que a relação já publicou — sem formulário e sem captcha.
     *
     * Custo zero de provedor: nada é resolvido no 2Captcha, então `price` fica em 0 e nenhum
     * caminho de cobrança é acionado. Falhar aqui é inofensivo — o processo continua com a linha
     * que já tinha, e a próxima tentativa (ou a varredura, se ele for monitorado) refaz.
     */
    private function fichaEnderecada(array $portal, string $endereco): RespostaProvider
    {
        return $this->fichaNoPote($portal, new CookieJar, $endereco)
            ?? $this->retry('O eproc não respondeu à ficha do processo.', 0.0);
    }

    /**
     * A ficha endereçada no portal que só a abre numa sessão que passou pelo captcha (TJRJ).
     *
     * Com sessão guardada, é a mesma leitura gratuita do TJMG. Sem ela — ou quando a origem
     * devolve o FORMULÁRIO no lugar da ficha, que é a sessão expirando —, a ficha sai pela busca
     * por número: um token, e a sessão nova fica para as próximas fichas da fatia.
     *
     * ⚠️ Sem o número não há como abrir sessão sem inventar uma busca, e a resposta é `retry` antes
     * de qualquer requisição. O job sempre manda o número; quem não mandar não gasta nada.
     */
    private function fichaNaSessao(array $portal, string $endereco, ?string $numero): RespostaProvider
    {
        if (($sessao = $this->sessoes[$portal['chave']] ?? null) !== null) {
            $resposta = $this->pegar($sessao['portal'], $endereco, $sessao['jar']);

            if ($resposta === null) {
                return $this->retry('O eproc não respondeu à ficha do processo.', 0.0);
            }

            if (! $this->pedeCaptcha($this->corpo($resposta))) {
                return $this->fichaNoPote($sessao['portal'], $sessao['jar'], $endereco, $resposta)
                    ?? $this->retry('O eproc não respondeu num formato reconhecido.', 0.0);
            }

            unset($this->sessoes[$portal['chave']]);
        }

        if ($numero === null) {
            return $this->retry('A ficha deste tribunal só abre numa sessão que passou pelo captcha, e o número do processo não veio.', 0.0);
        }

        $resposta = $this->buscarNaOrigem($portal, $numero, null);

        if ($resposta->status !== 'sucesso') {
            return $resposta;
        }

        $data = $resposta->raw['data'][0];
        $data['processos'][0] += ['ficha_url' => $endereco];

        return $this->sucesso($data, (float) $resposta->price);
    }

    /**
     * Lê a ficha num pote de cookies já decidido. `null` quando a origem não entregou ficha.
     *
     * O endereço volta no registro para o acervo NÃO o perder: a ficha não o traz, e sem ele aqui a
     * gravação sobrescreveria o `extras` com uma versão sem `ficha_url` — a próxima leitura desta
     * ficha voltaria a custar um captcha.
     */
    private function fichaNoPote(array $portal, CookieJar $jar, string $endereco, ?Response $resposta = null): ?RespostaProvider
    {
        $resposta ??= $this->pegar($portal, $endereco, $jar);

        if ($resposta === null) {
            return null;
        }

        $html = $this->corpo($resposta);

        if (($erro = $this->erroDeValidacao($html)) !== null) {
            return $this->retry($erro, 0.0);
        }

        $ficha = $this->fichaDe($portal, $jar, $html);

        if ($ficha === []) {
            return $this->retry('O eproc não respondeu num formato reconhecido.', 0.0);
        }

        return $this->sucesso([
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 1,
            'processos' => [$ficha + ['ficha_url' => $endereco]],
        ], 0.0);
    }

    /** A página que a origem devolve é o formulário do captcha, não o que foi pedido? */
    private function pedeCaptcha(string $html): bool
    {
        return str_contains($html, 'divInfraCaptcha');
    }

    /** A ficha de UM processo, com a trilha COMPLETA quando o portal a oferece. */
    private function umProcesso(array $portal, CookieJar $jar, string $html, float $custo): RespostaProvider
    {
        $ficha = $this->fichaDe($portal, $jar, $html);

        if ($ficha === []) {
            return $this->retry('O eproc não respondeu num formato reconhecido.', $custo);
        }

        return $this->sucesso([
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 1,
            'processos' => [$ficha],
        ], $custo);
    }

    /**
     * A ficha lida, com a trilha completa quando o portal a oferece.
     *
     * Um lugar só para a consulta por número e para as fichas da relação: a relação abria a ficha
     * sem apagar a janela, e o mesmo processo saía "10 últimos eventos" por um caminho e completo
     * pelo outro.
     *
     * @return array<string, mixed>
     */
    private function fichaDe(array $portal, CookieJar $jar, string $html): array
    {
        $ficha = $this->parser->ficha($this->comTodosOsEventos($portal, $jar, $html));

        // 🔴 O `FichaParser` rotula toda captura como `ultimos_10_eventos_publicos` — verdade na
        // porta do TJSP, que ele foi escrito para ler, e MENTIRA aqui quando o segundo salto
        // trouxe a lista inteira. Manter o rótulo faria `LinhaDoTempoProcesso` desenhar marco de
        // horizonte em trilha completa, e a API declarar decepado o que está inteiro.
        //
        // A convenção do produto é a AUSÊNCIA do campo (ver `Processo::extras` e o `unset` gêmeo
        // em `EsajProvider`), não um valor novo — quem consome já lê "sem declaração = completa".
        //
        // A sequência precisa começar em 1 E conter todos os eventos até o maior. Só começar
        // em 1 não prova integralidade: podem existir atos omitidos no meio. Sem isso, a janela
        // continua declarada — errar para o lado de declarar janela a mais é seguro; a menos, não.
        if ((int) ($ficha['eventos_janela']['menor'] ?? 0) === 1
            && (int) ($ficha['eventos_janela']['visiveis'] ?? 0) === (int) ($ficha['eventos_janela']['maior'] ?? 0)) {
            unset($ficha['janela_movimentacoes']);
        } elseif ((int) ($ficha['eventos_janela']['visiveis'] ?? 0) > 10
            || (int) ($ficha['eventos_janela']['menor'] ?? 0) === 1) {
            $ficha['janela_movimentacoes'] = 'eventos_publicos_parciais';
        }

        return $ficha;
    }

    /**
     * A relação por documento da parte.
     *
     * A lista traz só número, autor e réu — no TJMG as colunas `Assunto` e `Último Evento` vêm
     * vazias da origem (conferido no HTML de 2026-09-14). Classe, órgão e trilha moram na ficha, e
     * as primeiras `max_fichas` são abertas aqui mesmo (ver `comFichas()`).
     */
    /** Nome pesquisa pessoas; todas as candidatas seguem como hipóteses, nunca identidade certa. */
    private function porNome(array $portal, CookieJar $jar, string $html, float $custo): RespostaProvider
    {
        preg_match_all('/href="(externo_controlador\.php\?acao=processo_consulta_nome_parte_publica[^"<>]+)"[^>]*>(.*?)<\/a>/is', $html, $links, PREG_SET_ORDER);
        $pessoas = [];
        foreach ($links as $link) {
            $url = html_entity_decode($link[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $id = (string) ($query['id_pessoa'] ?? '');
            if (ctype_digit($id)) {
                $pessoas[$id] = ['id' => $id, 'nome' => $this->texto($link[2]), 'url' => $url];
            }
        }
        if ($pessoas === []) {
            // Só o marcador de ausência conhecido pode produzir vazio.
            return $this->relacao($portal, $jar, $html, $custo);
        }
        if (count($pessoas) > max(1, (int) config('consultas.providers.eproc.max_pessoas_nome', 5))) {
            return $this->retry('A busca encontrou muitos homônimos. Pesquise por CPF/CNPJ ou número do processo.', $custo);
        }
        $this->fichasRestantesNominais = $this->somenteRelacao ? 0 : max(1, (int) config('consultas.providers.eproc.max_fichas', 25));
        $processos = [];
        $truncadas = 0;
        foreach ($pessoas as $pessoa) {
            $pagina = $this->pegar($portal, $pessoa['url'], $jar);
            if ($pagina === null || ! $pagina->successful()) {
                return $this->retry('O eproc não respondeu à seleção da pessoa.', $custo);
            }
            $corpo = $this->corpo($pagina);
            if ($this->parser->reconhecida($corpo)) {
                if ($this->fichasRestantesNominais > 0) {
                    $this->fichasRestantesNominais--;
                    $resultado = $this->umProcesso($portal, $jar, $corpo, $custo);
                } else {
                    $ficha = $this->parser->ficha($corpo);
                    unset($ficha['ultimas_movimentacoes']);
                    $ficha['movimentacoes_nao_servidas'] = true;
                    $resultado = $this->sucesso(['processos' => [$ficha], 'fichas_truncadas' => 1], $custo);
                }
            } else {
                $resultado = $this->relacao($portal, $jar, $corpo, $custo);
            }
            if (! in_array($resultado->status, ['sucesso', 'nao_encontrado'], true)) {
                return $resultado;
            }
            $data = $resultado->raw['data'][0] ?? [];
            $truncadas += (int) ($data['fichas_truncadas'] ?? 0);
            foreach ($data['processos'] ?? [] as $processo) {
                $numero = (string) ($processo['processo'] ?? '');
                $processo['busca_nominal'] = true;
                $processo['identidade_confirmada'] = false;
                $processo['candidatos_nominais'] = array_values(array_map(fn ($p) => array_intersect_key($p, ['id' => true, 'nome' => true]), $pessoas));
                $processos[$numero] = $processo;
            }
        }
        if ($processos === []) {
            return $this->vazio('Nenhum processo das pessoas encontradas consta neste acervo.', $custo);
        }

        return $this->sucesso(['pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => count($processos),
            'fichas_truncadas' => $truncadas, 'busca_nominal' => true, 'processos' => array_values($processos)], $custo);
    }

    private function relacao(array $portal, CookieJar $jar, string $html, float $custo): RespostaProvider
    {
        $itens = $this->itensDaRelacao($html);

        if ($itens === []) {
            // Formulário, bloqueio e HTML desconhecido nunca certificam ausência de processos.
            // TJSC: mensagem medida no POST por CPF nos dois graus. Exigir o marcador
            // de resultado evita confundir texto de scripts ou instruções com uma busca vazia.
            if (preg_match('/<label\b[^>]*class="infraLabelTabelaNenhumRegistro"[^>]*>\s*Nenhum registro encontrado\.\s*<\/label>/iu', $html)) {
                return $this->vazio('Nenhum processo deste documento consta neste tribunal.', $custo);
            }
            $texto = Str::lower(Str::ascii($this->texto($html)));
            if (preg_match('/(?:nenhum processo (?:encontrado|localizado)|nao (?:foi|foram) encontrad[oa]s? (?:processos|registros))/', $texto)) {
                return $this->vazio('Nenhum processo deste documento consta neste tribunal.', $custo);
            }

            return $this->retry('O eproc não apresentou uma relação reconhecida de processos.', $custo);
        }

        $teto = $this->somenteRelacao ? 0 : max(1, (int) config('consultas.providers.eproc.max_fichas', 25));
        if ($this->fichasRestantesNominais !== null) {
            $teto = min($teto, $this->fichasRestantesNominais);
            $this->fichasRestantesNominais -= min($teto, count($itens));
        }

        return $this->sucesso([
            'pagina_atual' => 1,
            // A relação do eproc não pagina: a origem devolve tudo até o teto dela (1.000 no TJMG)
            // numa tela só. Quem declara o corte é a fonte, por `FonteTetoDeRelacao`.
            'paginas' => 1,
            'total_encontrado' => count($itens),
            // Quantas ficaram só com o que a LINHA trouxe. Nunca some em silêncio — é o que separa
            // "este processo não tem movimentação" de "não abrimos a ficha dele".
            'fichas_truncadas' => max(0, count($itens) - $teto),
            'processos' => $this->comFichas($portal, $jar, $itens, $teto),
        ], $custo);
    }

    /**
     * Abre a ficha dos primeiros `$teto` processos e devolve a trilha de cada um.
     *
     * 🔴 Existe porque sem ela a busca por documento entrega uma LISTA e nada mais. Achado no e2e
     * de 2026-09-15, no TJMG: "encontrou todos os processos, mas não achou nenhuma das
     * movimentações". A relação do eproc é índice; a história do processo mora na ficha, e a fonte
     * e-SAJ que fica ao lado na vitrine abre até 25 — dois cards vizinhos entregando coisas
     * diferentes sob o mesmo rótulo de "pesquisa processual".
     *
     * ⚠️ **Reusa o MESMO pote de cookies da relação** — é o caminho que foi medido pago uma vez só.
     * Medido depois, em 2026-09-16 no TJMG: o link da ficha abre também FORA da sessão (`hash` de
     * dois dias antes, sem cookie nenhum: `200` com a capa inteira, 0,7 s). O `hash` preso à
     * sessão é o dos DOCUMENTOS do evento (ver `FichaParser::eventos()`), não o da ficha.
     *
     * 🔴 **O drill é TETADO.** Uma parte grande tem 1.000 processos no TJMG: sem teto, uma consulta
     * viraria mil requisições a um servidor público gratuito — a forma mais rápida de ganhar um WAF
     * e perder a fonte para todos os clientes.
     *
     * Ficha que falha sozinha não derruba a relação: o número, o autor e o réu já vieram da linha,
     * e a próxima varredura tenta de novo. Trocar um resultado parcial por nenhum seria pior.
     *
     * @param  list<array<string, mixed>>  $itens
     * @return list<array<string, mixed>>
     */
    private function comFichas(array $portal, CookieJar $jar, array $itens, int $teto): array
    {
        $processos = [];

        foreach ($itens as $i => $item) {
            $url = (string) ($item['ficha_url'] ?? '');

            if ($i >= $teto || $url === '') {
                $processos[] = $this->rasa($item);

                continue;
            }

            // Fôlego entre fichas, como no e-SAJ: a origem é pública e gratuita, e rajada é o que
            // faz um portal ganhar defesa.
            $this->respirar();

            $resposta = $this->pegar($portal, $url, $jar);
            $ficha = $resposta === null ? [] : $this->fichaDe($portal, $jar, $this->corpo($resposta));

            if ($ficha === []) {
                $processos[] = $this->rasa($item);

                continue;
            }

            // 🔴 Quando a ficha traz partes, ELA é a autoridade: a linha diz `autor`/`reu` para
            // toda classe, a ficha diz `embargante`/`exequente`. Somar as duas punha cada pessoa
            // duas vezes no polo. O resto da linha (número, `ficha_url`) continua valendo.
            if (($ficha['partes_rotulos'] ?? []) !== []) {
                unset($item['autor'], $item['reu'], $item['partes_rotulos']);
            }

            $processos[] = $ficha + $item;
        }

        return $processos;
    }

    /**
     * Linha que ficou sem ficha: declara-se RASA para a gravação.
     *
     * A linha não é um retrato do processo — é um índice com dois nomes. Sem a marca, a gravação a
     * trataria como leitura completa e ela sobrescreveria, com `autor`/`reu` sem advogado, as
     * partes que uma ficha trouxe antes: "Partes mudou" a cada busca, em processo monitorado.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function rasa(array $item): array
    {
        return $item + ['leitura_rasa' => true];
    }

    /** Pausa entre fichas. Educação com origem pública — é o que mantém a porta aberta. */
    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.eproc.pausa_ms', 350)) * 1000);
    }

    // ------------------------------------------------------------------ trilha completa

    /**
     * 🔴 **O muro de 10 eventos do TJSP NÃO é regra da família.**
     *
     * A ficha abre mostrando os 10 últimos eventos, e o `esaj-direto.md` registra, para a
     * `consulta_unificada` do TJSP, que "o muro é REAL e não há brecha". Isso vale LÁ. Aqui a
     * própria ficha traz um link `&eventos=true` com o `hash` do processo, e ele responde a lista
     * inteira sem login: medido no `6024237-62.2025.4.06.3800`, **79 eventos contra os 10** da
     * primeira tela — e contra os 15 que a fonte PJe do mesmo tribunal entrega.
     *
     * Presumir o muro teria entregue um terço do produto. É o mesmo erro que manteve cinco
     * acervos de 2º grau do e-SAJ fora por meses: medição de um tribunal virando lei da família.
     *
     * Falhou o segundo salto? Devolve o HTML da primeira tela. Dez eventos verdadeiros valem mais
     * que uma exceção.
     */
    private function comTodosOsEventos(array $portal, CookieJar $jar, string $html): string
    {
        if (! preg_match('/href="(externo_controlador\.php\?acao=processo_seleciona_publica[^"]*eventos=true[^"]*)"/i', $html, $m)) {
            return $html;
        }

        $completo = $this->pegar($portal, html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $jar);

        if ($completo === null) {
            return $html;
        }

        $corpo = $this->corpo($completo);

        // Só troca se a lista completa REALMENTE trouxe mais atos. Página de erro que responde
        // `200` substituiria uma ficha boa por nada — e o desfecho pareceria sucesso.
        return substr_count($corpo, 'infraTr') > substr_count($html, 'infraTr') ? $corpo : $html;
    }

    // ------------------------------------------------------------------ captcha

    /**
     * Resolve o captcha do formulário e devolve os CAMPOS que o POST precisa levar, ou `null`.
     *
     * Devolve campos, e não um texto, porque as duas famílias de captcha postam coisas diferentes:
     * a imagem vai em `txtInfraCaptcha`; o Turnstile vai em `cf-turnstile-response`, com
     * `hdnInfraCaptcha=1` (o que o JavaScript da página faz ao validar) e o prefixo de cookie.
     *
     * O `data:` e o sitekey ficam dentro do `divInfraCaptcha`; buscar o primeiro `data:image` da
     * página inteira traria o ícone do áudio, que é outra imagem e não tem letra nenhuma.
     *
     * @return array<string, int|string>|null
     */
    private function resolverCaptcha(array $portal, string $html): ?array
    {
        $inicio = strpos($html, 'divInfraCaptcha');

        if ($inicio === false) {
            $this->registrarCaptchaAusente($portal, $html, 'sem_div_captcha');

            return null;
        }

        $bloco = substr($html, $inicio);

        if ($portal['captcha'] === 'turnstile') {
            if (! preg_match('/data-sitekey="([^"]+)"/', $bloco, $m)) {
                $this->registrarCaptchaAusente($portal, $html, 'sem_sitekey');

                return null;
            }

            $token = $this->capsolver()->resolverTurnstileSemProxy(
                $m[1],
                $this->url($portal, 'externo_controlador.php?acao=processo_consulta_publica'),
            );

            if ($token === null) {
                return null;
            }

            $campos = ['cf-turnstile-response' => $token, 'hdnInfraCaptcha' => 1];

            if (preg_match('/name="hdnInfraPrefixoCookie"[^>]*value="([^"]*)"/i', $html, $p) && $p[1] !== '') {
                $campos['hdnInfraPrefixoCookie'] = $p[1];
            }

            return $campos;
        }

        if (! preg_match('/data:image\/png;base64,([A-Za-z0-9+\/=]+)/', $bloco, $m)) {
            $this->registrarCaptchaAusente($portal, $html, 'sem_imagem');

            return null;
        }

        $texto = $this->solver()->resolverImagem($m[1], ['case' => true]);

        return $texto === null ? null : ['txtInfraCaptcha' => $texto, 'hdnInfraCaptcha' => 0];
    }

    /**
     * Deixa no log o que veio no lugar do captcha, quando ele não aparece no formulário.
     *
     * 🔴 Existe por causa de 14/12/2026 (lotes 1559 e 1562, TRF6 1º grau): 20 tentativas em 4 h
     * morreram em "não foi possível resolver o código de confirmação" sem comprar um captcha
     * sequer e sem aviso do 2Captcha, ou seja, a página que chegou não tinha a imagem. Uma
     * sondagem do formulário logo depois veio normal, e não havia nada guardado da página da
     * falha para dizer o que era. Falha do solver não passa por aqui: o `TwoCaptcha` já registra
     * a dele.
     *
     * O formulário é pedido por GET, sem o documento consultado, então o trecho não leva dado
     * do alvo. O base64 das imagens sai do trecho; as contagens dizem se havia alguma.
     */
    private function registrarCaptchaAusente(array $portal, string $html, string $motivo): void
    {
        $titulo = preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $t)
            ? trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($t[1]))) ?? '')
            : null;

        // O `id=` é o elemento; a primeira ocorrência solta costuma ser a regra do CSS.
        $div = strpos($html, 'id="divInfraCaptcha"');
        $origem = $div !== false
            ? substr($html, $div, 2000)
            : (preg_match('/<body[^>]*>(.*)/is', $html, $b) ? $b[1] : $html);
        $origem = preg_replace('/base64,[A-Za-z0-9+\/=]{20,}/', 'base64,<omitido>', $origem) ?? '';
        $origem = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $origem) ?? '';
        $trecho = trim(preg_replace('/\s+/', ' ', $origem) ?? '');

        Log::warning('eproc.captcha_ausente', [
            'portal' => $portal['chave'] ?? null,
            'motivo' => $motivo,
            'tipo_captcha' => $portal['captcha'] ?? null,
            'via_navegador' => (bool) ($portal['navegador_honesto'] ?? false),
            'no' => $portal['no'] ?? null,
            'bytes' => strlen($html),
            'titulo' => $titulo !== null ? mb_substr($titulo, 0, 150) : null,
            'contagens' => [
                'divInfraCaptcha' => substr_count($html, 'divInfraCaptcha'),
                'data_image' => substr_count($html, 'data:image'),
                'formulario' => substr_count($html, 'frmProcessoLista'),
                'turnstile' => substr_count(strtolower($html), 'turnstile'),
                'recaptcha' => substr_count(strtolower($html), 'recaptcha'),
                'hcaptcha' => substr_count(strtolower($html), 'hcaptcha'),
            ],
            'trecho' => mb_substr($trecho, 0, 800),
        ]);
    }

    /**
     * A razão da recusa, que a origem esconde num `<textarea>` invisível.
     *
     * Devolve `null` quando não há recusa. O texto vem da PRÓPRIA origem — repassá-lo é o que
     * permite distinguir "captcha errado" (nosso problema, `retry`) de qualquer outra validação.
     */
    private function erroDeValidacao(string $html): ?string
    {
        if (! preg_match('/id="txaInfraValidacao"[^>]*>(.*?)<\/textarea>/si', $html, $m)) {
            return null;
        }

        $texto = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $texto !== '' ? $texto : null;
    }

    // ------------------------------------------------------------------ HTTP

    /** @param  array<string, int|string>  $captcha  os campos que {@see self::resolverCaptcha()} devolveu */
    /** @param  ?string  $oab  já na grafia do eproc (`App\Support\Oab::paraEproc()`) */
    /** @param  ?array<string, string>  $mapa  nomes sorteados da carga ({@see \App\Services\Consultas\Eproc\CamposSorteados}) */
    private function buscar(array $portal, CookieJar $jar, array $captcha, ?string $numero, ?string $documento, string $chave = '', ?string $oab = null, string $nome = '', ?array $mapa = null): ?Response
    {
        $campos = [
            'hdnInfraTipoPagina' => 1,
            'txtNumProcesso' => $numero ?? '',
            'txtNumChave' => $chave,
            'txtNumChaveDocumento' => '',
            'txtStrParte' => $numero === null && $documento === null && $oab === null ? $nome : '',
            'chkFonetica' => 'N',
            'txtCpfCnpj' => $documento ?? '',
            'txtStrOAB' => $oab ?? '',
            'hdnInfraSelecoes' => 'Infra',
            'sbmNovo' => 'Consultar',
        ] + $captcha;

        if ($documento !== null) {
            // 11 dígitos é CPF, 14 é CNPJ. O rádio é obrigatório: sem ele a origem devolve a
            // relação do tipo errado, ou nada.
            $campos['rdoTipo'] = strlen($documento) === 11 ? 'CPF' : 'CNPJ';
        }

        if ($mapa !== null) {
            $campos = \App\Services\Consultas\Eproc\CamposSorteados::renomear($campos, $mapa);
        }

        $url = $this->url($portal, 'externo_controlador.php?acao=processo_consulta_publica'
            .'&acao_origem=principal&acao_retorno=processo_consulta_publica');

        if ($portal['navegador_honesto']) {
            return $this->peloNavegador($portal, $url, 'POST', $campos);
        }

        try {
            return $this->cliente($portal, $jar)
                ->asForm()
                ->withHeaders(['Referer' => $this->url($portal, 'externo_controlador.php?acao=processo_consulta_publica')])
                ->post($url, $campos);
        } catch (\Throwable) {
            return null;
        }
    }

    private function pegar(array $portal, string $caminho, CookieJar $jar): ?Response
    {
        if ($portal['navegador_honesto']) {
            return $this->peloNavegador($portal, $this->url($portal, $caminho));
        }

        try {
            $resposta = $this->cliente($portal, $jar)->get($this->url($portal, $caminho));
        } catch (\Throwable) {
            return null;
        }

        return $resposta->successful() ? $resposta : null;
    }

    /**
     * O formulário de consulta, e o portal com o nó que o serviu fixado quando a instalação pede.
     *
     * 🔴 **O `403` do TJRJ é do NÓ, não do IP.** `eproc1g.tjrj.jus.br` resolve para três IPs de um
     * balanceador da AWS; medido em 2026-09-17, dois respondem `403` de 199 bytes a toda
     * requisição — direto e pelo proxy residencial — e um responde `200`, sempre os mesmos. Sem
     * fixar, metade das consultas morria no formulário e o POST podia cair noutro nó. Nó é
     * DESCOBERTO a cada consulta, não cravado na config: se o tribunal consertar os outros ou
     * quebrar este, a consulta segue sem deploy.
     *
     * DNS que não responde não bloqueia: sem nós conhecidos, o cliente resolve como sempre.
     *
     * @return array{0: array<string, mixed>, 1: ?Response}
     */
    private function formulario(array $portal, CookieJar $jar): array
    {
        $caminho = 'externo_controlador.php?acao=processo_consulta_publica';
        $nos = $portal['fixar_no'] ? $this->nosDe($portal['base']) : [];

        if ($nos === []) {
            return [$portal, $this->pegar($portal, $caminho, $jar)];
        }

        foreach ($nos as $no) {
            $fixado = array_merge($portal, ['no' => $no]);
            $resposta = $this->pegar($fixado, $caminho, $jar);

            if ($resposta !== null && $this->pedeCaptcha($resposta->body())) {
                return [$fixado, $resposta];
            }
        }

        return [$portal, null];
    }

    /** @return list<string> */
    private function nosDe(string $base): array
    {
        $host = (string) parse_url($base, PHP_URL_HOST);
        $resolver = $this->dns ?? fn (string $h): array => gethostbynamel($h) ?: [];

        return $host === '' ? [] : array_values(array_unique($resolver($host)));
    }

    private function peloNavegador(array $portal, string $url, string $metodo = 'GET', array $campos = []): ?Response
    {
        $sessao = $portal['proxy_sessao'];
        $this->sessoesNavegador[$sessao] = true;

        return app(\App\Services\Consultas\Eproc\NavegadorTransporte::class)
            ->requisitar($sessao, $url, $metodo, $campos);
    }

    private function cliente(array $portal, CookieJar $jar)
    {
        $opcoes = ['cookies' => $jar, 'allow_redirects' => true];

        if (($no = $portal['no'] ?? null) !== null) {
            $host = (string) parse_url($portal['base'], PHP_URL_HOST);
            $porta = (int) (parse_url($portal['base'], PHP_URL_PORT)
                ?: (parse_url($portal['base'], PHP_URL_SCHEME) === 'http' ? 80 : 443));

            $opcoes['curl'] = [CURLOPT_RESOLVE => ["{$host}:{$porta}:{$no}"]];
        }

        $http = Http::withOptions($opcoes)
            ->timeout((int) config('consultas.providers.eproc.timeout', 40))
            // User-Agent de navegador: a origem fica atrás de balanceador, e requisição sem
            // identificação é a primeira coisa que uma regra de borda recusa.
            ->withHeaders(['User-Agent' => (string) config('consultas.providers.eproc.user_agent')]);

        // Residencial com sessão pegajosa (`-cp` do TJRJ) ou Oracle (`via_proxy`) — a cadeia é
        // declarada pelos flags do portal e resolvida em App\Support\Egresso.
        return Egresso::para($portal['ponto'], $portal['proxy_sessao'])->aplicar($http);
    }

    private function url(array $portal, string $caminho): string
    {
        return $portal['base'].'/'.$portal['app'].'/'.ltrim($caminho, '/');
    }

    /**
     * O corpo em UTF-8, convertido a partir do charset DECLARADO.
     *
     * ⚠️ Não é zelo: ler o latin-1 do eproc como UTF-8 faz o `preg_replace('/\s+/u')` do parser
     * devolver `null`, e todo evento acentuado vira string vazia. Medido no TRF6: **12 eventos de
     * 79** sobrevivem sem esta conversão, sem erro nenhum no caminho.
     */
    private function corpo(Response $resposta): string
    {
        $corpo = $resposta->body();
        $declarado = '';

        if (preg_match('/charset=["\']?([\w-]+)/i', (string) $resposta->header('Content-Type'), $m)) {
            $declarado = $m[1];
        } elseif (preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($corpo, 0, 4096), $m)) {
            $declarado = $m[1];
        }

        if (strcasecmp($declarado, 'UTF-8') === 0 && mb_check_encoding($corpo, 'UTF-8')) {
            return $corpo;
        }

        return mb_convert_encoding($corpo, 'UTF-8', $declarado ?: 'ISO-8859-1');
    }

    // ------------------------------------------------------------------ relação

    /**
     * Linhas da relação por documento: número, partes e o `hash` que endereça a ficha.
     *
     * @return list<array<string, string>>
     */
    private function itensDaRelacao(string $html): array
    {
        preg_match_all(
            '/<a href="(externo_controlador\.php\?acao=processo_seleciona_publica[^"]+)"[^>]*>\s*([\d.\-]{20,25})\s*<\/a>/i',
            $html,
            $achados,
            PREG_SET_ORDER,
        );

        $colunas = $this->colunasDaRelacao($html);
        $itens = [];

        foreach ($achados as $i => $a) {
            $itens[] = [
                'processo' => trim($a[2]),
                'ficha_url' => html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ] + ($colunas[$i] ?? []);
        }

        return $itens;
    }

    /**
     * As demais COLUNAS de cada linha da relação, casadas pelo RÓTULO do cabeçalho.
     *
     * 🔴 Existe porque sem ela a pesquisa processual entregava uma lista de NÚMEROS e mais nada:
     * classe, órgão e partes saíam vazios no card, na tabela do lote e no comprovante. Medido em
     * 2026-09-14 no TJMG e conferido na fixture do TRF6 — a tabela publica
     * `Nº Processo · Autor · Réu · Assunto · Último Evento`, e nós líamos só a primeira. "Quem
     * processa quem" é a pergunta que faz alguém comprar a pesquisa (ver
     * `EsajProcessosFonteBase::linha()`), e ela estava sem resposta nas duas fontes eproc.
     *
     * ⚠️ Casado pelo RÓTULO, nunca por índice fixo: o eproc é a mesma aplicação em instalações
     * diferentes, e a família já ensinou (TRF2 randomiza até o NOME dos campos) que cravar posição
     * quebra no primeiro portal que insere uma coluna.
     *
     * ⚠️ `Assunto` e `Último Evento` vêm VAZIOS nos dois portais medidos — ficam mapeados assim
     * mesmo, porque a chave só entra quando tem conteúdo e o dia em que a origem preencher nós
     * passamos a mostrar sem release.
     *
     * @return array<int, array<string, mixed>>
     */
    private function colunasDaRelacao(string $html): array
    {
        if (! preg_match('/<table[^>]*class="[^"]*infraTable[^"]*"[^>]*>(.*?)<\/table>/is', $html, $tabela)) {
            return [];
        }

        preg_match_all('/<th[^>]*>(.*?)<\/th>/is', $tabela[1], $cabecalhos);

        $mapa = [];

        foreach ($cabecalhos[1] ?? [] as $i => $rotulo) {
            $chave = match (mb_strtolower($this->texto($rotulo))) {
                'autor' => 'autor',
                'réu', 'reu' => 'reu',
                'assunto' => 'assunto',
                'último evento', 'ultimo evento' => 'ultima_movimentacao',
                default => null,
            };

            if ($chave !== null) {
                $mapa[$i] = $chave;
            }
        }

        if ($mapa === []) {
            return [];
        }

        preg_match_all('/<tr[^>]*class="[^"]*infraTr[^"]*"[^>]*>(.*?)<\/tr>/is', $tabela[1], $linhas);

        $saida = [];

        foreach ($linhas[1] ?? [] as $linha) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/is', $linha, $celulas);

            $registro = [];
            $polos = [];

            foreach ($mapa as $i => $chave) {
                $valor = $this->texto($celulas[1][$i] ?? '');

                if ($valor === '') {
                    continue;
                }

                $registro[$chave] = $valor;

                // `partes_rotulos` é o que `EsajProcessosFonteBase::partesDaLinha()` percorre para
                // montar "Autor: X; Réu: Y" — sem ele os dois nomes ficariam no registro e não
                // apareceriam na linha.
                if (in_array($chave, ['autor', 'reu'], true)) {
                    $polos[] = $chave;
                }
            }

            if ($polos !== []) {
                $registro['partes_rotulos'] = $polos;
            }

            $saida[] = $registro;
        }

        return $saida;
    }

    /** Texto limpo de uma célula: sem marcação, sem entidade e sem espaço duplicado. */
    private function texto(string $html): string
    {
        // `<br>` vira espaço antes de tirar as tags: `ESTADO DE MINAS GERAIS<br>e outros` saía
        // `GERAISe outros`.
        $texto = html_entity_decode(strip_tags((string) preg_replace('/<br\s*\/?>/i', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    // ------------------------------------------------------------------ config

    /** @return array{base: string, app: string, via_proxy: bool, grau_slug: string, chave: string, captcha: string, custo_captcha: ?float, fixar_no: bool, ficha_exige_sessao: bool, no: ?string}|null */
    private function portalDe(string $slug): ?array
    {
        $partes = explode('/', trim($slug, '/'));

        if (count($partes) < 3 || $partes[0] !== 'eproc') {
            return null;
        }

        $portal = config("consultas.providers.eproc.portais.{$partes[1]}.{$partes[2]}");

        if (! is_array($portal) || ($base = (string) ($portal['url'] ?? '')) === '') {
            return null;
        }

        // ⚠️ O prefixo do app MUDA por instalação — `/eproc`, `/eproc1g`, `/eprocV2`,
        // `/eproc_1g_prod`, `/consulta1g`. Testar só `/eproc` devolve `404` em cinco tribunais que
        // estão de pé. O permalink que o DJEN publica é quem entrega o prefixo certo.
        $app = trim((string) ($portal['app'] ?? 'eproc'), '/');

        $fallback = $portal['fallback_publico'] ?? null;
        $alternativa = is_array($fallback) && ! empty($fallback['url'])
            ? ['base' => rtrim($fallback['url'], '/'), 'app' => trim($fallback['app'] ?? 'eproc', '/'), 'no' => null]
            : null;
        if ($alternativa !== null && $alternativa['base'] === rtrim($base, '/') && $alternativa['app'] === $app) {
            $alternativa = null;
        }

        return [
            'base' => rtrim($base, '/'),
            'habilitado' => (bool) ($portal['habilitado'] ?? true),
            'chave_habilitada' => (bool) ($portal['chave_habilitada'] ?? false),
            'fallback_publico' => $alternativa,
            'app' => preg_match('/^[a-z0-9_]+$/i', $app) === 1 ? $app : 'eproc',
            'via_proxy' => (bool) ($portal['via_proxy'] ?? false),
            'navegador_honesto' => (bool) ($portal['navegador_honesto'] ?? false),
            // Saída RESIDENCIAL, que não é o proxy BR acima: o `-cp` do TJRJ recusa o datacenter no
            // balanceador da AWS (`403` de 520 b) e responde `200` pelo IPRoyal. Sessão pegajosa,
            // porque a sessão do captcha e as fichas que vêm depois têm de sair do mesmo endereço.
            'via_proxy_residencial' => (bool) ($portal['via_proxy_residencial'] ?? false),
            // Ponto de egresso = chave da fonte (`tjrj_eproc_segundo_grau`).
            'ponto' => $partes[1].'_eproc_'.str_replace('-', '_', $partes[2]),
            'proxy_sessao' => Str::random(10),
            'grau_slug' => $partes[2],
            'chave' => $partes[1].'/'.$partes[2],
            // As três abaixo são medidas por instalação e nascem desligadas: portal que não as
            // declara segue o contrato do TRF6. Ver o cabeçalho da classe.
            'captcha' => ($portal['captcha'] ?? 'imagem') === 'turnstile' ? 'turnstile' : 'imagem',
            'custo_captcha' => isset($portal['custo_captcha']) ? (float) $portal['custo_captcha'] : null,
            'fixar_no' => (bool) ($portal['fixar_no'] ?? false),
            'ficha_exige_sessao' => (bool) ($portal['ficha_exige_sessao'] ?? false),
            'busca_nome' => (bool) ($portal['busca_nome'] ?? false),
            // TRF2: nomes de campo sorteados a cada carga, casados pelo rótulo (16/11/2026).
            'campos_sorteados' => (bool) ($portal['campos_sorteados'] ?? false),
            'no' => null,
        ];
    }

    // ------------------------------------------------------------------ respostas

    /**
     * 🔴 O custo é passado por quem responde, nunca presumido aqui. A ficha endereçada não compra
     * captcha nenhum, e declarar o token num caminho que não o gastou inventa gasto no ledger de
     * `provedor_custos`.
     */
    private function sucesso(array $data, float $custo): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [$data]], billable: false, price: $custo);
    }

    private function vazio(string $mensagem, float $custo): RespostaProvider
    {
        return new RespostaProvider(
            'nao_encontrado',
            200,
            ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0]]],
            $mensagem,
            billable: false,
            price: $custo,
        );
    }

    private function retry(string $mensagem, float $custo): RespostaProvider
    {
        return new RespostaProvider('retry', 200, [], $mensagem, billable: false, price: $custo);
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0.0);
    }

    /**
     * O que a consulta custou do NOSSO caixa: um token de 2Captcha.
     *
     * Declarado mesmo quando a consulta não acha nada — o token foi comprado do mesmo jeito, e
     * esconder isso faria a fonte parecer mais barata do que é.
     *
     * O portal que declara o próprio custo vence o da família: o Turnstile do TJRJ não custa o
     * mesmo que o captcha de imagem do 2Captcha.
     */
    private function custoCaptcha(array $portal): float
    {
        return $portal['custo_captcha'] ?? (float) config('consultas.providers.eproc.custo_captcha', 0.015);
    }
}
