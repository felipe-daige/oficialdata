<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\FichaParser;
use App\Services\Consultas\Esaj\ProcessoParser;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use App\Support\Oab;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * e-SAJ — consulta processual pública dos tribunais que rodam SAJ, por HTTP DIRETO.
 *
 * Irmão do `CetesbProvider` e do `SiamProvider`: origem pública gratuita, **sem token, sem login,
 * sem captcha e sem sessão**. `billable: false` e `price: 0.0` são declaração, não omissão. O HTML
 * nunca sai daqui — quem recebe o `raw` já recebe ESTRUTURA, montada pelo `ProcessoParser` no
 * mesmo shape do endpoint pago da InfoSimples.
 *
 * ## Por que existe (2026-09-01)
 *
 * O monitoramento processual custava R$ 0,20 por varredura ao provedor, e a cobertura vendável era
 * de DOIS tribunais. Medição do mesmo processo nas duas origens, no mesmo dia: o portal devolve
 * todos os campos que a InfoSimples devolve e **105 movimentações contra 5** — com isso, **8 atos
 * com teor contra 1**. (O teor existe nas duas origens, embutido no `movimento`; o que a janela de
 * 5 corta é a maioria deles.) A origem gratuita não empata com a paga — ganha dela. Ver
 * `ProcessoParser`.
 *
 * ⚠️ **NÃO É RPA.** Nada aqui abre chromium, e nada aqui passa pelo container `oficialdata-rpa`.
 * Medido em 2026-09-01: `curl` puro do próprio `app-1` recebe `200`. Quem tratar isto como RPA
 * paga 1 GB de VPS e uma fila por uma requisição de 1,8 s.
 *
 * ⚠️ **Proxy é POR TRIBUNAL, e a maioria não precisa dele.** Quem precisa declara `via_proxy` na
 * config. Ver `App\Support\Egresso`.
 *
 * 🔴 **A justificativa original do `via_proxy` MORREU com a migração, e a config ainda não sabe.**
 * Ela dizia que `www2.tjal.jus.br` e `consultasaj.tjam.jus.br` não resolviam o DNS "daqui" e
 * estouravam o tempo na conexão — mas "daqui" era o host ALEMÃO (Hetzner/Nuremberg). Desde
 * 2026-09-06 a produção está em São Paulo, e remedido em 2026-09-10 **sem proxy nenhum**, do host
 * novo: os quatro portais respondem `200` com DNS em 0,02–0,37 s, e a relação por `DOCPARTE` sai
 * igual pelas duas rotas (TJCE 431 e TJAC 10, exatos, batendo com a medição paga de 2026-09-02).
 * O `via_proxy => true` continua declarado, mas aponta para a Oracle (`RPA_PROXY_*`), desligada
 * desde 2026-09-06: na prática os seis saem DIRETO (conferido em 2026-09-28 — `App\Support\Egresso`).
 * Ver `docs/produtos/monitoramento-processos/esaj-direto.md`.
 *
 * ⚠️ **Não generalize "somos BR agora, tira o proxy".** A CNDT mede o INVERSO: o TST responde ao IP
 * alemão e dá 5/5 timeouts ao IP do datacenter brasileiro. O eixo é o ASN de saída, não o país —
 * cada origem exige medição própria (`docs/plataforma/egresso-e-proxies.md`).
 *
 * ## Dois endereçamentos, e a diferença importa no dinheiro (que aqui é TEMPO da origem)
 *
 * 1. **Por número** (`processo`) — 1 requisição quando já temos `codigo`+`foro`, 2 quando não.
 *    É o caminho do monitoramento processo a processo.
 * 2. **Por documento** (`documento`) — 1 requisição traz a relação (25 por página) e cada ficha
 *    é uma requisição adicional. É o caminho da varredura por parte.
 *
 * 🔴 **O drill é TETADO** (`max_fichas`). Uma parte grande tem 1.000 processos: sem teto, uma
 * varredura viraria mil requisições a um servidor público gratuito — e é assim que se perde a
 * porta. Acima do teto a relação vem completa e o detalhamento fica truncado, marcado em
 * `fichas_truncadas`, nunca some em silêncio.
 */
class EsajProvider implements ConsultaProvider
{
    // A tela É o comprovante nesta origem: guardamos o HTML de cada requisição, com URL, params e
    // SHA-256, para o PDF poder dizer de onde o dado veio.
    use ColetaPaginasDaOrigem;

    /**
     * Navegador declarado. Não é disfarce: o e-SAJ do TJSP fica atrás de Cloudflare e devolve
     * desafio a User-Agent vazio. Identificar-se como browser comum é o que a origem espera de um
     * cliente HTTP, e é o mínimo para a resposta ser a página e não o desafio.
     */
    /**
     * O banner de indisponibilidade do e-SAJ, traduzido para o cliente — e a marca que o canário lê
     * para não confundir origem ocupada com forma quebrada. Constante porque é contrato entre as
     * duas peças: comparar a frase solta em dois lugares divergiria no primeiro ajuste de texto.
     */
    public const ORIGEM_OCUPADA = 'O tribunal respondeu que não foi possível executar a consulta agora. É indisponibilidade temporária da origem, não ausência de processo.';

    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36';

    /**
     * Agente das portas do EPROC do TJSP: o do próprio cliente HTTP.
     *
     * 🔴 Medido em 01/12/2026, direto e pela saída residencial: `eproc-consulta.tjsp.jus.br` (1º grau e
     * base EF) aceita o GET e corta a conexão (`cURL 52`) quando o agente é de Chrome ou Firefox, e
     * responde 200 a este. `eproc2g-consulta` e `eproc1g` aceitam os dois. A falha era silenciosa: todo
     * nativo do eproc saía `retry`, e a coleta da lista de distribuição parou em 25/11.
     */
    public const AGENTE_EPROC = 'GuzzleHttp/7';

    /**
     * O que ESTA consulta gastou de fato, em R$ — 0,00 no e-SAJ direto, ~R$ 0,01 por Turnstile
     * resolvido na consulta unificada.
     *
     * 🔴 É um acumulador da consulta inteira, e não um argumento de cada resposta, porque a versão
     * anterior era argumento e o defeito foi exatamente esse: quatro saídas do caminho do eproc
     * (segredo, recusa da porta, "não existe" e falha do POST) esqueciam de passá-lo e declaravam
     * `price: 0.0` depois de queimar o captcha. Com o acumulador, saída nova nasce declarando.
     *
     * `billable` continua `false`: não há fatura de provedor de consulta. Mas declarar `price:
     * 0.0` numa chamada que gastou seria mentira — `billable`/`price` são declaração, não omissão.
     */
    private float $custoCaptcha = 0.0;

    /**
     * Teto de tempo desta consulta, em segundos — resolvido POR PORTAL em `consultar()`.
     *
     * 🔴 Medido em 2026-09-13, e é a diferença entre vender e não vender: o 1º grau do TJSP responde
     * DIRETO em 29,9 · 30,1 · 31,5 s, contra o teto global de 30 s. A fonte falhava por um décimo de
     * segundo, e o canário a tirou da venda às 00:02. Os outros cinco portais respondem em 1–15 s e
     * não herdam essa paciência: teto maior só atrasaria o desfecho de quem trava.
     *
     * Vive em propriedade, como `custoCaptcha`, porque `pegar()` é chamado de dez lugares e não
     * recebe o portal — e é zerado no início de cada `consultar()`.
     */
    private ?int $timeoutPortal = null;

    /** Só a RELAÇÃO, sem abrir ficha — a carteira por OAB quer saber QUAIS processos existem. */
    private bool $somenteRelacao = false;

    /**
     * A saída de rede da porta do eproc, viva só DURANTE uma chamada a ela — ver `saidaDoEproc()`.
     *
     * Propriedade pelo mesmo motivo de `timeoutPortal`: `pegar()`/`postar()` não recebem o portal.
     * Fora da porta do eproc fica `null`, e o e-SAJ volta a decidir pelo próprio `via_proxy`.
     *
     * @var array{url: string, campos: array{tipo: string, host: string, porta: int, usuario: string, senha: string}}|null
     */
    private ?array $saidaEproc = null;

    /** Ponto de egresso da consulta corrente (chave da fonte), para `App\Support\Egresso`. */
    private string $ponto = '';

    public function __construct(
        private ProcessoParser $parser = new ProcessoParser,
        private FichaParser $eproc = new FichaParser,
        private ?CapSolver $capsolver = null,
    ) {
        $this->capsolver ??= new CapSolver;
    }

    public function nome(): string
    {
        return 'esaj';
    }

