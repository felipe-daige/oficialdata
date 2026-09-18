<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Tjrj\CertidaoTjrjDocumento;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidões de distribuição do TJRJ pelo CJE — Certidão Judicial Eletrônica, da Corregedoria Geral
 * da Justiça do RJ. Robô nosso, **R$ 0,00 de provedor**: a origem é gratuita por determinação do
 * CNJ e não pede cadastro.
 *
 * Substitui o caminho da revenda (`tribunal/tjrj/pedido-cert`), que está FORA DO AR desde
 * 2026-08-01 e foi remedido em 2026-09-14: `605` (timeout), `billable:false`, nada protocolado.
 *
 * ## O contrato, medido em 2026-09-17 andando o assistente até o Resumo — sem finalizar nenhum
 *
 * A sessão é do servidor (`ASP.NET_SessionId`): as 6 telas não carregam estado no corpo, então o
 * pedido inteiro é UMA conversa com UM cookie jar. Perder o jar no meio é perder o requerimento.
 *
 * ```
 * GET  /certidao/judicial/selecionarComarcas              abre a sessão
 * ── ramo CAPITAL (Capital · Niteroi · Campos) ────────────────────────────────────
 * GET  /certidao/judicial/solicitarCapital?comarca=X      a comarca vem pela PORTA
 * POST /certidao/Judicial/CadastrarequerenteCapital       TipoModelo=CVCapital|FCCapital
 * POST /certidao/judicial/validarequerenteCapital         <requerente>
 * ── ramo INTERIOR (as 78 comarcas) ───────────────────────────────────────────────
 * GET  /certidao/judicial/solicitar → GET /certidao/judicial/acoes
 * POST /certidao/judicial/cadastrarequerente              TipoModelo=CV|FC & add=Continuar
 * POST /certidao/judicial/validarequerente                <requerente>
 * ─────────────────────────────────────────────────────────────────────────────────
 * POST /certidao/judicial/validarequerido                 <requerido>
 *        capital  → /finalidadePessoa   (só FinalidadeCombo)
 *        interior → /finalidade         (FinalidadeCombo + Comarca)
 * POST /certidao/judicial/validafinalidade                FinalidadeCombo & CompFinalidade [& Comarca]
 *        → /resumo, com o hCaptcha
 * POST /certidao/judicial/validaresumo                    ReCAPTCHA=<token>     ← O ATO
 * ```
 *
 * 🔴 **`/AdicionarRequerido` NÃO entra no caminho, e essa é a correção mais cara desta medição.**
 * O contrato anotado na spec (§2.3) mandava adicionar a parte por ali e depois postar um
 * `/validarequerido` VAZIO. Medido: o botão "Adicionar" existe para incluir partes EXTRA, e depois
 * dele o "Continuar" leva o formulário em branco — a tela volta para si mesma com erro de validação
 * e o requerimento morre ali, nos DOIS ramos. O caminho certo é postar o requerido direto no
 * `/validarequerido`, que é o que a tela faz quando a pessoa clica "Continuar" com os campos
 * preenchidos (e eles vêm preenchidos sozinhos, pelo `ImpReq`).
 *
 * 🔴 **O campo do token chama-se `ReCAPTCHA` e o widget é hCaptcha.** O nome é herança do portal;
 * quem manda é o `hcaptcha.render('divRecaptcha', {sitekey: '62febbd2-…'})` da página.
 *
 * 🔴 **E a tarefa vai ao 2Captcha como INVISÍVEL, embora a página renderize o widget visível**
 * (`render=explicit`, sem `size:'invisible'`). Ler a página e seguir o que ela diz foi o erro:
 * medido em 2026-09-17 contra este sitekey, `isInvisible=false` voltou *"Workers could not solve
 * the Captcha"* nas duas tentativas (uma delas depois de 162 s), e `isInvisible=true` entregou
 * token em 68 s. Quem decide aqui é o que o serviço resolve, não o que o HTML declara.
 *
 * 🔴 **Captcha e navegação saem pelo MESMO endereço, por construção.** O token do hCaptcha nasce
 * amarrado ao IP de quem o resolveu; resolver por um endereço e postar por outro devolve token bem
 * formado que a origem recusa, com sintoma indistinguível de "captcha errado". Aqui não há como
 * divergirem: {@see self::proxy()} é lido UMA vez e vai ao cliente HTTP e ao 2Captcha juntos.
 * O CapSolver não serve: descontinuou o hCaptcha (medido contra este mesmo sitekey em 2026-09-14).
 *
 * ⚠️ **`CompFinalidade` é texto simples.** "Habilitacao em licitacao - art. 69 II Lei 14.133/2021"
 * foi RECUSADO pela origem (volta à tela da finalidade, sem recado); "Licitacao" passou. Não mandar
 * pontuação de citação legal nem barra.
 *
 * ## Etapa 2 — conferir é grátis e não tem captcha
 *
 * `POST /certidao/judicial/visualizar` com um campo só (`NumeroCertidao` = o número do
 * REQUERIMENTO) devolve a TABELA do pedido: situação, comarca, finalidade, emissão, validade e o
 * link do documento. O download é `GET /certidao/judicial/fazerdownload?codigoCertidao=…` — e
 * **não** o `POST /baixar`, que pertence à tela de validação e devolve HTML aqui. Tudo HTTP puro e
 * idempotente: o ato caro tem captcha uma vez; a conferência se repete à vontade.
 *
 * Número que não existe — e requerimento ainda não emitido — devolve *"A sua busca não encontrou
 * resultados"*; quem decide se insiste é a FONTE, com teto de tentativas.
 *
 * 🟢 **A emissão é MUITO mais rápida que os 8 dias declarados.** O requerimento `2026.6932155.102-1`
 * (cível, Capital, 2026-09-17) já estava *"Pronto para Download"* na primeira conferência, minutos
 * depois do protocolo. O prazo do portal continua sendo o que se promete ao cliente — prometer o
 * medido seria vender o melhor caso de uma origem que não o garante.
 *
 * Contrato e medições: `docs/verticais/advocacia/certidoes-distribuicao-nacional.md` §2.3 e §2.4.
 */
