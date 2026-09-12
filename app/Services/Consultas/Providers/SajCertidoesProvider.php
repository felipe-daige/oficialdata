<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\SajCertidoes\CertidaoSajPdf;
use App\Support\Documento;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Certidões de distribuição do SAJ (`{portal}/sco`) por HTTP, sem revenda — as duas etapas.
 *
 * Irmão do `EsajProvider` (que lê o processual do MESMO portal): origem pública e gratuita, "sem
 * custas" impresso na própria certidão. A InfoSimples cobrava R$ 0,24 para protocolar e R$ 0,20 por
 * conferência para ler exatamente estas telas.
 *
 * ## Medido em 2026-09-11, do IP de produção
 *
 * - **Etapa 2** (`abrirDownload.do` → `realizarDownload.do`): HTTP puro, SEM captcha. Número +
 *   data do pedido + documento devolvem `application/pdf`. O PDF da certidão 4276280 saiu com md5
 *   IDÊNTICO ao que a revenda havia entregado, e pedidos protocolados pela revenda baixam por aqui.
 *   Data errada devolve a página com *"Pedido não encontrado"*.
 * - **Etapa 1** (`abrirCadastro.do` → `captchaControleAcesso.do` → `checarAvisosEnvio.do` →
 *   `salvarCadastro.do` → `302` para `abrirResultadoCadastro.do`): tem **reCAPTCHA v3**, conferido
 *   pelo servidor ANTES dos campos. Token falso volta *"Esta página é protegida por reCAPTCHA"*.
 *   Protocolo real 100278979 (modelo 58, CNPJ da casa): certidão emitida antes da 1ª conferência.
 *
 * 🔴 **Nada é enviado sem passar por `checarAvisosEnvio.do`**, que é o mesmo aviso que a tela
 * consulta e é GRATUITO: mesmo documento + modelo em 24 h devolve `500` com *"já existe outra
 * solicitação com os mesmos dados"*. Cada pedido é ato jurídico em nome do consultado; é esta
 * conferência que torna o `retry` seguro — o reteste de um envio que chegou ao tribunal é barrado
 * aqui, em vez de virar um segundo ato.
 *
 * 🔴 **Campo de PF só vai quando a FONTE manda.** `consultarCamposPorModeloSelecionado.do` publica
 * a obrigatoriedade por modelo, e `validarDataNascimento.do` mostrou (grátis, 2026-09-11) que o
 * tribunal recusa com `500` — *"Nascidos antes de 01/01/1968 só poderão solicitar Certidão
 * diretamente no Fórum."* — quando `dtNascimento` viaja nos modelos 58, 54 e 52, que não o
 * declaram. Este provider transporta o que a fonte montou; quem sabe o modelo é ela.
 *
 * ⚠️ Status: `retry` é tudo que não protocolou por falha nossa ou da porta (formulário ausente,
 * token não resolvido ou recusado). `fatal` é recusa do tribunal sobre o PEDIDO (duplicidade,
 * campo recusado). Na etapa 2 o recado vira `erro_participante` e quem o interpreta é a fonte.
 *
 * Contrato e medições: `docs/verticais/advocacia/certidoes-distribuicao-tjsp.md` §5.
 */
class SajCertidoesProvider implements ConsultaProvider
{
    /** Navegador declarado — a mesma razão do `EsajProvider`: a origem espera um cliente comum. */
    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    private const RECUSA_CAPTCHA = 'protegida por reCAPTCHA';

    /** O que ESTA chamada gastou de fato, em R$: o token do captcha, quando houve. */
    private float $custo = 0.0;

    public function __construct(private ?CapSolver $captcha = null) {}

    public function nome(): string
    {
        return 'saj_certidoes';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->custo = 0.0;

        if (! preg_match('#^saj-certidoes/([a-z]+)/(pedido|obter)$#', $slug, $m)) {
            return $this->resposta('fatal', "Slug desconhecido no SAJ de certidões: {$slug}");
        }

        $base = rtrim((string) config("consultas.providers.saj_certidoes.portais.{$m[1]}", ''), '/');

        if ($base === '') {
            return $this->resposta('fatal', "Tribunal sem portal SAJ de certidões configurado: {$m[1]}");
        }

        return $m[2] === 'obter' ? $this->obter($base, $params) : $this->pedido($base, $params);
    }