    /**
     * @param  string  $slug  `esaj/{tribunal}/{caderno}` — ex.: `esaj/tjsp/primeiro-grau`
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();
        $this->custoCaptcha = 0.0;
        $this->timeoutPortal = null;
        // Carteira por OAB lê só a RELAÇÃO: abrir 25 fichas por página é o que o monitoramento faz
        // depois, processo a processo. Zerado a cada chamada — o provider é reusado entre consultas.
        $this->somenteRelacao = (bool) ($params['somente_relacao'] ?? false);

        $portal = $this->portalDe($slug);

        if ($portal === null) {
            // Slug sem host configurado é erro NOSSO, não da origem. `fatal` para não entrar em
            // ciclo de retry contra um endereço que não existe.
            return new RespostaProvider('fatal', 0, [], "e-SAJ sem portal configurado para `{$slug}`.", billable: false, price: 0.0);
        }

        // Ponto de egresso no formato da chave da fonte: esaj/tjsp/primeiro-grau → tjsp_esaj_primeiro_grau.
        $partes = explode('/', trim($slug, '/'));
        $this->ponto = $partes[1].'_esaj_'.str_replace('-', '_', $partes[2]);

        // A sonda de enumeração gratuita não pode acionar solver, proxy, ficha ou controle
        // implícito. Cada passo corresponde a no máximo uma leitura direta da relação.
        $semCusto = (bool) ($params['sem_custo'] ?? false);
        if ($semCusto && (! $this->somenteRelacao || ! isset($params['acervo'])
            || ! empty($params['processo']) || ! empty($params['oab'])
            || Egresso::para($this->ponto)->tipo !== 'direto'
            || Egresso::para($this->ponto)->recusa())) {
            return new RespostaProvider('fatal', 0, [], 'Sonda gratuita exige relação documental, acervo explícito e egresso direto.', billable: false, price: 0.0);
        }

        $this->timeoutPortal = self::timeoutDoPortal($portal);

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));
        $documento = Documento::normalizar((string) ($params['documento'] ?? $params['cnpj'] ?? $params['cpf'] ?? ''));
        $oabInformada = trim((string) ($params['oab'] ?? ''));

        // Enumeração usa um cursor por acervo. Aceitar somente cadernos já declarados para
        // este destino impede que o parâmetro abra uma porta/grau não homologado.
        if (isset($params['acervo'])) {
            $acervo = (string) $params['acervo'];
            if (! in_array($acervo, array_filter([$portal['caderno'], $portal['colegio_recursal'] ?? null]), true)) {
                return new RespostaProvider('erro_participante', 0, [], 'Acervo não configurado para este destino.', billable: false, price: 0.0);
            }
            $portal['caderno'] = $acervo;
            $portal['colegio_recursal'] = null;
        }

        // Partição medida em duas passagens; somente a sonda gratuita pode selecioná-la.
        // Não confundir com `foro` da ficha ou `localPesquisa.cdLocal` do segundo grau.
        if (array_key_exists('foro_relacao', $params)) {
            if (! $semCusto || $slug !== 'esaj/tjsp/primeiro-grau' || $portal['caderno'] !== 'cpopg'
                || filter_var($params['foro_relacao'], FILTER_VALIDATE_INT) !== 506) {
                return new RespostaProvider('erro_participante', 0, [], 'Partição por foro não comprovada para esta sonda.', billable: false, price: 0.0);
            }
            $portal['foro_relacao'] = 506;
        }

        if ($numero !== '') {
            return $this->comPortalExclusivo($portal, function () use ($portal, $numero, $params) {
                // A chave abre o processo INTEIRO e é autorização do próprio cliente: quando existe,
                // ela vem antes das portas públicas, que veriam 10 eventos e cobrariam captcha.
                if (($chave = trim((string) ($params['eproc_chave'] ?? ''))) !== '') {
                    if (($porChave = $this->naSaidaDoEproc(fn () => $this->porChaveNoEproc($portal, $numero, $chave))) !== null) {
                        return $porChave;
                    }
                }

                // Processo que MIGROU para o eproc (2026-10-01): o e-SAJ ainda o acha, com a trilha
                // congelada no ato da migração. Lê-se só a porta eproc; sem ela é `retry`, nunca a
                // trilha velha com cara de "nada de novo". Ver `MigracaoDeSistema`.
                if (($params['sistema'] ?? '') === 'eproc') {
                    return $this->naSaidaDoEproc(fn () => $this->porNumeroNoEproc($portal, $numero))
                        ?? new RespostaProvider('retry', 0, [], 'O processo migrou para o eproc e a porta do eproc não respondeu agora.', billable: false, price: $this->custoCaptcha);
                }

                return $this->porNumero($portal, $numero, (string) ($params['codigo'] ?? ''), (string) ($params['foro'] ?? ''));
            });
        }

        if ($documento !== '') {
            return $this->comPortalExclusivo(
                $portal,
                fn () => $semCusto
                    ? $this->porDocumentoEm($portal, $documento, max(1, (int) ($params['pagina'] ?? 1)), semCusto: true)
                    : $this->porDocumento($portal, $documento, max(1, (int) ($params['pagina'] ?? 1))),
                exigirTrava: $semCusto,
            );
        }

        // Terceiro eixo: a carteira do advogado. Mesma relação do documento, outro critério do
        // `search.do` — ver `App\Support\Oab` para a grafia medida.
        if ($oabInformada !== '') {
            if (($oab = Oab::de($oabInformada)) === null) {
                return new RespostaProvider('erro_participante', 0, [], 'OAB inválida: informe a UF e o número da inscrição.', billable: false, price: 0.0);
            }

            return $this->comPortalExclusivo(
                $portal,
                fn () => $this->porDocumento($portal, $oab->paraEsaj(), max(1, (int) ($params['pagina'] ?? 1)), 'NUMOAB'),
            );
        }

        return new RespostaProvider('erro_participante', 0, [], 'Informe o número do processo, o CPF/CNPJ da parte ou a OAB do advogado.', billable: false, price: 0.0);
    }

    /**
     * Caminho 1 — UM processo pelo número CNJ.
     *
     * Com `codigo`+`foro` em mãos vai direto à ficha. Sem eles, passa pelo `search.do`, que
     * responde `302` para a ficha certa — e o `Http::get()` do Laravel segue o redirect sozinho.
     * Guardar o par no registro é o que faz a SEGUNDA varredura do mesmo processo custar uma
     * requisição em vez de duas.
     */
    private function porNumero(array $portal, string $numero, string $codigo, string $foro): RespostaProvider
    {
        // UM pote de biscoitos para esta consulta inteira: a ficha do 2º grau e as páginas de
        // movimentação que vêm depois dela são a MESMA sessão do portal. Ver `pegar()`.
        $jar = new CookieJar;

        $resposta = ($codigo !== '' && $foro !== '')
            ? $this->buscarFicha($portal, $codigo, $foro, jar: $jar)
            : $this->buscarPorNumero($portal, $numero, $jar);

        // 🔴 O TJMS (`cpopg5`) passou a pedir reCAPTCHA também na busca por NÚMERO (medido em
        // 2026-09-30: o formulário volta com `200` no lugar da ficha, e todo processo do TJMS 1º
        // grau virou `retry` — inclusive o 11446, lido em 24/09). Mesma resolução da busca por
        // documento, numa sessão nova, porque o token é preso a ela. Detecção pela RESPOSTA.
        if ($this->pedeCaptcha($resposta)) {
            $jar = new CookieJar;
            $campos = $this->camposDoCaptcha($portal, $jar);
            $resposta = $campos === null ? $resposta : $this->buscarPorNumero($portal, $numero, $jar, $campos);
        }

        if ($resposta === null || ! $this->parser->reconhecida($this->corpo($resposta))) {
            return $this->naoReconhecida($resposta);
        }

        if ($this->parser->semResultado($this->corpo($resposta))) {
            // 🔴 "Não está no e-SAJ" NÃO é "não existe no tribunal". O TJSP roda DOIS sistemas
            // desde a migração para o eproc, e o portal do e-SAJ só enxerga o próprio acervo.
            // Antes de afirmar ausência, pergunta-se à outra porta do MESMO tribunal.
            if (($noEproc = $this->naSaidaDoEproc(fn () => $this->porNumeroNoEproc($portal, $numero))) !== null) {
                return $noEproc;
            }

            // 🔴 A porta existe e não respondeu (sem saída, captcha ou página ilegível): é `retry`. Até
            // 24/11/2026 isto virava "não localizado", e apagou os nativos do eproc por 19 dias.
            return $this->portaDoEproc($portal) !== null
                ? new RespostaProvider('retry', 0, [], 'O processo não está no e-SAJ e a porta do eproc não respondeu agora.', billable: false, price: $this->custoCaptcha, paginas: $this->paginasColetadas())
                : $this->vazio(['processos' => [], 'pagina_atual' => 1, 'paginas' => 1], 'Processo não localizado neste tribunal.');
        }

        if ($this->parser->acessoRestrito($this->corpo($resposta))) {
            return $this->restrito($numero);
        }

        // 🔴 No 2º grau UM número CNJ pode ter MAIS DE UM registro — recursos distintos do mesmo
        // processo. Nesse caso o `search.do` devolve a RELAÇÃO em vez de redirecionar para a
        // ficha. Medido no TJAC em 2026-09-02: `0700728-77.2020.8.01.0007` responde
        // "2 Processos encontrados", e 2 dos 10 números daquele acervo se comportam assim.
        //
        // O teste vem ANTES de `ficha()` pelo mesmo motivo que o simétrico em `porDocumento()`:
        // rodar o leitor de ficha sobre uma relação colhe âncora de apenso e devolve o processo
        // errado. Sem este ramo o desfecho era `retry` — nós culpando a origem por uma resposta
        // que estava correta.
        if ($this->parser->relacaoDeProcessos($this->corpo($resposta))) {
            return $this->abrirRelacao($portal, $this->corpo($resposta), 1);
        }

        $ficha = $this->parser->ficha($this->corpo($resposta));

        if ($ficha === []) {
            return $this->naoReconhecida($resposta);
        }

        $ficha = $this->comMovimentacoesSobDemanda($portal, $this->corpo($resposta), $ficha, $jar);

        return $this->sucesso([
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 1,
            'processos' => [$ficha + array_filter(['codigo' => $codigo, 'foro' => $foro])],
        ]);
    }

    /**
     * A TERCEIRA porta: o processo inteiro do eproc, aberto pela CHAVE DE ACESSO do cliente.
     *
     * ## Por que existe
     *
     * A porta pública do eproc entrega 10 eventos e para. Medido em 2026-09-02 no
     * `4001147-48.2025.8.26.0347`: 10 de **71** eventos, e oito meses invisíveis entre a
     * distribuição (23/10/2025) e o ato mais antigo visível (02/07/2026). O link "listar todos os
     * eventos" leva à tela de login, e o `hash` dele é derivado do PROCESSO, não da sessão —
     * testado com hash fresco na mesma sessão com Turnstile resolvido: login do mesmo jeito. Não
     * há brecha técnica, e procurar uma seria a coisa errada a fazer.
     *
     * O caminho legítimo é o que o próprio tribunal oferece: quem é PARTE recebe uma chave que
     * abre o feito na consulta pública. O cliente a fornece, e passamos a ler o que ele já podia
     * ler.
     *
     * ## 🔴 NASCE DESLIGADA — o sucesso não foi medido
     *
     * O contrato da REQUISIÇÃO está mapeado (`txtNumProcesso` + `txtNumChaveDocumento` em
     * `externo_controlador.php`, mesmo sitekey de Turnstile da unificada). O que ninguém viu é a
     * resposta BOA: sem uma chave válida em mãos, o POST devolve o formulário com `200` —
     * indistinguível de "faltou campo". Por isso o gate `chave_eproc_habilitada` e por isso o
     * desfecho desconhecido é `null` (o chamador segue para as portas públicas), nunca uma
     * afirmação sobre o acervo.
     *
     * ⚠️ Se a resposta boa tiver o layout da ficha do eproc, o `FichaParser` já a lê e nada mais
     * precisa mudar. Se tiver outro layout, o parser devolve `[]` e caímos no mesmo `null`. As
     * duas hipóteses são seguras; a segunda só desperdiça um captcha.
     */
    private function porChaveNoEproc(array $portal, string $numero, string $chave): ?RespostaProvider
    {
        if (! config('consultas.providers.esaj.chave_eproc_habilitada', false)) {
            return null;
        }

        $config = $portal['unificada'] ?? null;
        $url = is_array($config) ? (string) ($config['chave_url'] ?? '') : '';
        $sitekey = is_array($config) ? (string) ($config['sitekey'] ?? '') : '';

        if ($url === '' || $sitekey === '' || $this->saidaEproc === null) {
            return null;
        }

        $jar = new CookieJar;
        $formulario = $this->pegar('Consulta por chave: formulário', $url, [], principal: false, viaProxy: true, jar: $jar);

        if ($formulario === null) {
            return null;
        }

        $prefixo = preg_match('/name="hdnInfraPrefixoCookie"[^>]*value="([^"]*)"/i', $this->corpo($formulario), $m)
            ? $m[1]
            : 'TJSP_Eproc_';

        $token = $this->capsolver->resolverTurnstile($sitekey, $url, $this->saidaEproc['campos']);

        if ($token === null) {
            return null;
        }

        $this->custoCaptcha += (float) ($config['custo_captcha'] ?? 0.0);

        $resposta = $this->postar('Consulta por chave: processo', $url, [
            'txtNumProcesso' => $this->comMascara($numero),
            'txtNumChaveDocumento' => $chave,
            'hdnInfraCaptcha' => '1',
            'hdnInfraPrefixoCookie' => $prefixo,
            'cf-turnstile-response' => $token,
            'sbmNovo' => 'Consultar',
        ], $jar);

        if ($resposta === null) {
            return null;
        }

        $corpo = $this->corpo($resposta);

        if (($erro = $this->eproc->erroDeclarado($corpo)) !== null) {
            return $this->falhaDaPorta($erro);
        }

        if (! $this->eproc->reconhecida($corpo) || ($ficha = $this->eproc->ficha($corpo)) === []) {
            // 🔴 Formulário de volta = chave recusada OU contrato incompleto, e daqui não dá para
            // saber qual. `null` devolve a decisão às portas públicas em vez de afirmar ausência.
            return null;
        }

        $ficha = $this->comTeorDosEventos($url, $ficha, $jar);

        // A chave abre o feito inteiro: declarar a janela rasa aqui seria mentir para baixo.
        unset($ficha['janela_movimentacoes']);

        return $this->sucesso([
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => 1,
            'processos' => [$ficha],
        ]);
    }