class TjrjCertidoesProvider implements ConsultaProvider
{
    /** Navegador declarado — mesma razão do `SajCertidoesProvider`: a origem espera cliente comum. */
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    /** O que o CJE responde quando o número não existe — ou quando ainda não virou certidão. */
    private const SEM_RESULTADO = 'não encontrou resultados';

    /** O guarda do assistente quando a sessão perdeu um passo. Nunca é veredito. */
    private const FLUXO_INCOMPLETO = 'fluxo completo';

    /** O que ESTA chamada gastou de fato, em R$: o token do captcha, quando houve. */
    private float $custo = 0.0;

    public function __construct(private ?TwoCaptcha $captcha = null) {}

    public function nome(): string
    {
        return 'tjrj_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->custo = 0.0;

        return match ($slug) {
            'tjrj-certidoes/pedido' => $this->pedido($params),
            'tjrj-certidoes/obter' => $this->obter($params),
            default => $this->resposta('fatal', "Slug desconhecido no CJE do TJRJ: {$slug}"),
        };
    }

    /**
     * Etapa 1 — protocola o requerimento. O POST em `/validaresumo` é ATO no tribunal.
     *
     * Tudo que acontece ANTES dele é navegação sem consequência, e por isso qualquer falha até ali
     * volta `retry` com a consciência limpa: nada foi pedido. Depois dele o desfecho é ambíguo por
     * natureza, e o tratamento está em {@see self::semResposta()}.
     */
    private function pedido(array $params): RespostaProvider
    {
        $jar = new CookieJar;
        $base = $this->base();
        $capital = ($params['ramo'] ?? '') === 'capital';
        $competencia = (string) ($params['competencia'] ?? '');

        if ($competencia === '') {
            return $this->resposta('fatal', 'Pedido ao TJRJ sem a competência da certidão.');
        }

        if ($this->pegar($base.'/certidao/judicial/selecionarComarcas', $jar) === null) {
            return $this->resposta('retry', 'O CJE do TJRJ não respondeu à abertura do requerimento.');
        }

        $abriu = $capital
            ? $this->abrirCapital(
                $base,
                $jar,
                // A Capital tem modelos próprios, e nem sempre é `<competência>Capital` — ver
                // `TjrjDistribuicaoFonteBase::competenciaCapital()`. Quem sabe o modelo é a fonte.
                (string) ($params['competencia_capital'] ?? $competencia.'Capital'),
                (string) ($params['comarca'] ?? ''),
            )
            : $this->abrirInterior($base, $jar, $competencia);

        if ($abriu !== null) {
            return $abriu;
        }

        // ── requerente ────────────────────────────────────────────────────────────────────────
        // 🔴 O requerente é o PRÓPRIO consultado, e `ImpReq` copia os dados dele para a pesquisa.
        // É o que a revenda já fazia e o que mantém o teto da origem (10 requerimentos por dia por
        // REQUERENTE, escrito na home do CJE) valendo POR ALVO em vez de valer para a plataforma
        // inteira — com a nossa caixa no e-mail, que é por onde o tribunal responde.
        $pf = strtoupper((string) ($params['tipo_pessoa'] ?? '')) === 'PF';
        $documento = (string) Documento::formatar(Documento::normalizar((string) ($params['documento'] ?? '')));
        $nome = trim((string) ($params['nome'] ?? ''));

        $requerente = $this->postar($base.'/certidao/judicial/validarequerente'.($capital ? 'Capital' : ''), [
            ['TipoPessoa', $pf ? 'F' : 'J'],
            ['Nome', $nome],
            ['Documento', $documento],
            ['Email', trim((string) ($params['email'] ?? ''))],
            ['Telefone', (string) config('advocacia.tjrj.telefone', '')],
            // O par do checkbox ASP.NET: os dois valores juntos significam MARCADO.
            ['ImpReq', 'true'],
            ['ImpReq', 'false'],
        ], $jar, $base.'/certidao/judicial/cadastrarequerente');

        if ($requerente === null) {
            return $this->resposta('retry', 'O CJE do TJRJ não respondeu ao cadastro do requerente.');
        }

        // ── requerido (o item pesquisado) ─────────────────────────────────────────────────────
        // Ver o 🔴 do docblock: vai direto daqui, NUNCA por `/AdicionarRequerido`.
        $requerido = $this->postar($base.'/certidao/judicial/validarequerido', [
            ['TipoPessoa', $pf ? 'F' : 'J'],
            ['Nome', $nome],
            ['Documento', $documento],
            ['IndDocumentoNPI', 'false'],
            // Só PF traz nascimento; PJ e PF sem o dado vão em branco, que o CJE aceita (medido).
            ['DataNascimento', $pf ? trim((string) ($params['data_nascimento'] ?? '')) : ''],
            ...$this->filiacao('NomeMae', 'IndMaeNPI', $pf ? (string) ($params['nome_mae'] ?? '') : ''),
            ...$this->filiacao('NomePai', 'IndPaiNPI', $pf ? (string) ($params['nome_pai'] ?? '') : ''),
        ], $jar, $base.'/certidao/judicial/cadastrarequerido');

        if ($requerido === null) {
            return $this->resposta('retry', 'O CJE do TJRJ não respondeu ao cadastro do item pesquisado.');
        }

        if (! $this->naTela($requerido, 'FinalidadeCombo')) {
            return $this->recusaDoAssistente($requerido, 'não aceitou os dados do consultado');
        }

        // ── finalidade (e a comarca, no interior) ─────────────────────────────────────────────
        $finalidade = [
            ['FinalidadeCombo', (string) ($params['finalidade'] ?? '')],
            ['CompFinalidade', (string) ($params['complemento'] ?? '')],
        ];

        if (! $capital) {
            $finalidade[] = ['Comarca', (string) ($params['comarca_id'] ?? '')];
        }

        $resumo = $this->postar($base.'/certidao/judicial/validafinalidade', $finalidade, $jar,
            $base.'/certidao/judicial/finalidade');

        if ($resumo === null) {
            return $this->resposta('retry', 'O CJE do TJRJ não respondeu à finalidade do requerimento.');
        }

        $siteKey = $this->siteKey($resumo->body());

        if ($siteKey === null) {
            return $this->recusaDoAssistente($resumo, 'não chegou ao resumo do requerimento');
        }

        // ── o captcha, e só então o ato ───────────────────────────────────────────────────────
        $token = $this->resolverCaptcha($siteKey, $base.'/certidao/judicial/resumo');

        if ($token === null) {
            return $this->resposta('retry', 'O captcha do CJE não foi resolvido — nada foi protocolado no TJRJ.');
        }

        $this->custo += (float) config('consultas.providers.tjrj_certidoes.custo_captcha', 0.03);

        $contexto = [
            'competencia' => $competencia,
            'comarca' => $params['comarca'] ?? $params['comarca_id'] ?? null,
            'email_envio' => $params['email'] ?? null,
        ];

        $envio = $this->postar($base.'/certidao/judicial/validaresumo', [['ReCAPTCHA', $token]], $jar,
            $base.'/certidao/judicial/resumo');

        if ($envio === null) {
            return $this->semResposta($contexto);
        }

        $numero = $this->numeroDoRequerimento($envio->body());

        if ($numero === null) {
            return $this->semNumero($envio, $contexto);
        }

        Log::warning('tjrj: requerimento PROTOCOLADO no tribunal', $contexto + ['numero_requerimento' => $numero]);

        return $this->resposta('sucesso', null, [
            'numero_requerimento' => $numero,
            'email_envio' => $params['email'] ?? null,
            'competencia' => $competencia,
        ]);
    }