    /** Etapa 2: baixa a certidão do pedido. Idempotente — a origem entrega o mesmo PDF sempre. */
    private function obter(string $base, array $params): RespostaProvider
    {
        $jar = new CookieJar;
        $urlFormulario = $base.'/sco/abrirDownload.do';
        $documento = Documento::normalizar((string) ($params['cpf'] ?? $params['cnpj'] ?? $params['documento'] ?? ''));
        $pf = Documento::ehCpf($documento);

        $formulario = $this->pegar($urlFormulario, $jar)?->body() ?? '';
        $csrf = $this->csrf($formulario);
        $campos = $this->camposDoFormulario($formulario, 'downloadForm');

        // 🔴 `_csrf` é do TJSP/TJMS, NÃO do SAJ. O `www2.tjal.jus.br` não declara o campo em
        // página nenhuma (medido 2026-09-12), e exigir o token aqui fazia o tribunal inteiro
        // morrer em `retry` antes da primeira requisição. Quem manda no corpo é o FORMULÁRIO:
        // sem o campo declarado, o par nem chega a ser montado no laço abaixo.
        if ($campos === []) {
            return $this->resposta('retry', 'O SAJ não entregou o formulário de download.');
        }

        // 🔴 O corpo sai dos campos que o FORMULÁRIO declara, não de uma lista fixa. É o que faz o
        // mesmo código servir TJSP e TJMS: o download do TJMS pede só número e data, e mandar
        // pessoa e documento ali seria inventar contrato com a origem.
        $conhecidos = [
            '_csrf' => (string) $csrf,
            'entity.nuPedido' => (string) ($params['numero_pedido'] ?? ''),
            'entity.dtPedido' => $this->dataDaTela((string) ($params['pedido_data'] ?? '')),
            'entity.tpPessoa' => $pf ? 'F' : 'J',
            ($pf ? 'entity.nuCpfFormatado' : 'entity.nuCnpjFormatado') => (string) Documento::formatar($documento),
        ];

        $pares = [];
        foreach ($campos as $nome => [$tipo, $padrao]) {
            if (array_key_exists($nome, $conhecidos)) {
                $pares[] = [$nome, $conhecidos[$nome]];
            } elseif (in_array($tipo, ['hidden', 'submit'], true)) {
                // Vai com o valor que o próprio formulário traz (`conversationId`, `flSegundaVia`).
                $pares[] = [$nome, $padrao];
            }
            // Campo de texto que não sabemos preencher (nome, RG, o documento do OUTRO tipo de
            // pessoa) fica de fora, como no corpo medido por `curl` que baixou as certidões.
        }

        $resposta = $this->postar($base.'/sco/realizarDownload.do', $pares, $jar, $urlFormulario);

        if ($resposta === null || ! $resposta->successful()) {
            return $this->resposta('retry', 'O SAJ não respondeu ao pedido de download.');
        }

        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF')) {
            $certidao = CertidaoSajPdf::de($corpo);

            return $this->resposta('sucesso', null, [
                'numero_pedido' => $certidao->numeroPedido() ?? (string) ($params['numero_pedido'] ?? ''),
                'certidao_codigo' => $certidao->numeroCertidao(),
                'emissao_data' => $certidao->emissao(),
                'nada_consta' => $certidao->nadaConsta(),
                'registros' => $certidao->registros(),
                'refere_se' => $certidao->refereSe(),
                'data_base' => $certidao->dataBase(),
                'validade_dias' => $certidao->validadeDias(),
                'documento_certidao' => $certidao->documento(),
                'documento_consultado' => $documento,
                // A origem serve o PDF na sessão, não por URL: vão os bytes, e o motor os arquiva.
                'comprovante_bytes_base64' => base64_encode($corpo),
            ]);
        }

        $recado = $this->recado($corpo);