    /**
     * A porta do eproc deste tribunal e caderno, ou `null` quando ela não existe ou não foi medida.
     *
     * @return array{instancia: string, url: string, sitekey: string, config: array<string, mixed>}|null
     */
    private function portaDoEproc(array $portal): ?array
    {
        $config = $portal['unificada'] ?? null;

        if (! is_array($config)) {
            return null;
        }

        $instancia = (string) ($config['instancias'][$portal['grau_slug']] ?? '');
        // 🔴 Cada instância tem o PRÓPRIO host (o `data-url` da opção no formulário público). Postar
        // `TJSP` no host do 1º grau gasta o captcha e devolve "não localizado" — medido em 2026-10-20.
        $url = (string) ($config['urls'][$portal['grau_slug']] ?? $config['url'] ?? '');
        $sitekey = (string) ($config['sitekey'] ?? '');

        // ⚠️ Caderno sem instância medida NÃO tenta adivinhar o código. `instancia` errada devolve
        // o formulário com `200`, e o retry seguinte repetiria o mesmo gasto de captcha.
        return $instancia === '' || $url === '' || $sitekey === '' ? null : compact('instancia', 'url', 'sitekey', 'config');
    }

    /**
     * A SEGUNDA porta do TJSP — a Consulta Processual Unificada, que alcança o acervo do eproc.
     *
     * ## Por que existe
     *
     * Censo de 2026-09-01 sobre 99 processos reais do TJSP com movimentação recente (números
     * tirados do DJEN): o `cpopg` público devolve "Não existem informações disponíveis" para **34**
     * deles — todos com sequência `4xxxxxx`, nativos do eproc. A unificada acha os mesmos 34 pelo
     * mesmo número.
     *
     * 🔴 **E a InfoSimples também não os vê.** Chamada paga real no `4001147-48.2025.8.26.0347`:
     * `code 612`, `billable: true`, R$ 0,20 cobrados por nada. Sem esta porta, trocar a origem paga
     * pela gratuita perderia um terço do acervo ativo — mas ficar na paga perde o MESMO terço e
     * ainda paga.
     *
     * ## Como funciona, e o que custa
     *
     * Só roda DEPOIS de o `cpopg` gratuito dizer "não existe": 43% dos processos fecham antes, a
     * R$ 0,00. Aqui custa ~R$ 0,01 de Turnstile — 20 vezes menos que a consulta paga que não
     * responde.
     *
     * ⚠️ **Sai obrigatoriamente pelo proxy BR, mesmo o TJSP respondendo direto no e-SAJ.** O token
     * do Turnstile é amarrado ao IP que o resolveu: resolver por um endereço e postar por outro
     * devolve recusa SILENCIOSA — o portal responde `200` com o formulário e esconde o motivo num
     * `<textarea id="txaInfraValidacao" style="display:none">`.
     *
     * Devolve `null` quando a porta não se aplica (ver `portaDoEproc()`) ou não respondeu. Quem chamou
     * separa os dois: só a que não se aplica deixa valer o "não localizado" do e-SAJ.
     */
    private function porNumeroNoEproc(array $portal, string $numero): ?RespostaProvider
    {
        if (($porta = $this->portaDoEproc($portal)) === null || $this->saidaEproc === null) {
            return null;
        }

        ['instancia' => $instancia, 'url' => $url, 'sitekey' => $sitekey, 'config' => $config] = $porta;

        $jar = new CookieJar;

        // 1. A página do formulário: dela sai o prefixo de cookie que o POST precisa devolver.
        $formulario = $this->pegar('Consulta unificada: formulário', $url, [], principal: false, viaProxy: true, jar: $jar);

        if ($formulario === null) {
            return null;
        }

        $prefixo = preg_match('/name="hdnInfraPrefixoCookie"[^>]*value="([^"]*)"/i', $this->corpo($formulario), $m)
            ? $m[1]
            : 'TJSP_Eproc_';

        // 2. O Turnstile, resolvido POR TRÁS DO MESMO PROXY que fará o POST.
        $token = $this->capsolver->resolverTurnstile($sitekey, $url, $this->saidaEproc['campos']);

        if ($token === null) {
            return null;
        }

        // 🔴 O gasto acontece AQUI, e a partir daqui TODA saída deste método tem de declará-lo —
        // sucesso, segredo, recusa da porta e "não existe em nenhuma das duas". A versão anterior
        // só o declarava no sucesso, e o desfecho mais comum da segunda porta ("não achei")
        // afirmava `price: 0.0` numa chamada que tinha queimado um Turnstile. Custo invisível não
        // aparece em relatório nenhum — some exatamente onde deveria acusar.
        $this->custoCaptcha += (float) ($config['custo_captcha'] ?? 0.0);

        // 3. O POST. `hdnInfraCaptcha` é cosmético — quem o backend valida é o `cf-turnstile-response`.
        $resposta = $this->postar('Consulta unificada: processo', $url, [
            'instancia' => $instancia,
            'num_processo' => $this->comMascara($numero),
            'hdnInfraCaptcha' => '1',
            'hdnInfraPrefixoCookie' => $prefixo,
            'cf-turnstile-response' => $token,
            'sbmNovo' => 'Consultar',
        ], $jar);

        if ($resposta === null) {
            return null;
        }

        $corpo = $this->corpo($resposta);

        // O erro do eproc mora num textarea invisível. Sem ler, "instância inválida" e "captcha
        // incorreto" passariam por "não achei" — e um deles é falha NOSSA, não ausência do processo.
        if (($erro = $this->eproc->erroDeclarado($corpo)) !== null) {
            // 🔴 O host do 2º grau escreve a ausência no MESMO textarea. Lida como recusa, todo número
            // inexistente saía `retry`: 30 de 30 entre 21/10 e 23/11/2026, com captcha pago em cada.
            // "Na base pública" inclui o sigiloso, e a ressalva vai até a tela e a API.
            if ($this->eproc->naoLocalizado($erro)) {
                $mensagem = 'Processo não localizado na base pública deste tribunal, nem no e-SAJ nem no eproc. '
                    .'Processo em segredo de justiça também não aparece nessa base.';

                return $this->vazio(['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'ressalva_vazio' => $mensagem], $mensagem);
            }

            return $this->falhaDaPorta($erro);
        }

        if ($this->eproc->reconhecida($corpo)) {
            $ficha = $this->eproc->ficha($corpo);

            if ($ficha !== []) {
                $ficha = $this->comTeorDosEventos($url, $ficha, $jar);

                return $this->sucesso([
                    'pagina_atual' => 1,
                    'paginas' => 1,
                    'total_encontrado' => 1,
                    'processos' => [$ficha],
                ]);
            }
        }

        // A unificada roteou de volta para o e-SAJ. Os desfechos dele voltam a valer — inclusive a
        // parede do segredo de justiça, que a unificada repassa igual.
        if ($this->parser->acessoRestrito($corpo)) {
            return $this->restrito($numero);
        }

        // "Não existe em NENHUMA das duas portas" é a única ausência que se pode afirmar.
        return $this->parser->semResultado($corpo)
            ? $this->vazio(['processos' => [], 'pagina_atual' => 1, 'paginas' => 1], 'Processo não localizado neste tribunal, nem no e-SAJ nem no eproc.')
            : null;
    }

    /**
     * Busca o TEOR dos atos do eproc que publicaram documento.
     *
     * ## O que isto resolve
     *
     * A ficha do eproc lista "Despacho" e nada mais; o e-SAJ publica o teor dentro do próprio
     * movimento. Sem isto, a mesma decisão vira uma linha rica num tribunal e um rótulo seco no
     * outro — e o classificador de tier, que lê texto, fica cego justamente onde o prazo nasce.
     *
     * Medido em 2026-09-02 no evento 65 do `4001147-48.2025.8.26.0347`: **dois saltos**
     * (`acessar_documento_publico` devolve um invólucro, e dentro dele mora o
     * `acessar_documento_implementacao` com o conteúdo) trazem o DESPACHO/DECISÃO íntegro,
     * assinado, com código verificador — **sem login e sem captcha novo**.
     *
     * ## As três travas
     *
     * 1. 🔴 **O `hash` da URL do documento é preso à SESSÃO.** Fora dela o portal responde
     *    `Sem acesso ao documento solicitado. Código de segurança inválido.` — 66 bytes, `200`.
     *    Por isso a busca acontece AQUI, dentro da consulta que já pagou o Turnstile, e não num
     *    job depois.
     * 2. 🔴 **Teto de documentos por consulta** (`max_documentos_eproc`). Um processo com 71
     *    eventos pode ter dezenas de documentos, e cada um são DUAS requisições a um servidor
     *    público gratuito. Os mais recentes são os que importam num produto de prazo.
     * 3. ⚠️ **Falha de um documento não derruba a ficha.** O teor é enriquecimento: sem ele o ato
     *    continua válido, com a descrição que o tribunal publicou. É também por isso que ele NÃO
     *    entra no `texto` — ver a migration que criou a coluna `teor`.
     */
    private function comTeorDosEventos(string $urlUnificada, array $ficha, CookieJar $jar): array
    {
        $teto = max(0, (int) config('consultas.providers.esaj.max_documentos_eproc', 5));

        if ($teto === 0 || ($ficha['ultimas_movimentacoes'] ?? []) === []) {
            return $ficha;
        }

        // O `controlador.php` do documento é irmão do `externo_controlador.php` da consulta.
        $base = rtrim(preg_replace('#/[^/]*controlador\.php.*$#', '', $urlUnificada), '/');

        if ($base === '' || $base === $urlUnificada) {
            return $ficha;
        }

        $buscados = 0;

        foreach ($ficha['ultimas_movimentacoes'] as $i => $evento) {
            if ($buscados >= $teto || ! isset($evento['documento_url'])) {
                continue;
            }

            $buscados++;

            if (($teor = $this->teorDoDocumento($base, $evento['documento_url'], $jar)) !== null) {
                $ficha['ultimas_movimentacoes'][$i]['teor'] = $teor;
            }
        }

        return $ficha;
    }

    /**
     * Os dois saltos até o texto do documento, na sessão corrente.
     *
     * O primeiro devolve uma casca com o título ("Evento 65 - DESPADEC1") e o endereço real; o
     * conteúdo só aparece no segundo. Parar no primeiro guardaria um teor que é só o nome do ato.
     */
    private function teorDoDocumento(string $base, string $url, CookieJar $jar): ?string
    {
        $casca = $this->pegarUrlCompleta('Documento do evento', $base, $url, $jar);

        if ($casca === null) {
            return null;
        }

        $corpo = $this->corpo($casca);

        if (! preg_match('#(controlador\.php\?acao=acessar_documento_implementacao[^"\x27 ]+)#i', $corpo, $m)) {
            return null;
        }

        $this->respirar();

        $real = $this->pegarUrlCompleta('Conteúdo do documento', $base, html_entity_decode($m[1]), $jar);

        return $real === null ? $this->textoDoDocumento($corpo) : $this->textoDoDocumento($this->corpo($real));
    }

    /**
     * GET numa URL que já traz a query string pronta.
     *
     * 🔴 `pegar()` não serve aqui, e a razão é silenciosa: ele chama `Http::get($url, $params)`, e
     * o Guzzle trata a opção `query` como SUBSTITUIÇÃO da query da URI — passar `[]` **apaga** a
     * query string que veio embutida. As URLs de documento do eproc carregam `doc`, `evento`,
     * `key` e `hash` ali; sem eles o portal responde `200` com outra página, o padrão do segundo
     * salto não casa e o teor volta `null` sem erro nenhum.
     *
     * Por isso a query é desmontada e entregue como array, que é o que o cliente espera.
     */
    private function pegarUrlCompleta(string $titulo, string $base, string $url, CookieJar $jar): ?Response
    {
        $partes = explode('?', ltrim($url, '/'), 2);
        parse_str($partes[1] ?? '', $params);

        return $this->pegar($titulo, $base.'/'.$partes[0], $params, principal: false, viaProxy: true, jar: $jar);
    }

    /**
     * HTML do documento → texto corrido.
     *
     * O eproc entrega o ato como página inteira, com estilo e cabeçalho do tribunal. Guardar o
     * HTML cru poria marcação dentro de um campo que a tela imprime como texto.
     */
    private function textoDoDocumento(string $html): ?string
    {
        $limpo = preg_replace('#<(script|style)[^>]*>.*?</\1>#si', ' ', $html);
        $texto = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $limpo))));

        // Casca sem conteúdo ("Evento 65 - DESPADEC1 4001147... print") tem algumas dezenas de
        // caracteres. Guardá-la seria gravar o rótulo do ato como se fosse o teor dele.
        return mb_strlen($texto) < 120 ? null : $texto;
    }

    /**
     * POST na consulta unificada, sempre pelo proxy BR e sempre no mesmo pote de biscoitos do GET.
     */
    private function postar(string $titulo, string $url, array $dados, CookieJar $jar): ?Response
    {
        // Ponto recusado no Egresso (`bloqueado`): nada sai — o chamador vê "sem resposta" e dá retry.
        if ($this->saidaEproc === null && $this->ponto !== '' && Egresso::para($this->ponto)->recusa()) {
            return null;
        }

        $timeout = (int) config('consultas.providers.esaj.timeout', 30);

        try {
            $cliente = Http::withHeaders(['User-Agent' => $this->saidaEproc !== null ? self::AGENTE_EPROC : self::UA])
                ->timeout(max($timeout, 60))
                ->asForm()
                ->withOptions(['cookies' => $jar]);

            if (($proxy = $this->saidaEproc['url'] ?? Egresso::para($this->ponto)->url()) !== null) {
                $cliente = $cliente->withOptions(['proxy' => $proxy]);
            }

            $resposta = $cliente->post($url, $dados);
        } catch (\Throwable) {
            return null;
        }

        // O token do Turnstile vai no corpo e é de uso único: guardar a página do comprovante sem
        // ele evita arquivar credencial de terceiro junto da evidência.
        $this->coletarPagina($titulo, 'POST', $url, array_diff_key($dados, ['cf-turnstile-response' => null]), $resposta, false);

        return $resposta->successful() ? $resposta : null;
    }

    /**
     * A segunda porta respondeu, e o que ela disse é que a CHAMADA falhou — não que o processo
     * não exista.
     *
     * `retry` sempre: "Instância inválida" é erro nosso de parâmetro e "Código da imagem (captcha)
     * incorreto" é token recusado. Nenhum dos dois autoriza afirmar nada sobre o acervo.
     */
    private function falhaDaPorta(string $erro): RespostaProvider
    {
        return new RespostaProvider(
            'retry',
            200,
            [],
            'A consulta unificada do TJSP recusou a chamada: '.$erro,
            billable: false,
            price: $this->custoCaptcha,
            paginas: $this->paginasColetadas(),
        );
    }

    /**
     * Completa a ficha do 2º grau com as movimentações que ela NÃO traz.
     *
     * 🔴 No `cposg` a tabela de atos não existe no HTML da ficha: o portal a carrega por AJAX, de
     * 5 em 5, num `carregarMovimentacoesAjax.do?cdProcesso=…&cursor=…`, e cada página só entrega o
     * cursor da seguinte. Medido em 2026-09-01 no `2210819-07.2025.8.26.0000`: ficha com 0 atos,
     * 4 páginas de AJAX, 19 atos.
     *
     * ⚠️ Parar na primeira página devolveria **exatamente a janela de 5 da fonte paga** — ou seja,
     * o motivo inteiro de esta fonte existir iria embora sem nenhum erro aparecer.
     *
     * A cadeia inteira roda no MESMO `CookieJar`: sem o cookie da ficha, o endpoint de AJAX
     * responde o formulário de busca com `200`.
     *
     * @param  array<string, mixed>  $ficha
     * @return array<string, mixed>
     */
    private function comMovimentacoesSobDemanda(array $portal, string $html, array $ficha, CookieJar $jar, bool $naRelacao = false): array
    {
        if (($ficha['ultimas_movimentacoes'] ?? []) !== []) {
            return $ficha;
        }

        $codigo = $this->parser->codigoDasMovimentacoes($html);
        $parametro = 'cdProcesso';
        $teto = max(1, (int) config('consultas.providers.esaj.max_paginas_movimentacao', 60));

        // 🔴 O 1º grau do TJSP entrou no mesmo regime em 2026-10-01, com outro nome de parâmetro
        // (`processo.codigo`) — ver `ProcessoParser::codigoDasMovimentacoesSobDemanda`. Na RELAÇÃO
        // por documento lê só as páginas recentes: 25 fichas × N páginas de 5 seguraria o portal
        // (que é exclusivo por host) por minutos, e o que a varredura compara é o recente. A
        // consulta por NÚMERO segue lendo a trilha inteira.
        if ($codigo === null && ($codigo = $this->parser->codigoDasMovimentacoesSobDemanda($html)) !== null) {
            $parametro = 'processo.codigo';

            if ($naRelacao) {
                $teto = max(1, (int) config('consultas.providers.esaj.max_paginas_movimentacao_relacao', 2));
            }
        }

        if ($codigo === null) {
            return $ficha;
        }

        $url = $portal['base'].'/'.$portal['caderno'].'/carregarMovimentacoesAjax.do';
        $fragmentos = '';
        $cursor = null;

        for ($pagina = 0; $pagina < $teto; $pagina++) {
            if ($pagina > 0) {
                $this->respirar();
            }

            $params = array_filter([$parametro => $codigo, 'cursor' => $cursor], fn ($v) => $v !== null);
            $resposta = $this->pegar('Movimentações do processo', $url, $params, principal: false, viaProxy: $portal['via_proxy'], jar: $jar);

            if ($resposta === null) {
                break;
            }

            $fragmentos .= $this->corpo($resposta);
            $cursor = $this->parser->cursorDasMovimentacoes($this->corpo($resposta));

            if ($cursor === null) {
                break;
            }
        }

        $movimentacoes = $this->parser->ficha($fragmentos)['ultimas_movimentacoes'] ?? [];

        if ($movimentacoes === []) {
            return $ficha;
        }

        // A trilha chegou por outra requisição: o aviso de "não servida" lido na ficha deixou de
        // ser verdade, e mantê-lo faria a linha esconder a contagem real.
        unset($ficha['movimentacoes_nao_servidas']);

        return ['ultimas_movimentacoes' => $movimentacoes] + $ficha;
    }

    /**
     * Caminho 2 — a RELAÇÃO de processos de um CPF/CNPJ, e a ficha de cada um até o teto.
     *
     * Envelope fino sobre `porDocumentoEm()`: aqui só decide se a SEGUNDA porta do mesmo portal
     * (`colegio_recursal`) entra na jogada. Ver `comColegioRecursal()`.
     */
    private function porDocumento(array $portal, string $documento, int $pagina, string $criterio = 'DOCPARTE'): RespostaProvider
    {
        return $this->comColegioRecursal($portal, $documento, $pagina, $this->porDocumentoEm($portal, $documento, $pagina, $criterio), $criterio);
    }

    /**
     * A SEGUNDA porta do 2º grau do TJSP — o Colégio Recursal / Turma de Uniformização
     * (`cposgcr`), acervo separado das Câmaras (`cposg`) no MESMO host.
     *
     * ## Por que roda SEMPRE, não só quando o `cposg` diz "não existe"
     *
     * Diferente da porta do eproc (`porNumeroNoEproc`, que só é chamada depois de a porta
     * principal admitir vazio), aqui a segunda porta precisa ser consultada mesmo com resultado
     * farto na primeira. Medido em 2026-09-19, via DOCPARTE, mesmo CNPJ: INSS deu **495** no
     * `cposg` e **2** no `cposgcr`, interseção zero na página 1. Gatear pela porta principal
     * vazia perderia justamente os casos com MAIS volume nas Câmaras — que são a maioria dos
     * alvos reais.
     *
     * ## O que fica de fora, de propósito (gap documentado)
     *
     * A mescla legada da página 1 declara separadamente os desfechos e a paginação. Não enumera
     * o Colégio inteiro. Quem percorre a relação deve informar `acervo` e manter cursor próprio
     * para cada caderno; a página 2 legada continua sendo somente a das Câmaras.
     *
     * @param  array<string, mixed>  $portal
     */
    private function comColegioRecursal(array $portal, string $documento, int $pagina, RespostaProvider $principal, string $criterio = 'DOCPARTE'): RespostaProvider
    {
        $caderno = $portal['colegio_recursal'] ?? null;

        $dadosPrincipal = $principal->raw['data'][0] ?? null;

        $elegivel = $caderno !== null && $pagina === 1;

        if (! $elegivel) {
            return $principal;
        }

        $portalColegio = ['caderno' => $caderno] + $portal;
        $secundario = $this->porDocumentoEm($portalColegio, $documento, 1, $criterio);

        $itensSecundarios = $secundario->status === 'sucesso'
            ? ($secundario->raw['data'][0]['processos'] ?? [])
            : [];

        $dadosPrincipal ??= [];
        $mesclado = $dadosPrincipal;
        $mesclado['processos'] = array_values(array_reduce(
            array_merge($dadosPrincipal['processos'] ?? [], $itensSecundarios),
            function (array $itens, array $item): array {
                // Recursos distintos podem ter o mesmo CNJ: conservar o endereço de cada ficha.
                $chave = implode('|', [$item['processo'] ?? '', $item['codigo'] ?? '', $item['foro'] ?? '']);
                $itens[$chave] = $item;

                return $itens;
            },
            [],
        ));
        $mesclado['total_encontrado'] = ($dadosPrincipal['total_encontrado'] ?? 0)
            + ($secundario->raw['data'][0]['total_encontrado'] ?? count($itensSecundarios));
        $mesclado['fichas_truncadas'] = ($dadosPrincipal['fichas_truncadas'] ?? 0)
            + ($secundario->raw['data'][0]['fichas_truncadas'] ?? 0);
        $mesclado['acervos'] = [];
        foreach ([$portal['caderno'] => $principal, $caderno => $secundario] as $acervo => $resposta) {
            $dados = $resposta->raw['data'][0] ?? [];
            $valida = in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)
                && ! ($dados['documento_nao_indexado'] ?? false);
            $mesclado['acervos'][$acervo] = [
                'status' => $resposta->status,
                'valida' => $valida,
                'documento_nao_indexado' => (bool) ($dados['documento_nao_indexado'] ?? false),
                'pagina_atual' => $dados['pagina_atual'] ?? 1,
                'paginas' => $dados['paginas'] ?? null,
                'total_encontrado' => $dados['total_encontrado'] ?? null,
            ];
        }
        $mesclado['parcial'] = collect($mesclado['acervos'])->contains(
            fn (array $acervo) => ! $acervo['valida'] || ($acervo['paginas'] ?? 1) > 1,
        );
        if ($mesclado['processos'] !== []) {
            // O impedimento pertence ao acervo que não respondeu, não apaga os achados do outro.
            unset($mesclado['documento_nao_indexado']);
        }
        // A paginação legada continua sendo a das Câmaras. O mapa acima é a autoridade para
        // qualquer afirmação de alcance; o cursor independente usa `acervo`, nunca esta soma.
        $status = $mesclado['processos'] !== [] ? 'sucesso'
            : ($mesclado['parcial'] ? 'indeterminado' : 'nao_encontrado');

        return new RespostaProvider(
            $status,
            200,
            ['data' => [$mesclado]],
            billable: false,
            price: $this->custoCaptcha,
            paginas: $this->paginasColetadas(),
        );
    }

    /**
     * Caminho 2, de fato — a RELAÇÃO de processos de um CPF/CNPJ, e a ficha de cada um até o teto.
     *
     * `$criterio` é o `cbPesquisa` do `search.do`: `DOCPARTE` (documento, `$documento` = CPF/CNPJ) ou
     * `NUMOAB` (`$documento` = OAB já na grafia do e-SAJ). A relação, o captcha e as fichas são os
     * mesmos; só o vazio muda de leitura.
     */
    private function porDocumentoEm(array $portal, string $documento, int $pagina, string $criterio = 'DOCPARTE', bool $semCusto = false): RespostaProvider
    {
        // O jar acompanha o resultado ÚNICO até a trilha sob demanda, que exige a sessão da ficha.
        $jar = new CookieJar;
        $relacao = $this->buscarPorDocumento($portal, $documento, $pagina, jar: $jar, criterio: $criterio);

        // 🔴 Portal com captcha (o `cpopg5` do TJMS) responde o FORMULÁRIO a um GET simples — e
        // formulário vira `retry` eterno. Quem pede captcha se declara no próprio HTML; refazer com
        // o token é o que transforma isso em relação. Medido em 2026-09-11: 500 processos do Itaú.
        if ($this->pedeCaptcha($relacao)) {
            if ($semCusto) {
                return new RespostaProvider('retry', 0, [], 'Captcha exige orçamento autorizado; nenhum solver acionado.', billable: false, price: 0.0, paginas: $this->paginasColetadas());
            }
            $relacao = $this->comCaptcha($portal, $documento, $pagina, $criterio) ?? $relacao;
        }

        if ($relacao === null || ! $this->parser->reconhecida($this->corpo($relacao))) {
            return $this->naoReconhecida($relacao);
        }

        if (isset($portal['foro_relacao'])) {
            $dom = new \DOMDocument;
            $anterior = libxml_use_internal_errors(true);
            try {
                $dom->loadHTML($this->corpo($relacao), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                $publicado = (new \DOMXPath($dom))->evaluate('string(//*[@id="comboForo"]/@value)');
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($anterior);
            }
            if ($publicado !== (string) $portal['foro_relacao']) {
                return new RespostaProvider('retry', 0, [], 'Origem não confirmou o foro solicitado; checkpoint preservado.', billable: false, price: 0.0, paginas: $this->paginasColetadas());
            }
        }

        if ($this->parser->semResultado($this->corpo($relacao))) {
            if ($semCusto && str_starts_with($documento, '0') && $portal['grau_slug'] === 'segundo-grau') {
                return $this->naoIndexado($pagina);
            }
            // A cegueira ao zero à esquerda é do índice por DOCUMENTO; OAB não passa por ela.
            if ($criterio === 'DOCPARTE' && $this->cegoParaZeroAEsquerda($portal, $documento)) {
                return $this->naoIndexado($pagina);
            }

            return $this->vazio(
                ['processos' => [], 'pagina_atual' => $pagina, 'paginas' => 1, 'total_encontrado' => 0],
                $criterio === 'NUMOAB'
                    ? 'Nenhum processo desta OAB consta neste tribunal.'
                    : 'Nenhum processo deste documento consta neste tribunal.',
            );
        }

        // 🔴 Resultado ÚNICO não vem como lista de um: o `search.do` redireciona para a ficha, e a
        // resposta que chega aqui já é o processo. Tratar isso como relação fazia
        // `itensDaRelacao()` colher as âncoras de apenso/incidente que a própria ficha carrega —
        // devolvendo o processo ERRADO, ou nenhum. Medido em 2026-09-01 nos dois desfechos.
        if (! $this->parser->relacaoDeProcessos($this->corpo($relacao))) {
            return $this->umUnicoProcesso($portal, $relacao, $pagina, $jar);
        }

        return $this->abrirRelacao($portal, $this->corpo($relacao), $pagina);
    }

    /**
     * Abre as fichas de uma RELAÇÃO já reconhecida e monta a resposta.
     *
     * Extraído de `porDocumento()` em 2026-09-02 porque o caminho por NÚMERO passou a precisar do
     * mesmo tratamento: no 2º grau um único número CNJ pode ter MAIS DE UM registro — recursos
     * distintos do mesmo processo. Medido no TJAC: `0700728-77.2020.8.01.0007` devolve
     * "2 Processos encontrados", e 2 dos 10 números daquele acervo se comportam assim.
     *
     * Antes desta extração o desfecho era `retry` com "não respondeu num formato reconhecido" —
     * a origem tinha respondido certo, e nós é que só sabíamos ler ficha.
     *
     * @param  array<string, mixed>  $portal
     */
    private function abrirRelacao(array $portal, string $html, int $pagina): RespostaProvider
    {
        $itens = $this->parser->itensDaRelacao($html);
        $total = $this->parser->totalDaRelacao($html) ?? count($itens);
        $teto = $this->somenteRelacao ? 0 : max(1, (int) config('consultas.providers.esaj.max_fichas', 25));

        // Só a relação: o item já traz número e endereço (`codigo`/`foro`), que é tudo o que a
        // carteira precisa. Com teto 0 o laço abaixo não roda e nada mais seria devolvido.
        $processos = $this->somenteRelacao ? $itens : [];
        foreach (array_slice($itens, 0, $teto) as $item) {
            // Fôlego entre fichas. Não é educação decorativa: é uma origem pública e gratuita, e
            // rajada é o que faz um portal ganhar WAF.
            $this->respirar();

            // Pote próprio POR FICHA: o `search.do` amarra a busca ao cookie, e o do 2º grau
            // amarra as páginas de movimentação à mesma sessão da ficha. Um jar por ficha atende
            // aos dois sem deixar estado vazar para a próxima. Ver `pegar()`.
            $jar = new CookieJar;
            $ficha = $this->buscarFicha($portal, $item['codigo'], $item['foro'], principal: false, jar: $jar);

            // Ficha que falhou individualmente não derruba a relação: o número, a classe e o
            // endereçamento já vieram da lista, e a próxima varredura tenta de novo.
            if ($ficha === null || ! $this->parser->reconhecida($this->corpo($ficha))) {
                $processos[] = $item;

                continue;
            }

            $lida = $this->parser->ficha($this->corpo($ficha));

            $processos[] = ($lida === []
                ? $item
                : $this->comMovimentacoesSobDemanda($portal, $this->corpo($ficha), $lida, $jar, naRelacao: true) + $item);
        }

        return $this->sucesso([
            'pagina_atual' => $pagina,
            'pagina_publicada' => $this->parser->paginaDaRelacao($html),
            // A relação pagina de 25 em 25 e o total é declarado pela origem — nunca inferido do
            // que coube na página, que subdeclararia acervo grande.
            'paginas' => (int) ceil($total / 25),
            'total_encontrado' => $total,
            'fichas_truncadas' => max(0, count($itens) - $teto),
            'processos' => $processos,
        ]);
    }

    /**
     * O desfecho de UM resultado só: a ficha veio no lugar da relação.
     *
     * A ficha que chegou já é a completa (o redirect passou pelo `show.do`), então não há
     * segunda requisição a fazer — só ler, e respeitar o segredo de justiça como em qualquer
     * outro caminho.
     */
    private function umUnicoProcesso(array $portal, Response $ficha, int $pagina, ?CookieJar $jar = null): RespostaProvider
    {
        $html = $this->corpo($ficha);

        if ($this->parser->acessoRestrito($html)) {
            return $this->restrito($this->parser->ficha($html)['processo'] ?? '');
        }

        $lida = $this->parser->ficha($html);

        if ($lida === []) {
            return $this->naoReconhecida($ficha);
        }

        if (! $this->somenteRelacao) {
            $lida = $this->comMovimentacoesSobDemanda($portal, $html, $lida, $jar ?? new CookieJar, naRelacao: true);
        }

        return $this->sucesso([
            'pagina_atual' => $pagina,
            'paginas' => 1,
            'total_encontrado' => 1,
            'fichas_truncadas' => 0,
            'processos' => [$lida],
        ]);
    }

    /**
     * `search.do` por documento da parte — a relação paginada.
     *
     * 🔴 **O 2º grau indexa por documento, e isso é o inverso do que o TJSP ensinou.** O `cposg`
     * do TJSP responde "Não existem informações" a `DOCPARTE` — medição correta, generalizada
     * errado para a família. Medido em 2026-09-02 nos portais SAJ6, com o mesmo CNPJ:
     * TJAM `cposgcr` **1.857** · TJMS `cposg5` **783** · TJAL `cposg5` **456** ·
     * TJCE `cposg5` **431** · TJAC `cposg5` **10**. Quem manda o documento é a fonte, via
     * `aceitaBuscaPorDocumento()`; aqui só se monta o conjunto certo de campos.
     *
     * Os nomes seguem a mesma divisão de `buscarPorNumero()`: `dadosConsulta.*` no 1º grau,
     * `dePesquisa` + `localPesquisa.cdLocal` no 2º. Trocar os conjuntos devolve o formulário
     * com `200`.
     */
    private function buscarPorDocumento(array $portal, string $documento, int $pagina, array $extra = [], ?CookieJar $jar = null, string $criterio = 'DOCPARTE'): ?Response
    {
        $url = $portal['base'].'/'.$portal['caderno'].'/search.do';

        // `NUMOAB` usa os MESMOS campos do documento nos dois graus (medido em 2026-09-29 no TJSP
        // `cpopg` e `cposg`). Página 2 em diante pelo `search.do` numa sessão nova também serve —
        // o "múltiplas consultas simultâneas" só aparece quando a MESMA sessão repete a busca.
        $params = [
            'conversationId' => '',
            'cbPesquisa' => $criterio,
            'paginaConsulta' => $pagina,
        ] + ($portal['grau_slug'] === 'segundo-grau'
            ? [
                'dePesquisa' => $documento,
                'dePesquisaNuUnificado' => '',
                'tipoNuProcesso' => 'UNIFICADO',
                // `-1` é o "todos os foros" do combo; sem ele o 2º grau devolve o formulário.
                'localPesquisa.cdLocal' => '-1',
            ]
            : [
                'dadosConsulta.valorConsultaNuUnificado' => '',
                'dadosConsulta.valorConsulta' => $documento,
                'dadosConsulta.tipoNuProcesso' => 'UNIFICADO',
            ]);

        if (isset($portal['foro_relacao'])) {
            $params['cdForo'] = $portal['foro_relacao'];
        }

        // `array_merge`, não `+`: o operador mantém a chave da ESQUERDA e descartaria o token do
        // captcha em silêncio se um dia o conjunto base ganhar o mesmo nome.
        return $this->pegar('Relação de processos da parte', $url, array_merge($params, $extra), viaProxy: $portal['via_proxy'], jar: $jar);
    }

    /**
     * Refaz a relação com o reCAPTCHA v3 que o portal exige, na MESMA sessão que emitiu o token.
     *
     * São três peças, e as três vêm da página — nada é cravado aqui: `_csrf` do formulário,
     * `uuidCaptcha` do `captchaControleAcesso.do`, e o token do `grecaptcha.execute(sitekey,
     * {action})`, cujo par (sitekey, action) é lido do próprio script.
     *
     * ⚠️ **Detecção por RESPOSTA, não por lista de tribunais.** Tribunal que passar a exigir captcha
     * é atendido sem deploy, e quem não exige não gasta uma requisição a mais.
     *
     * @param  array{base: string, caderno: string, via_proxy: bool, custo_captcha?: float}  $portal
     */
    private function comCaptcha(array $portal, string $documento, int $pagina, string $criterio = 'DOCPARTE'): ?Response
    {
        $jar = new CookieJar;
        $campos = $this->camposDoCaptcha($portal, $jar);

        return $campos === null ? null : $this->buscarPorDocumento($portal, $documento, $pagina, $campos, $jar, $criterio);
    }

    /**
     * A resposta é o FORMULÁRIO de busca pedindo captcha (e não relação nem ficha)?
     *
     * Portal com captcha responde `200` com o formulário a um GET simples — e formulário vira
     * `retry` eterno. Quem pede captcha se declara no próprio HTML.
     */
    private function pedeCaptcha(?Response $resposta): bool
    {
        return $resposta !== null
            && ! $this->parser->reconhecida($this->corpo($resposta))
            && str_contains($this->corpo($resposta), 'recaptcha_response_token');
    }

    /**
     * Os três campos que o `search.do` com captcha exige, resolvidos NA MESMA sessão (`$jar`) em
     * que a busca vai ser feita — o token é amarrado a ela. `null` quando a página não trouxe o
     * captcha ou o solver falhou: quem chama devolve o `retry` de sempre, sem chutar.
     *
     * @return array{_csrf: string, uuidCaptcha: string, recaptcha_response_token: string}|null
     */
    private function camposDoCaptcha(array $portal, CookieJar $jar): ?array
    {
        $abertura = $portal['base'].'/'.$portal['caderno'].'/open.do';
        $formulario = $this->pegar('Formulário com captcha', $abertura, [], principal: false, viaProxy: $portal['via_proxy'], jar: $jar);

        if ($formulario === null) {
            return null;
        }

        $html = $this->corpo($formulario);

        if (! preg_match("/grecaptcha\.execute\('([^']+)',\s*\{\s*action:\s*'([^']+)'/", $html, $chave)) {
            return null;
        }

        preg_match('/name="_csrf"[^>]*value="([^"]*)"/', $html, $csrf);

        $uuid = '';
        $desafio = $this->pegar('Captcha do e-SAJ', $portal['base'].'/'.$portal['caderno'].'/captchaControleAcesso.do',
            [], principal: false, viaProxy: $portal['via_proxy'], jar: $jar);

        if ($desafio !== null) {
            $uuid = (string) (json_decode($this->corpo($desafio), true)['uuidCaptcha'] ?? '');
        }

        $token = $this->capsolver->resolverRecaptchaV3($chave[1], $abertura, $chave[2]);

        if ($token === null) {
            return null;
        }

        $this->custoCaptcha += (float) ($portal['custo_captcha'] ?? 0.0);

        return [
            '_csrf' => $csrf[1] ?? '',
            'uuidCaptcha' => $uuid,
            'recaptcha_response_token' => $token,
        ];
    }

    /**
     * `search.do` por número unificado — responde `302` para a ficha.
     *
     * @param  array<string, string>  $extra  os campos do captcha, quando o portal exige (ver `porNumero`)
     */
    private function buscarPorNumero(array $portal, string $numero, ?CookieJar $jar = null, array $extra = []): ?Response
    {
        $url = $portal['base'].'/'.$portal['caderno'].'/search.do';

        // O e-SAJ quer o número PARTIDO: `NNNNNNN-DD.AAAA` de um lado e o foro (4 últimos) de
        // outro. Mandar os 20 dígitos inteiros devolve o formulário de volta, com `200`.
        $formatado = sprintf(
            '%s-%s.%s',
            substr($numero, 0, 7),
            substr($numero, 7, 2),
            substr($numero, 9, 4),
        );

        $comuns = [
            'conversationId' => '',
            'cbPesquisa' => 'NUMPROC',
            'numeroDigitoAnoUnificado' => $formatado,
            'foroNumeroUnificado' => substr($numero, 16, 4),
        ];

        // 🔴 O 1º e o 2º grau NÃO usam os mesmos nomes de campo. O `cpopg` prefixa tudo com
        // `dadosConsulta.`; o 2º grau usa `dePesquisaNuUnificado`/`dePesquisa` e ainda exige
        // `localPesquisa.cdLocal` (o `-1` do combo "todos os foros"). Medido em 2026-09-01: mandar
        // o conjunto do 1º grau ao 2º devolve o FORMULÁRIO de volta com `200` — de novo o
        // desfecho que parece resposta e não é.
        //
        // 🔴 O teste é `grau_slug`, NUNCA o caminho. Comparar com `'cposg'` funcionou enquanto o
        // caminho do 2º grau era só esse; com `cposg5`/`cposgcr` (SAJ6) a comparação vira `false`
        // em silêncio, o 1º grau manda os campos dele ao 2º e o portal devolve o formulário com
        // `200`. É o mesmo desfecho de cima, mas causado por nós.
        $params = $portal['grau_slug'] === 'segundo-grau'
            ? $comuns + [
                'dePesquisaNuUnificado' => $this->comMascara($numero),
                'dePesquisa' => '',
                'tipoNuProcesso' => 'UNIFICADO',
                'localPesquisa.cdLocal' => '-1',
                'paginaConsulta' => 1,
            ]
            : $comuns + [
                'dadosConsulta.valorConsultaNuUnificado' => $this->comMascara($numero),
                'dadosConsulta.valorConsulta' => '',
                'dadosConsulta.tipoNuProcesso' => 'UNIFICADO',
            ];

        return $this->pegar('Processo por número', $url, array_merge($params, $extra), viaProxy: $portal['via_proxy'], jar: $jar);
    }

    /** `show.do` — a ficha completa, endereçada pelo par opaco `(codigo, foro)`. */
    private function buscarFicha(array $portal, string $codigo, string $foro, bool $principal = true, ?CookieJar $jar = null): ?Response
    {
        $url = $portal['base'].'/'.$portal['caderno'].'/show.do';

        return $this->pegar('Ficha do processo', $url, [
            'processo.codigo' => $codigo,
            'processo.foro' => $foro,
        ], $principal, $portal['via_proxy'], $jar);
    }

    /** GET com User-Agent de browser, coletando a página para o comprovante. */
    private function pegar(string $titulo, string $url, array $params, bool $principal = true, bool $viaProxy = false, ?CookieJar $jar = null): ?Response
    {
        // Ponto recusado no Egresso (`bloqueado`): nada sai — o chamador vê "sem resposta" e dá retry.
        if ($this->saidaEproc === null && $this->ponto !== '' && Egresso::para($this->ponto)->recusa()) {
            return null;
        }

        $timeout = $this->timeoutPortal ?? (int) config('consultas.providers.esaj.timeout', 30);

        try {
            $cliente = Http::withHeaders(['User-Agent' => $this->saidaEproc !== null ? self::AGENTE_EPROC : self::UA])
                ->timeout($timeout)
                // 🔴 Pote de biscoitos NOVO a cada requisição, e é uma medição, não zelo.
                //
                // O `search.do` amarra a busca ao cookie de sessão do e-SAJ: com o MESMO cookie, a
                // segunda busca por número devolve **o formulário de volta, com `200`** — não é
                // erro, não é "não existe", é uma página que se parece com uma resposta. Medido em
                // 2026-09-01 sobre 99 processos reais: sessão reusada acertou 3 e devolveu
                // formulário em 96; cookie limpo por requisição acertou 99 de 99.
                //
                // O jar precisa EXISTIR (e não ser `false`) porque o caminho por número é um `302`
                // para o `show.do`, e o redirect depende do cookie emitido na mesma cadeia. O que
                // não pode é o jar sobreviver à requisição seguinte.
                ->withOptions(['cookies' => $jar ?? new CookieJar]);

            if ($viaProxy && ($proxy = $this->saidaEproc['url'] ?? Egresso::para($this->ponto)->url()) !== null) {
                $cliente = $cliente->withOptions(['proxy' => $proxy]);
            }

            $resposta = $cliente->get($url, $params);
        } catch (\Throwable) {
            // Falha de transporte é `null` e vira `retry` lá em cima. Nunca "nada consta": não
            // lemos página nenhuma, então não há o que afirmar sobre o acervo.
            return null;
        }

        $this->coletarPagina($titulo, 'GET', $url, $params, $resposta, $principal);

        return $resposta->successful() ? $resposta : null;
    }

    /**
     * O corpo da resposta em UTF-8 — decidido pelo CONTEÚDO, não pelo cabeçalho.
     *
     * 🔴 As duas portas do TJSP não falam o mesmo idioma de bytes, e o cabeçalho mente nas duas
     * direções. Medido em 2026-09-01: o e-SAJ anuncia `charset=ISO-8859-1` em algumas rotas e
     * entrega UTF-8 válido; o `eproc-consulta` entrega latin-1 de verdade.
     *
     * ⚠️ **Ler latin-1 como se fosse UTF-8 não estoura nada — apaga campo.** Os padrões do parser
     * usam o modificador `/u`, e sobre bytes inválidos o PCRE devolve `null` em silêncio: a ficha
     * do eproc voltou com juiz e valor preenchidos (sem acento) e **sem classe, sem órgão julgador
     * e com 1 movimentação em vez de 10** — todos os campos acentuados sumiram sem um erro
     * aparecer. É o defeito mais caro possível num produto de prazo: dado a menos, com cara de
     * dado completo.
     *
     * Por isso a decisão é do conteúdo: se já é UTF-8 válido, não se toca; se não é, converte-se a
     * partir do charset declarado (cabeçalho, depois `<meta>`), com latin-1 como último recurso.
     */
    private function corpo(Response $resposta): string
    {
        $corpo = $resposta->body();

        if ($corpo === '' || mb_check_encoding($corpo, 'UTF-8')) {
            return $corpo;
        }

        $declarado = null;

        if (preg_match('/charset=["\']?([\w-]+)/i', (string) $resposta->header('Content-Type'), $m)) {
            $declarado = $m[1];
        } elseif (preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($corpo, 0, 4096), $m)) {
            $declarado = $m[1];
        }

        return mb_convert_encoding($corpo, 'UTF-8', $declarado ?: 'ISO-8859-1');
    }

    /** `00419136220068260224` => `0041913-62.2006.8.26.0224`. */
    private function comMascara(string $numero): string
    {
        return preg_replace('/^(\d{7})(\d{2})(\d{4})(\d)(\d{2})(\d{4})$/', '$1-$2.$3.$4.$5.$6', $numero) ?? $numero;
    }

    /**
     * Portal deste slug: `esaj/{tribunal}/{caderno}`.
     *
     * `caderno` é o sistema dentro do e-SAJ: `cpopg` (1º grau) e `cposg` (2º grau) são acervos
     * separados, com URLs próprias — a mesma distinção que a InfoSimples faz entre
     * `primeiro-grau` e `segundo-grau`.
     *
     * @return array{base: string, caderno: string, via_proxy: bool}|null
     */
    private function portalDe(string $slug): ?array
    {
        $partes = explode('/', trim($slug, '/'));

        if (count($partes) < 3 || $partes[0] !== 'esaj') {
            return null;
        }

        $portal = config("consultas.providers.esaj.portais.{$partes[1]}");

        // Aceita a forma curta (só a URL) e a completa (`['url' => …, 'via_proxy' => true]`). A
        // curta existe porque a maioria dos tribunais não precisa de proxy, e obrigar todo mundo a
        // declarar um array só para dizer `false` faria a config mentir sobre a complexidade real.
        $base = is_array($portal) ? (string) ($portal['url'] ?? '') : (string) $portal;

        if ($base === '') {
            return null;
        }

        return [
            'base' => rtrim($base, '/'),
            'caderno' => $this->cadernoDe($portal, $partes[2]),
            'via_proxy' => is_array($portal) && (bool) ($portal['via_proxy'] ?? false),
            // Teto próprio do portal, quando medido. Ver `timeoutDoPortal()`.
            'timeout' => is_array($portal) ? (int) ($portal['timeout'] ?? 0) : 0,
            // A segunda porta do tribunal (eproc), quando existe e quando ela cobre ESTE caderno.
            'unificada' => is_array($portal) ? ($portal['consulta_unificada'] ?? null) : null,
            // A segunda porta do MESMO portal — outro caderno do mesmo host. Ver `comColegioRecursal()`.
            // 🔴 Só no 2º grau: o Colégio Recursal é instância recursal e o `cposgcr` só aceita os
            // campos do 2º grau. No 1º grau ele ia com `dadosConsulta.*`, voltava o formulário e
            // todo vazio do TJSP 1º grau saía INDETERMINADO (11/11 a 23/11/2026).
            'colegio_recursal' => is_array($portal) && $partes[2] === 'segundo-grau' ? ($portal['colegio_recursal'] ?? null) : null,
            'grau_slug' => $partes[2],
            // Captcha é gasto NOSSO: viaja com o portal para `custoCaptcha` nascer declarado.
            'custo_captcha' => is_array($portal) ? (float) ($portal['custo_captcha'] ?? 0.0) : 0.0,
        ];
    }

    /**
     * Quantos segundos esperar ESTE portal — o dele, se declarou; o teto global, se não.
     *
     * Estático e público para o teste cobrar a REGRA sem simular relógio.
     *
     * @param  array<string, mixed>  $portal
     */
    public static function timeoutDoPortal(array $portal): int
    {
        $proprio = (int) ($portal['timeout'] ?? 0);

        return $proprio > 0 ? $proprio : (int) config('consultas.providers.esaj.timeout', 30);
    }

    /**
     * O segmento de caminho do portal, que NEM SEMPRE é `cpopg`/`cposg`.
     *
     * 🔴 Medido em 2026-09-02 no menu que o PRÓPRIO portal publica (`/esaj/api/menus`): o SAJ6
     * renomeou o caminho. O 2º grau vive em `cposg5` no TJAL, TJAC, TJCE e TJMS, e em `cposgcr`
     * no TJAM; o 1º grau do TJMS é `cpopg5`. O veto antigo ("o `cposg` destes devolve 503/404")
     * media o caminho da geração ANTERIOR — não o tribunal. Os quatro acervos respondem, e
     * respondem por DOCUMENTO: 1.857 · 783 · 456 · 431 processos num só CNPJ.
     *
     * Fica em config e não numa tabela aqui porque o caminho é do PORTAL, e o portal muda de
     * geração sem avisar — foi exatamente assim que o `cposg` parou de existir em quatro deles.
     */
    private function cadernoDe(mixed $portal, string $grauSlug): string
    {
        $padrao = $grauSlug === 'segundo-grau' ? 'cposg' : 'cpopg';

        if (! is_array($portal)) {
            return $padrao;
        }

        $caderno = (string) (($portal['cadernos'][$grauSlug] ?? '') ?: $padrao);

        // Caminho só pode ser um segmento simples: valor com barra viraria path traversal na
        // concatenação de `search.do`/`show.do`, que montam a URL por string.
        return preg_match('/^[a-z0-9]+$/i', $caderno) === 1 ? $caderno : $padrao;
    }

    /**
     * Roda uma chamada à porta do eproc com a saída de rede presa a ela, e solta no fim.
     *
     * @template T
     *
     * @param  callable(): T  $chamada
     * @return T|null `null` sem saída nenhuma — a porta não abre, e nenhum captcha é gasto
     */
    private function naSaidaDoEproc(callable $chamada): mixed
    {
        if (($saida = $this->saidaDoEproc()) === null) {
            return null;
        }

        $this->saidaEproc = $saida;

        try {
            return $chamada();
        } finally {
            $this->saidaEproc = null;
        }
    }

    /**
     * Por onde a porta do eproc do TJSP sai — a MESMA saída para o GET, o captcha e o POST.
     *
     * 🔴 O Turnstile do TJSP amarra o token ao IP que o resolveu (ver `CapSolver::resolverTurnstile`):
     * o CapSolver precisa resolver PELO proxy por onde o POST vai sair. O nosso IP de datacenter não
     * serve, porque o CapSolver não sai por ele.
     *
     * 🔴 Até 2026-09-25 a única saída aceita era o proxy da Oracle (`rpa.proxy`), desligado desde a
     * migração de 2026-09-06 e morto (ver `docs/plataforma/egresso-e-proxies.md`). A porta ficou
     * fechada em silêncio por 19 dias: o `4001147-48.2025.8.26.0347` (processo 215) parou de ser
     * relido em 04/09, e todo nativo do eproc virava "não localizado neste tribunal". Agora, sem a
     * Oracle, sai pelo residencial com SESSÃO PEGAJOSA nova por chamada — nó trocado no meio seria
     * token resolvido num IP e gasto em outro. É o mesmo arranjo do Projudi (`ProjudiPublicoProvider`).
     *
     * A Oracle continua na frente quando ligada: é o caminho medido em 2026-09-01, e desligá-la é
     * decisão de config, não deste código.
     *
     * @return array{url: string, campos: array{tipo: string, host: string, porta: int, usuario: string, senha: string}}|null
     */
    private function saidaDoEproc(): ?array
    {
        // A cadeia (Oracle se ligada, senão residencial com sessão NOVA por chamada, senão recusa)
        // mora no App\Support\Egresso\Catalogo, ponto `<tribunal>_esaj_porta_eproc`.
        $tribunal = explode('_esaj_', $this->ponto)[0];
        $saida = Egresso::para($tribunal.'_esaj_porta_eproc', Str::random(10));

        return ($saida->recusa() || ($url = $saida->url()) === null) ? null : ['url' => $url, 'campos' => $saida->campos()];
    }

    /** Pausa entre requisições à mesma origem pública. */
    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.esaj.pausa_ms', 350)) * 1000);
    }

    /**
     * UMA busca por vez em cada PORTAL de tribunal — o teto que faltava (2026-09-14).
     *
     * 🔴 **Por que não é um `rate_limit_por_segundo`.** O `ThrottleProvider` espaça o INÍCIO das
     * chamadas, e isso não resolve o que foi medido: cada busca do e-SAJ dura DEZENAS de segundos,
     * então espaçar partidas em 350 ms ainda deixa três buscas em voo ao mesmo tempo. O que degrada
     * o portal é a CONCORRÊNCIA, não a cadência — medido no TJSP, host de produção:
     *
     * | simultâneas | latência |
     * |---|---|
     * | 1 | 29 s |
     * | 2 | 28,5 · 29,4 s |
     * | **4** | 29,5 · 33,3 · 42,4 · **65,6 s** |
     * | 8 | 2 servidas em 81 s, 2 recusadas com página de erro |
     *
     * Com os antigos 60 s de teto, a nossa PRÓPRIA concorrência empurrava a fonte para fora da
     * venda — foi parte do pisca-pisca de 13/09. Serializado, cada busca vê ~29 s previsíveis em
     * vez de até 66 s. Logo: mutex, não cadência.
     *
     * 🔴 **A chave é o HOST, não o caderno.** `cpopg` (1º grau) e `cposg` (2º) moram no mesmo
     * servidor e disputam o mesmo backend; gatear por caderno deixaria os dois competindo. E é por
     * PORTAL, não por provider: o `esaj` atende 12 tribunais, e um portão único faria o TJAL
     * esperar o TJSP sem nenhum motivo físico.
     *
     * ⚠️ **É best-effort DE PROPÓSITO, e esta é a parte que não pode ser "melhorada".** Se a espera
     * estourar, a busca SEGUE sem o portão — degradando para o comportamento de ontem, que
     * funcionava. Um portão que lança derrubaria o job de uma consulta JÁ PAGA, que é exatamente o
     * defeito que o stress do `ThrottleProvider` encontrou (`LockTimeoutException` não capturada).
     * O job tem teto de 600 s (`queue:work --timeout=600`) e consulta VÁRIAS fontes: segurar 240 s
     * numa delas mataria o lote inteiro. Ver `docs/plataforma/camada-consultas/pausa-entre-consultas.md`.
     *
     * Sondas gratuitas exigem exclusividade mesmo com o gate legado desligado: timeout
     * devolve retry sem leitura e sem liberar a trava de outro processo.
     *
     * O TTL do lock é o teto do portal + folga: processo morto devolve a vez sozinho, em vez de
     * trancar o tribunal até alguém perceber.
     *
     * @param  array<string,mixed>  $portal
     * @param  callable():RespostaProvider  $busca
     */
    private function comPortalExclusivo(array $portal, callable $busca, bool $exigirTrava = false): RespostaProvider
    {
        if (! $exigirTrava && ! (bool) config('consultas.providers.esaj.portal_exclusivo', true)) {
            return $busca();
        }

        $host = parse_url((string) ($portal['base'] ?? ''), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            if ($exigirTrava) {
                return new RespostaProvider('fatal', 0, [], 'Sonda gratuita sem host válido para a trava exclusiva; nenhuma leitura.', billable: false, price: 0.0);
            }

            return $busca();
        }

        $espera = max(0, (int) config('consultas.providers.esaj.espera_portal_s', 90));
        $lock = Cache::lock('consultas:esaj:portal:'.$host, ($this->timeoutPortal ?? 30) + 30);
        $obtido = false;
        $inicio = microtime(true);

        try {
            $obtido = $lock->block($espera);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            if ($exigirTrava) {
                return new RespostaProvider('retry', 0, [], 'Portal ocupado; sonda gratuita preservou a trava e não fez leitura.', billable: false, price: 0.0);
            }
            // Não é erro: é a válvula. Alguém está usando o portal há mais tempo do que estamos
            // dispostos a esperar, e uma busca concorrente é melhor que uma busca que não acontece.
            \Illuminate\Support\Facades\Log::info('e-SAJ: portão do portal cedeu por espera', [
                'host' => $host,
                'esperou_s' => round(microtime(true) - $inicio, 1),
                'teto_s' => $espera,
            ]);
        }

        try {
            if ($exigirTrava && ! $obtido) {
                return new RespostaProvider('retry', 0, [], 'Portal ocupado; sonda gratuita não fez leitura.', billable: false, price: 0.0);
            }

            return $busca();
        } finally {
            // Só devolve o que pegou: liberar lock de outro processo abriria o portal para dois.
            if ($obtido) {
                $lock->release();
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function sucesso(array $data): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [$data]], billable: false, price: $this->custoCaptcha, paginas: $this->paginasColetadas());
    }

    /**
     * CNPJ do Banco do Brasil — o alvo de CONTROLE do guard abaixo.
     *
     * Escolhido por duas propriedades: começa com zero (é o que se quer testar) e litiga em todo
     * tribunal do país, então vazio ali é defeito do portal, não característica do alvo. Medido em
     * 2026-09-11: devolve 485 no TJCE, 263 no TJAM e 154 no TJAC — e **nada** no TJSP, TJAL e TJMS.
     */
    private const CONTROLE_ZERO_A_ESQUERDA = '00000000000191';

    /**
     * A 2ª instância deste portal está CEGA para documento começado em zero?
     *
     * 🔴 **O defeito é da origem e produz "nada consta" FALSO.** Medido em 2026-09-11 com 9 CNPJs
     * iniciados em zero (Banco do Brasil, Telefônica, TIM, Ambev, B3, PagSeguro, Gol, Azul, Banco
     * Pan): todos voltam "Não existem informações" em ~0,1 s no `cposg` do TJSP, em QUALQUER grafia
     * — só dígitos, com máscara, sem os zeros, só a raiz. Os controles sem zero à esquerda
     * respondem (Localiza 303, Magalu 220, Itaú 460, INSS 495), e a busca pelo NOME das mesmas
     * partes devolve centenas de processos. O 1º grau não tem o defeito.
     *
     * **34% dos participantes e 31% dos clientes do nosso cadastro começam com zero.**
     *
     * ⚠️ Não se crava a lista de tribunais de propósito: pergunta-se ao portal, com um alvo cujo
     * acervo é conhecido. Assim TJCE/TJAC/TJAM seguem podendo dizer "nada consta" quando é verdade,
     * e TJSP/TJAL/TJMS voltam a dizer sozinhos no dia em que a origem consertar.
     *
     * @param  array{base: string, caderno: string, via_proxy: bool, grau_slug?: string}  $portal
     */
    private function cegoParaZeroAEsquerda(array $portal, string $documento): bool
    {
        if (! str_starts_with($documento, '0') || ($portal['grau_slug'] ?? '') !== 'segundo-grau') {
            return false;
        }

        // O próprio controle voltando vazio já é a resposta — e evita a recursão de conferi-lo.
        if ($documento === self::CONTROLE_ZERO_A_ESQUERDA) {
            return true;
        }

        return Cache::remember(
            self::chaveCegoZero($portal),
            now()->addHours(6),
            function () use ($portal) {
                $controle = $this->buscarPorDocumento($portal, self::CONTROLE_ZERO_A_ESQUERDA, 1);

                return $controle !== null && $this->parser->semResultado($this->corpo($controle));
            },
        );
    }

    /**
     * A chave do veredito do guard acima — construída em UM lugar só.
     *
     * ⚠️ Ela é lida também de FORA, por `EsajProcessosFonteBase::aplicavelPara()`, que tira da
     * venda o par (portal cego, documento com zero). Duas construções da mesma chave divergiriam
     * em silêncio, e o sintoma seria a fonte continuar sendo cobrada — exatamente o que o gate
     * existe para impedir.
     *
     * @param  array{base: string, caderno: string}  $portal
     */
    private static function chaveCegoZero(array $portal): string
    {
        return 'esaj:cego-zero:'.$portal['base'].'/'.$portal['caderno'];
    }

    /**
     * Este portal JÁ se revelou cego para documento começado em zero?
     *
     * 🔴 **Só responde pelo que está no cache — nunca sonda.** Quem sonda é a consulta, que tem
     * um alvo de verdade e pode gastar uma requisição; `aplicavelPara()` roda antes de tudo, para
     * TODAS as fontes do lote, e sondar ali transformaria a montagem do lote em dezenas de
     * chamadas externas. Enquanto o cache está frio a fonte segue à venda e o veredito honesto do
     * guard (INDETERMINADO) protege o cliente — o que este método impede é a REPETIÇÃO da cobrança
     * pelas 6 h seguintes.
     *
     * Portal que consertar volta a vender sozinho quando o cache expira; portal que adoecer sai da
     * venda sozinho na primeira consulta que o revelar. A lista de tribunais segue não cravada.
     */
    public function portalJaSeRevelouCego(string $slug): bool
    {
        $portal = $this->portalDe($slug);

        if ($portal === null || ($portal['grau_slug'] ?? '') !== 'segundo-grau') {
            return false;
        }

        return (bool) Cache::get(self::chaveCegoZero($portal), false);
    }

    /**
     * O portal não indexa este documento: resposta SEM veredito, que a fonte transforma em
     * INDETERMINADO. Nunca `vazio()` — "nada consta" é uma AFIRMAÇÃO, e aqui não se pode fazê-la.
     */
    private function naoIndexado(int $pagina): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [[
            'pagina_atual' => $pagina,
            'paginas' => 1,
            'total_encontrado' => 0,
            'processos' => [],
            'documento_nao_indexado' => true,
        ]]], billable: false, price: $this->custoCaptcha, paginas: $this->paginasColetadas());
    }

    /** @param array<string, mixed> $data */
    private function vazio(array $data, string $mensagem): RespostaProvider
    {
        return new RespostaProvider('nao_encontrado', 200, ['data' => [$data]], $mensagem, billable: false, price: $this->custoCaptcha, paginas: $this->paginasColetadas());
    }

    /**
     * O processo EXISTE e está atrás da senha (segredo de justiça / Res. 121 do CNJ).
     *
     * 🔴 Terceiro desfecho, e precisa ser `retry` — **nunca** `nao_encontrado`. Medido em
     * 2026-09-01: 21 de 99 processos ativos do TJSP respondem assim. Chamar isto de "nada consta"
     * apagaria do acervo um processo que existe; chamar de sucesso gravaria uma ficha vazia por
     * cima de uma cheia.
     *
     * ⚠️ A InfoSimples cobra R$ 0,20 pelo mesmo processo e devolve `code 200` com **todos os
     * campos em branco** (medido no `1008102-66.2025.8.26.0309`). Declarar a parede é mais honesto
     * que entregar um registro vazio que parece processo sem movimentação.
     *
     * A pausa de retry não resolve o segredo — o que resolve é senha, que não temos. O valor está
     * em o motor DIZER isso, em vez de mentir em qualquer das duas direções.
     */
    private function restrito(string $numero): RespostaProvider
    {
        return new RespostaProvider(
            'retry',
            200,
            [],
            sprintf(
                'O processo %s corre em segredo de justiça: o portal exige senha do processo e não '
                .'expõe partes nem movimentações à consulta pública.',
                $this->comMascara($numero),
            ),
            billable: false,
            price: $this->custoCaptcha,
            paginas: $this->paginasColetadas(),
        );
    }

    /**
     * A página não foi reconhecida como e-SAJ.
     *
     * 🔴 `retry`, **nunca** `nao_encontrado`. Layout novo, WAF ou portal fora do ar não são
     * ausência de processo — e afirmar "nada consta" com base numa página que não sabemos ler é
     * exatamente o defeito que faz um cliente perder prazo.
     *
     * 🔴 **Duas coisas diferentes caíam aqui com o mesmo texto**, e a distinção é de VENDA: página
     * que mudou de forma é defeito NOSSO (tira a fonte da venda na hora); o banner "Não foi possível
     * executar esta operação" é a ORIGEM dizendo não agora, e só merece insistência. Medido em
     * 2026-09-13, quando o 2º grau do TJSP passou a servir esse banner depois de uma hora de
     * medições nossas — e o canário o tirou da venda como se o portal tivesse mudado.
     */
    private function naoReconhecida(?Response $resposta): RespostaProvider
    {
        $corpo = $resposta === null ? '' : $this->corpo($resposta);

        return new RespostaProvider(
            'retry',
            $resposta?->status() ?? 0,
            [],
            str_contains($corpo, 'Não foi possível executar esta operação')
                ? self::ORIGEM_OCUPADA
                : 'O e-SAJ não respondeu num formato reconhecido.',
            billable: false,
            price: $this->custoCaptcha,
            paginas: $this->paginasColetadas(),
        );
    }
}