    /**
     * O par de campos de filiação: o nome quando existe, ou "Não Informado" com o indicador marcado
     * — é exatamente o que a tela manda quando a caixa "Não é possível informar" está marcada.
     * Filiação não se aplica a PJ, e em PF é opcional (medido nos dois ramos em 2026-09-17).
     *
     * @return list<array{0:string,1:string}>
     */
    private function filiacao(string $campo, string $indicador, string $nome): array
    {
        $nome = trim($nome);

        return $nome !== ''
            ? [[$campo, $nome], [$indicador, 'false']]
            : [[$campo, 'Não Informado'], [$indicador, 'true']];
    }

    /** Ramo da Capital: a comarca vem pela porta e os modelos levam o sufixo `Capital`. */
    private function abrirCapital(string $base, CookieJar $jar, string $modelo, string $comarca): ?RespostaProvider
    {
        if ($comarca === '') {
            return $this->resposta('fatal', 'Pedido ao ramo da Capital do CJE sem a comarca da porta.');
        }

        $porta = $base.'/certidao/judicial/solicitarCapital?comarca='.rawurlencode($comarca);

        if ($this->pegar($porta, $jar) === null) {
            return $this->resposta('retry', "O CJE do TJRJ não abriu a porta da comarca {$comarca}.");
        }

        return $this->postar($base.'/certidao/Judicial/CadastrarequerenteCapital',
            [['TipoModelo', $modelo]], $jar, $porta) === null
                ? $this->resposta('retry', 'O CJE do TJRJ não respondeu à escolha da competência.')
                : null;
    }