        return $recado === null
            ? $this->resposta('retry', 'O SAJ devolveu uma página sem certidão e sem recado.')
            : $this->resposta('erro_participante', $recado);
    }

    /** Etapa 1: protocola o pedido. Cada chamada que chega ao `salvarCadastro.do` é ATO no tribunal. */
    private function pedido(string $base, array $params): RespostaProvider
    {
        $jar = new CookieJar;
        $urlFormulario = $base.'/sco/abrirCadastro.do';
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $pf = strtoupper((string) ($params['tipo_pessoa'] ?? '')) === 'PF';
        $tpPessoa = $pf ? 'F' : 'J';
        $campoDocumento = $pf ? 'entity.nuCpfFormatado' : 'entity.nuCnpjFormatado';
        $documentoTela = (string) Documento::formatar($documento);
        $modelo = (string) ($params['modelo'] ?? '');
        $nome = trim((string) ($params['nome'] ?? ''));
        $email = trim((string) ($params['email'] ?? ''));

        $formulario = $this->pegar($urlFormulario, $jar)?->body() ?? '';
        $csrf = $this->csrf($formulario);

        // Sem `_csrf` no TJAL (ver `obter()`): quem atesta que a página chegou é a própria página.
        if (trim($formulario) === '') {
            return $this->resposta('retry', 'O SAJ não entregou o formulário de pedido.');
        }

        $uuid = $this->uuidCaptcha($base, $csrf, $jar, $urlFormulario);

        if ($uuid === null) {
            return $this->resposta('retry', 'O SAJ não abriu a sessão de captcha do pedido.');
        }

        $aviso = $this->postar($base.'/sco/checarAvisosEnvio.do', [
            [$campoDocumento, $documentoTela],
            ['entity.cdModelo', $modelo],
            ['entity.solicitante.deEmail', $email],
            ['entity.solicitante.nmSolicitante', $nome],
            ['entity.tpPessoa', $tpPessoa],
        ], $jar, $urlFormulario, $this->cabecalhosAjax($csrf));

        if ($aviso === null) {
            return $this->resposta('retry', 'O SAJ não respondeu à conferência de avisos do pedido.');
        }

        // A tela só barra o envio quando o aviso volta como ERRO — `2xx` segue direto para o envio.
        if (! $aviso->successful()) {
            $texto = $this->texto($aviso->body());

            return $texto === ''
                ? $this->resposta('retry', 'A conferência de avisos do SAJ falhou sem recado.')
                : $this->resposta('fatal', $texto);
        }

        $token = '';
        $siteKey = $this->siteKey($formulario);

        if ($siteKey !== null) {
            $token = (string) $this->captcha()->resolverRecaptchaV3($siteKey, $urlFormulario, $this->acaoRecaptcha($formulario));

            if ($token === '') {
                return $this->resposta('retry', 'O captcha do SAJ não foi resolvido — nada foi protocolado.');
            }

            $this->custo += (float) config('consultas.providers.saj_certidoes.custo_captcha', 0.0);
        }

        $envio = $this->postar($base.'/sco/salvarCadastro.do', array_merge([
            ['pedidoIntranet', 'false'],
            ['entity.cdModelo', $modelo],
            // Duas vezes, como o navegador: o rádio e o campo oculto que o JS da tela mantém.
            ['entity.tpPessoa', $tpPessoa],
            ['entity.tpPessoa', $tpPessoa],
            ['entity.nmPesquisa', $nome],
            [$campoDocumento, $documentoTela],
        ], $this->camposPf($params), $csrf !== null ? [['_csrf', $csrf]] : [], [
            ['uuidCaptcha', $uuid],
            ['entity.solicitante.deEmail', $email],
            ['confirmacaoInformacoes', 'true'],
            ['recaptcha_response_token', $token],
        ]), $jar, $urlFormulario, [], false);

        $contexto = ['portal' => $base, 'modelo' => $modelo, 'email_envio' => $email];

        if ($envio === null) {
            // Ambíguo: a resposta não chegou, o ato pode existir. O reteste passa pelo aviso de
            // duplicidade antes de enviar, então não vira um segundo pedido.
            Log::warning('saj: envio do pedido sem resposta — o tribunal pode ter protocolado', $contexto);

            return $this->resposta('retry', 'O SAJ não respondeu ao envio do pedido.');
        }

        $destino = (string) $envio->header('Location');

        if ($envio->redirect() && str_contains($destino, 'abrirResultadoCadastro.do')) {
            [$numero, $data] = $this->dadosDoPedido($this->pegar($this->absoluta($base, $destino), $jar)?->body() ?? '');

            if ($numero === null || $data === null) {
                // O ato EXISTE e o número não foi lido. O endereço é único por pedido e o tribunal
                // escreve nele — é o fio que leva de volta ao documento.
                Log::error('saj: pedido PROTOCOLADO sem número legível na tela de resultado', $contexto);

                return $this->resposta('sucesso', null, ['email_envio' => $email, 'modelo' => $modelo]);
            }

            Log::warning('saj: pedido PROTOCOLADO no tribunal', $contexto + ['numero_pedido' => $numero, 'pedido_data' => $data]);

            return $this->resposta('sucesso', null, [
                'numero_pedido' => $numero,
                'pedido_data' => $data,
                'email_envio' => $email,
                'modelo' => $modelo,
            ]);
        }

        $recado = $this->recado($envio->body());

        if ($recado === null) {
            // ⚠️ O TJMS valida no CLIENTE: quando não protocola, devolve o formulário com os valores
            // preenchidos e NENHUM recado (medido em 2026-09-11). Sem o `302` não houve ato — que é
            // o que importa classificar —, e o motivo fica só no log.
            $formularioDeVolta = str_contains($envio->body(), 'name="cadastroForm"');
            Log::warning('saj: envio do pedido não protocolou', $contexto + [
                'http' => $envio->status(), 'formulario_de_volta' => $formularioDeVolta,
            ]);

            return $this->resposta('retry', $formularioDeVolta
                ? 'O tribunal devolveu o formulário sem protocolar o pedido.'
                : 'O SAJ devolveu uma página desconhecida ao envio do pedido.');
        }

        return str_contains($recado, self::RECUSA_CAPTCHA)
            ? $this->resposta('retry', 'O SAJ recusou o captcha — nada foi protocolado. '.$recado)
            : $this->resposta('fatal', $recado);
    }

    /**
     * Os campos de PF da tela, na ordem do formulário e só os que a FONTE mandou.
     *
     * 🔴 Quem decide o que existe aqui é o modelo, e a decisão mora na fonte
     * ({@see \App\Services\Consultas\Fontes\Advocacia\SajDistribuicaoDiretaFonteBase::camposPfDoModelo()}):
     * mandar `entity.dtNascimento` num modelo que não o declara faz o tribunal recusar todo alvo
     * nascido antes de 01/01/1968. O provider transporta; ele não inventa campo.
     *
     * @return list<array{0:string,1:string}>
     */
    private function camposPf(array $params): array
    {
        if (strtoupper((string) ($params['tipo_pessoa'] ?? '')) !== 'PF') {
            return [];
        }

        $mapa = [
            'rg' => 'entity.nuRgFormatado',
            'genero' => 'entity.flGenero',
            'nome_mae' => 'entity.nmMae',
            'nome_pai' => 'entity.nmPai',
            'birthdate' => 'entity.dtNascimento',
            // Exigidos pelo TJAL e por mais nenhum SAJ medido até aqui. Quem decide se vão é o
            // `camposPfDoModelo()` da fonte, então declarar o par aqui não muda TJSP nem TJMS.
            // A nacionalidade é campo de TEXTO na tela; o estado civil é SELECT, e o valor tem de
            // ser o CÓDIGO do tribunal — a fonte o traduz, porque a tabela muda de portal.
            // 🔴 O par do widget `spwInputSelect`: o TEXTO sozinho é recusado ("O campo
            // Nacionalidade deve ser preenchido", medido 2026-09-12) porque quem vale é o
            // CÓDIGO. Vão os dois, como a tela manda.
            'nacionalidade_codigo' => 'entity.nacionalidade.cdNacionalidade',
            'nacionalidade' => 'entity.nacionalidade.deNacionalidade',
            'estado_civil' => 'entity.estadoCivil.cdEstadoCivil',
        ];

        $pares = [];

        foreach ($mapa as $nosso => $naTela) {
            $valor = trim((string) ($params[$nosso] ?? ''));

            if ($valor !== '') {
                // A tela escreve a data em `d/m/Y`; a correlação e o alvo trabalham em ISO.
                $pares[] = [$naTela, $nosso === 'birthdate' ? $this->dataDaTela($valor) : $valor];
            }
        }

        return $pares;
    }

    private function uuidCaptcha(string $base, ?string $csrf, CookieJar $jar, string $referer): ?string
    {
        $resposta = $this->postar($base.'/sco/captchaControleAcesso.do', [['uuidCaptcha', '']], $jar, $referer,
            $this->cabecalhosAjax($csrf));
        $uuid = trim((string) (json_decode($resposta?->body() ?? '', true)['uuidCaptcha'] ?? ''));

        return $uuid !== '' ? $uuid : null;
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
     * POST com o corpo montado à mão: a tela repete `entity.tpPessoa`, e o `http_build_query` do
     * `asForm()` não repete chave.
     *
     * @param  list<array{0:string,1:string}>  $pares
     */
    private function postar(string $url, array $pares, CookieJar $jar, string $referer, array $cabecalhos = [], bool $seguirRedirect = true): ?Response
    {
        $corpo = implode('&', array_map(fn (array $par) => urlencode($par[0]).'='.urlencode($par[1]), $pares));

        try {
            return $this->cliente($jar)
                ->withHeaders($cabecalhos + ['Referer' => $referer])
                ->withOptions(['allow_redirects' => $seguirRedirect])
                ->withBody($corpo, 'application/x-www-form-urlencoded')
                ->post($url);
        } catch (\Throwable) {
            return null;
        } finally {
            $this->respirar();
        }
    }

    private function cliente(CookieJar $jar): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withHeaders(['User-Agent' => self::UA])
            ->timeout((int) config('consultas.providers.saj_certidoes.timeout', 30))
            ->withOptions(['cookies' => $jar]);
    }

    /**
     * Campos que um formulário DECLARA, na ordem, com o tipo e o valor que ele já traz.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function camposDoFormulario(string $html, string $formulario): array
    {
        if (! preg_match('#<form[^>]*name="'.preg_quote($formulario, '#').'".*?</form>#si', $html, $m)) {
            return [];
        }

        $campos = [];

        foreach (preg_match_all('#<input[^>]*>#i', $m[0], $tags) ? $tags[0] : [] as $tag) {
            preg_match('/\bname="([^"]+)"/i', $tag, $n);
            preg_match('/\btype="([^"]*)"/i', $tag, $t);
            $nome = $n[1] ?? '';
            $tipo = strtolower($t[1] ?? '');

            // `pbLimpar` limpa a tela e não é campo de envio; rádio tem um valor POR OPÇÃO, então
            // quem escolhe é quem sabe o alvo.
            if ($nome === '' || $tipo === 'button' || isset($campos[$nome])) {
                continue;
            }

            preg_match('/\bvalue="([^"]*)"/i', $tag, $v);
            $campos[$nome] = [$tipo, $tipo === 'radio' ? '' : ($v[1] ?? '')];
        }

        return $campos;
    }

    /**
     * Cabeçalhos das chamadas AJAX do SAJ. O `X-CSRF-Token` entra só quando o portal emite o
     * token — mandá-lo vazio ao TJAL seria inventar contrato com a origem.
     *
     * @return array<string, string>
     */
    private function cabecalhosAjax(?string $csrf): array
    {
        return array_filter([
            'X-CSRF-Token' => $csrf,
            'X-Requested-With' => 'XMLHttpRequest',
        ], fn ($v) => $v !== null);
    }

    private function csrf(string $html): ?string
    {
        return preg_match('/name="_csrf"\s+value="([^"]+)"/', $html, $m) ? $m[1] : null;
    }

    private function siteKey(string $html): ?string
    {
        return preg_match('#recaptcha/api\.js\?render=([A-Za-z0-9_-]+)#', $html, $m) ? $m[1] : null;
    }

    /** A ação faz parte da assinatura do token — lida do JS da página, nunca inventada. */
    private function acaoRecaptcha(string $html): string
    {
        return preg_match("/grecaptcha\.execute\([^)]*?action:\s*'([^']+)'/", $html, $m)
            ? $m[1]
            : (string) config('consultas.providers.saj_certidoes.acao_recaptcha', 'consulta');
    }

    /** O recado que o SAJ pinta em `#mensagemRetorno` — recusa, aviso ou "não encontrado". */
    private function recado(string $html): ?string
    {
        if (! preg_match('#id="mensagemRetorno"[^>]*>(.*?)</td>#s', $html, $m)) {
            return null;
        }

        $texto = $this->texto($m[1]);

        return $texto !== '' ? $texto : null;
    }

    /** @return array{0:?string,1:?string} número e data (`d/m/Y`) do pedido recém-protocolado */
    private function dadosDoPedido(string $html): array
    {
        $numero = preg_match('#N\S*mero do Pedido</label>.*?<span[^>]*>\s*(\d+)\s*</span>#s', $html, $n) ? $n[1] : null;
        $data = preg_match('#Data do Pedido</label>.*?<span[^>]*>\s*(\d{2}/\d{2}/\d{4})\s*</span>#s', $html, $d) ? $d[1] : null;

        return [$numero, $data];
    }

    /** A tela pede `d/m/Y`; a correlação guarda ISO. `Carbon::parse` leria `10/09` como m/d. */
    private function dataDaTela(string $data): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($data), $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : trim($data);
    }

    /** Texto limpo e em UTF-8 — o aviso de duplicidade chega em ISO-8859-1. */
    private function texto(string $html): string
    {
        $utf8 = mb_check_encoding($html, 'UTF-8') ? $html : (string) mb_convert_encoding($html, 'UTF-8', 'Windows-1252');

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($utf8), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function absoluta(string $base, string $local): string
    {
        return str_starts_with($local, 'http') ? $local : $base.'/'.ltrim($local, '/');
    }

    private function captcha(): CapSolver
    {
        return $this->captcha ??= app(CapSolver::class);
    }

    /** Pausa entre requisições à origem pública — é o que mantém a porta aberta. */
    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.saj_certidoes.pausa_ms', 300)) * 1000);
    }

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