    /**
     * Ramo do interior: `/solicitar` é a porta POR FINALIDADE e `/acoes` é a porta por COMPETÊNCIA
     * — e a segunda só existe depois da primeira (sem ela, `/acoes` estoura no próprio portal, com
     * `Object reference not set` na view da trilha). As duas são GET e não custam nada.
     */
    private function abrirInterior(string $base, CookieJar $jar, string $competencia): ?RespostaProvider
    {
        $solicitar = $base.'/certidao/judicial/solicitar';

        if ($this->pegar($solicitar, $jar) === null || $this->pegar($base.'/certidao/judicial/acoes', $jar) === null) {
            return $this->resposta('retry', 'O CJE do TJRJ não abriu a escolha de competência.');
        }

        return $this->postar($base.'/certidao/judicial/cadastrarequerente',
            [['TipoModelo', $competencia], ['add', 'Continuar']], $jar, $solicitar) === null
                ? $this->resposta('retry', 'O CJE do TJRJ não respondeu à escolha da competência.')
                : null;
    }

    /**
     * Etapa 2 — busca a certidão pelo número do requerimento. Gratuita, sem captcha, idempotente.
     *
     * Duas requisições porque são dois passos do portal: `visualizar` responde se o requerimento
     * virou certidão — e só ela dá o LINK do documento, que por isso nunca é montado à mão.
     */
    private function obter(array $params): RespostaProvider
    {
        $jar = new CookieJar;
        $base = $this->base();
        $numero = trim((string) ($params['numero_requerimento'] ?? ''));

        if ($numero === '') {
            return $this->resposta('fatal', 'Conferência no TJRJ sem o número do requerimento.');
        }

        $tela = $base.'/certidao/judicial/visualizar';

        if ($this->pegar($tela, $jar) === null) {
            return $this->resposta('retry', 'O CJE do TJRJ não respondeu à tela de conferência.');
        }

        $visualizar = $this->postar($tela, [['NumeroCertidao', $numero]], $jar, $tela);

        if ($visualizar === null) {
            return $this->resposta('retry', 'O CJE do TJRJ não respondeu à conferência do requerimento.');
        }

        $pagina = $visualizar->body();
        $link = $this->linkDoDocumento($pagina, $numero);

        if ($link === null) {
            // Sem link não há documento: ou o requerimento ainda não virou certidão, ou o número
            // não existe. A origem não distingue os dois, e a fonte trata como "ainda em fila".
            return $this->resposta('erro_participante', $this->situacao($pagina)
                ?? 'O TJRJ ainda não emitiu a certidão deste requerimento.');
        }

        $pdf = $this->pegar($this->absoluta($base, $link), $jar)?->body() ?? '';

        if (! str_starts_with($pdf, '%PDF')) {
            return $this->resposta('retry', 'O TJRJ marcou a certidão como pronta mas não entregou o documento.');
        }

        $doc = CertidaoTjrjDocumento::de($pdf);
        $daTela = $this->dadosDaTela($pagina);

        return $this->resposta('sucesso', null, [
            'numero_requerimento' => $doc->numeroRequerimento() ?? $numero,
            // O CIC é o que valida o documento no site do tribunal — é ele que vai para o card.
            'certidao_codigo' => $doc->codigo(),
            'emissao_data' => $doc->emissao() ?? ($daTela['emissao'] ?? null),
            // A validade vem da TELA quando o tribunal a publica; senão, dos 90 dias que o próprio
            // documento declara. Nunca das duas ao mesmo tempo.
            'data_validade' => $daTela['validade'] ?? null,
            'validade_dias' => CertidaoTjrjDocumento::VALIDADE_DIAS,
            'nada_consta' => $doc->nadaConsta(),
            'natureza' => $doc->natureza(),
            'comarca' => $doc->comarca() ?? ($daTela['comarca'] ?? null),
            'periodo' => $doc->periodo(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => Documento::normalizar((string) ($params['documento'] ?? '')),
            // A origem serve o PDF na sessão, não por URL estável: vão os bytes, e o motor arquiva.
            'comprovante_bytes_base64' => base64_encode($pdf),
        ]);
    }

    /**
     * O link de download da linha DESTE requerimento, ou `null` quando a tabela não o oferece.
     *
     * O link é lido da página, não montado: é a própria origem dizendo que o documento existe. O
     * `codigoCertidao` é conferido contra o número pedido porque a tabela é uma LISTA — casar a
     * linha errada entregaria a certidão de outro pedido.
     */
    private function linkDoDocumento(string $html, string $numero): ?string
    {
        if (! preg_match_all('#href="([^"]*fazerdownload\?codigoCertidao=([^"&]+)[^"]*)"#i', $html, $m, PREG_SET_ORDER)) {
            return null;
        }

        foreach ($m as $achado) {
            if (urldecode($achado[2]) === $numero) {
                return html_entity_decode($achado[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return null;
    }

    /** A situação que a tabela imprime ("Em processamento"), como recado ao cliente. */
    private function situacao(string $html): ?string
    {
        $texto = $this->texto($html);

        if (mb_stripos($texto, self::SEM_RESULTADO) !== false) {
            return null;
        }

        // "Pré Análise" é a triagem HUMANA do tribunal, e foi o que a criminal recebeu no primeiro
        // pedido real (2026-09-17): o pedido segue vivo e a conferência continua — de graça.
        return preg_match('/(Pr[éeè]\s*-?\s*An[áa]lise|Em\s+\p{L}+|Aguardando\s+\p{L}+)/iu', $texto, $m)
            ? 'O TJRJ ainda não liberou a certidão (situação: '.trim($m[1]).').'
            : null;
    }

    /**
     * Emissão, validade e comarca como a TABELA os publica — a rede de segurança para quando o PDF
     * mudar de layout.
     *
     * @return array{emissao?:string,validade?:string,comarca?:string}
     */
    private function dadosDaTela(string $html): array
    {
        $texto = $this->texto($html);
        $datas = preg_match_all('/\b(\d{2}\/\d{2}\/\d{4})\b/', $texto, $m) ? $m[1] : [];

        return array_filter([
            'emissao' => $datas[0] ?? null,
            'validade' => $datas[1] ?? null,
            'comarca' => preg_match('/Comarca d[aeo]s?\s+([^\d]{2,40}?)\s+\d{2}\/\d{2}\/\d{4}/iu', $texto, $c)
                ? trim($c[1])
                : null,
        ]);
    }

    /**
     * O envio não teve resposta — e este é o desfecho ambíguo: o ato PODE existir no tribunal.
     *
     * Volta `retry` (não cobra) e deixa o rastro no log. O reteste cria um requerimento novo, o que
     * é aceitável aqui porque a origem é gratuita e o CJE aceita requerimentos repetidos — ao
     * contrário do SAJ, que tem aviso de duplicidade e por isso pode ser retestado com segurança.
     * O que não se pode é cobrar por um ato que não se sabe se existiu.
     */
    private function semResposta(array $contexto): RespostaProvider
    {
        Log::warning('tjrj: envio do requerimento sem resposta — o tribunal pode ter protocolado', $contexto);

        return $this->resposta('retry', 'O CJE do TJRJ não respondeu ao envio do requerimento.');
    }

    /**
     * O ato foi aceito e o número não foi lido — ou o ato não aconteceu. Os dois casos chegam aqui,
     * e a diferença está no corpo: recusa de captcha tem recado, e a tela final não.
     *
     * Sem o número não há etapa 2: a correlação sai vazia e o motor trata como falha, estornando.
     * O e-mail do requerimento ainda chega ao sub-endereço do pedido, que é o segundo fio.
     */
    private function semNumero(Response $envio, array $contexto): RespostaProvider
    {
        $recado = $this->recado($envio->body());

        Log::error('tjrj: envio concluído sem número de requerimento legível', $contexto + [
            'http' => $envio->status(),
            'recado' => $recado,
        ]);

        return $this->resposta('retry', $recado !== null
            ? 'O CJE do TJRJ recusou o envio: '.$recado
            : 'O CJE do TJRJ não devolveu o número do requerimento.');
    }

    /** O assistente voltou para uma tela que não é a esperada — nunca vira veredito. */
    private function recusaDoAssistente(Response $resposta, string $onde): RespostaProvider
    {
        $recado = $this->recado($resposta->body());

        Log::warning("tjrj: o assistente {$onde}", ['recado' => $recado, 'url' => $resposta->effectiveUri()?->__toString()]);

        return $this->resposta('retry', "O CJE do TJRJ {$onde}".($recado !== null ? ": {$recado}" : '.'));
    }

    /**
     * O token do hCaptcha, pelo 2Captcha, saindo pelo MESMO endereço que vai postar.
     *
     * `invisivel: true` apesar de o widget ser visível na página — medido, ver o 🔴 do docblock.
     */
    private function resolverCaptcha(string $siteKey, string $pagina): ?string
    {
        $token = $this->captcha()->resolverHCaptcha(
            $siteKey,
            $pagina,
            proxy: $this->proxy(),
            invisivel: true,
            userAgent: self::UA,
            // Espera MAIOR que o padrão de 180 s: medido em 2026-09-17, este sitekey resolve entre
            // 68 s e mais de 3 min, e 2 de 3 pedidos morriam por estouro de espera — não por
            // recusa. Aqui falhar custa só tempo (nada é protocolado, nada é cobrado), enquanto
            // desistir cedo obriga o cliente a repetir a compra.
            tetoSegundos: (int) config('consultas.providers.tjrj_certidoes.espera_captcha_s', 420),
        );

        return filled($token) ? $token : null;
    }

    /**
     * O endereço de saída — o mesmo para o navegador e para o captcha.
     *
     * Quando o proxy BR não está ligado, os dois vão diretos: a produção fica em São Paulo e o CJE
     * responde a ela sem barreira (medido em 2026-09-17, 0,1 s). O que não pode é um ir por um lado
     * e o outro por outro.
     *
     * @return array{ativo?:bool,host?:string,porta?:int,usuario?:string,senha?:string,tipo?:string}
     */
    private function proxy(): array
    {
        if (! (bool) config('consultas.providers.tjrj_certidoes.via_proxy', false)) {
            return [];
        }

        return (array) config('rpa.proxy', []);
    }

    /** URL absoluta a partir do que o HTML trouxe — o portal escreve o link com caminho da raiz. */
    private function absoluta(string $base, string $local): string
    {
        if (str_starts_with($local, 'http')) {
            return $local;
        }

        // `/CJE/certidao/...` já traz o prefixo que `base` contém: colar os dois duplicaria o `/CJE`.
        $host = (string) parse_url($base, PHP_URL_SCHEME).'://'.(string) parse_url($base, PHP_URL_HOST);

        return str_starts_with($local, '/') ? $host.$local : $base.'/'.$local;
    }

    private function base(): string
    {
        return rtrim((string) config('consultas.providers.tjrj_certidoes.url', 'https://www3.tjrj.jus.br/CJE'), '/');
    }

    private function pegar(string $url, CookieJar $jar): ?Response
    {
        try {
            return $this->cliente($jar)->get($url);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->respirar();
        }
    }

    /**
     * POST com o corpo montado à mão: o checkbox `ImpReq` viaja com os DOIS valores, e o
     * `http_build_query` do `asForm()` não repete chave.
     *
     * @param  list<array{0:string,1:string}>  $pares
     */
    private function postar(string $url, array $pares, CookieJar $jar, string $referer): ?Response
    {
        $corpo = implode('&', array_map(
            fn (array $par) => urlencode($par[0]).'='.urlencode($par[1]),
            $pares,
        ));

        try {
            return $this->cliente($jar)
                ->withHeaders(['Referer' => $referer])
                ->withBody($corpo, 'application/x-www-form-urlencoded')
                ->post($url);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->respirar();
        }
    }

    private function cliente(CookieJar $jar): PendingRequest
    {
        $cliente = Http::withHeaders([
            'User-Agent' => self::UA,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'pt-BR,pt;q=0.9',
        ])
            ->timeout((int) config('consultas.providers.tjrj_certidoes.timeout', 45))
            ->withOptions(['cookies' => $jar]);

        $proxy = $this->proxy();

        return ($proxy['ativo'] ?? false) && filled($proxy['host'] ?? null)
            ? $cliente->withOptions(['proxy' => $this->enderecoProxy($proxy)])
            : $cliente;
    }

    private function enderecoProxy(array $proxy): string
    {
        $credencial = filled($proxy['usuario'] ?? null)
            ? rawurlencode((string) $proxy['usuario']).':'.rawurlencode((string) ($proxy['senha'] ?? '')).'@'
            : '';

        return ($proxy['tipo'] ?? 'http').'://'.$credencial.$proxy['host'].':'.((int) ($proxy['porta'] ?? 0));
    }

    /** O `<select>` que prova que o assistente avançou para a tela esperada. */
    private function naTela(Response $resposta, string $campo): bool
    {
        return str_contains($resposta->body(), 'name="'.$campo.'"');
    }

    private function siteKey(string $html): ?string
    {
        return preg_match("/sitekey'?\s*:\s*'([0-9a-f-]{20,})'/i", $html, $m) ? $m[1] : null;
    }

    /**
     * O número do requerimento na tela final.
     *
     * Duas leituras, da mais específica para a mais frouxa: o rótulo da tela e, se ele mudar de
     * grafia, o próprio formato do número (`2026.6660712.642-1`, de um requerimento real de
     * 2026-07-25). O formato sozinho é seguro aqui porque nenhuma outra tela do CJE imprime número
     * nesse desenho.
     */
    private function numeroDoRequerimento(string $html): ?string
    {
        $texto = $this->texto($html);

        if (preg_match('/requerimento[^0-9]{0,40}(\d{4}\.\d{5,9}\.\d{2,5}-\d)/iu', $texto, $m)) {
            return $m[1];
        }

        return preg_match('/\b(\d{4}\.\d{5,9}\.\d{2,5}-\d)\b/', $texto, $m) ? $m[1] : null;
    }

    /** O recado que o portal pinta quando recusa — alerta do bootstrap ou sumário de validação. */
    private function recado(string $html): ?string
    {
        foreach (['#<div[^>]*class="[^"]*(?:alert|validation-summary-errors)[^"]*"[^>]*>(.*?)</div>#si',
            '#<span[^>]*class="[^"]*field-validation-error[^"]*"[^>]*>(.*?)</span>#si'] as $padrao) {
            if (preg_match($padrao, $html, $m)) {
                $texto = $this->texto($m[1]);

                if ($texto !== '') {
                    return mb_substr($texto, 0, 300);
                }
            }
        }

        return null;
    }

    /**
     * Texto limpo e em UTF-8 — o CJE serve `charset=utf-8`, mas nem toda tela o respeita.
     *
     * 🔴 A tag vira ESPAÇO, não vazio. `strip_tags()` cola o conteúdo de células vizinhas, e numa
     * tabela sem espaço entre as tags a emissão e a validade saíam grudadas
     * (`…Capital17/09/202616/12/2026`): as duas datas deixavam de existir para qualquer padrão
     * ancorado em `\b`. A página real tem espaços e escondia isso.
     */
    private function texto(string $html): string
    {
        $limpo = (string) preg_replace('#<script.*?</script>|<style.*?</style>#si', ' ', $html);
        $utf8 = mb_check_encoding($limpo, 'UTF-8') ? $limpo : (string) mb_convert_encoding($limpo, 'UTF-8', 'Windows-1252');

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(
            (string) preg_replace('/<[^>]+>/', ' ', $utf8), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** Pausa entre requisições à origem pública gratuita — é o que mantém a porta aberta. */
    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.tjrj_certidoes.pausa_ms', 400)) * 1000);
    }

    private function captcha(): TwoCaptcha
    {
        return $this->captcha ??= app(TwoCaptcha::class);
    }

    /** @param  array<string, mixed>  $dados */
    private function resposta(string $status, ?string $mensagem, array $dados = []): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            $status === 'sucesso' ? 200 : 0,
            $dados !== [] ? ['data' => [$dados]] : ['errors' => $mensagem !== null ? [$mensagem] : [], 'data' => []],
            $mensagem,
            billable: false,
            price: $this->custo,
        );
    }
}
