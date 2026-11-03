<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Captcha\ImagemEstadual;
use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Pdf\TextoPdf;
use App\Support\Documento;
use App\Support\Egresso\CadeiaIncompleta;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * CND da SEFAZ-MA, pedida DIRETO no portal público. Aplicação JSF/RichFaces, sem login.
 *
 * Contrato medido em 2026-10-31: `docs/provedores/sefaz-ma/certidao-debitos.md`.
 *
 * 🔴 **A origem não serve o emissor do próprio certificado.** Até 31/10/2026 o MA constava como
 * "não medido, cadeia TLS incompleta", e o doc culpava o NOSSO bundle. É o contrário: o servidor
 * manda só a folha, sem o `GlobalSign GCC R3 DV TLS CA 2020`. O elo vem do campo AIA da própria
 * folha e mora em [`CadeiaIncompleta`](../../../Support/Egresso/CadeiaIncompleta.php) — a
 * verificação segue **estrita**, e não se troca isso por `verify => false`.
 *
 * ⚠️ **O captcha CUSTA, e é por decisão sua** (31/10/2026): paga-se solucionador sempre que o ato
 * sair abaixo dos ~R$ 0,24 da revenda. Aqui é OCR de imagem (RichFaces `Paint2DResource`, 100×25,
 * **4 caracteres**), ~R$ 0,015 por tentativa — a mesma faixa do MS, ~16× mais barato que revender.
 * `price` leva o que FOI gasto, nunca o preço de venda. Captcha não lido é falha NOSSA → `retry`.
 *
 * 🔴 **Os `id` do JSF são gerados e mudam quando a origem faz deploy** (`form1:j_id20` hoje). Por
 * isso o campo da resposta do captcha é achado pela ESTRUTURA — o `input` de `maxlength=4` que não
 * é o do documento — e não pelo nome. Casar pelo `j_id` quebraria calado no dia do deploy deles, e
 * o sintoma seria "a origem recusa o captcha", que manda procurar bug no lugar errado.
 *
 * Toda resposta que não for PDF nem desfecho conhecido é `retry`: afirmar "nada consta" numa tela
 * não reconhecida é o falso negativo que o `certidao_tcu` cometeu em 2026-07-29.
 */
class SefazMaCndProvider implements ConsultaProvider
{
    /** Tela de espera/erro guardada para o próximo mapeamento não custar um ato. */
    private const MAX_GUARDADO = 400000;

    public function __construct(private TwoCaptcha $ocr = new TwoCaptcha) {}

    public function nome(): string
    {
        return 'sefaz_ma_cnd';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $tipo = strtolower(trim((string) ($params['tipo'] ?? 'cnpj')));
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if (! in_array($tipo, ['cnpj', 'cpf'], true) || $documento === '') {
            return $this->falha('fatal', 400, 'A certidão da SEFAZ-MA precisa de CNPJ ou CPF.');
        }

        $api = ($params['somente_um_ato'] ?? false) === true;
        $ocr = ImagemEstadual::selecionar('MA', $api, $this->ocr);
        if (! $ocr?->configurado()) {
            return $this->falha('retry', 0, 'O leitor de captcha não está configurado para a SEFAZ-MA.');
        }

        $tentativas = $api ? 1 : max(1, (int) config('consultas.providers.sefaz_ma.tentativas_captcha', 3));
        $custoPorTentativa = (float) config('consultas.providers.sefaz_ma.custo_captcha', 0.015);
        $gasto = 0.0;

        for ($volta = 1; $volta <= $tentativas; $volta++) {
            // Sessão NOVA por tentativa: o JSF amarra o `ViewState` e o captcha à sessão, e
            // reaproveitar a anterior depois de um captcha recusado devolve o mesmo erro.
            $cliente = $this->cliente(new CookieJar);

            if (($pagina = $this->obter($cliente, $this->url('formulario_url'))) === null) {
                return $this->falha('retry', 0, 'O portal da SEFAZ-MA não respondeu ao formulário da certidão.');
            }

            if (($formulario = $this->formulario($pagina->body())) === null) {
                return $this->falha('retry', $pagina->status(),
                    'A SEFAZ-MA devolveu uma tela de formulário que não reconhecemos.', origemRespondeu: true);
            }

            // 🔴 O passo de AJAX do rádio é OBRIGATÓRIO, e isso custou um ato para descobrir:
            // mandar `tipoEmissao=2` direto fez o servlet deles estourar
            // `java.lang.NullPointerException` (31/10/2026). O navegador seleciona o tipo, o
            // RichFaces re-renderiza o campo do documento, e só então o form é submetido.
            // Vem ANTES do OCR de propósito: falhar aqui custa R$ 0.
            if ($tipo !== 'ie' && ($trocado = $this->trocarTipo($cliente, $pagina->body(), $formulario)) !== null) {
                $formulario = $trocado;
            }

            if (($texto = $this->resolverCaptcha($cliente, $formulario['captcha'], $ocr)) === null) {
                $gasto += $custoPorTentativa;

                continue;
            }

            $gasto += $custoPorTentativa;

            // 🔴 PASSO 2 de 3: "Emitir Certidão" também é AJAX, não submit. É aqui que a origem
            // confere o captcha e prepara o documento — pular este passo foi o que devolveu
            // `java.lang.NullPointerException` nos três atos de 31/10/2026.
            $pedido = $this->postar($cliente, $formulario['action'],
                $this->campos($formulario, $documento, $texto) + [
                    'AJAXREQUEST' => $formulario['container'],
                    $formulario['gatilho_emissao'] => $formulario['gatilho_emissao'],
                ]);

            if ($pedido === null) {
                return $this->falha('retry', 0, 'O portal da SEFAZ-MA não respondeu ao pedido da certidão.',
                    price: $gasto, origemRespondeu: true);
            }

            $parcial = $this->utf8($pedido->body());

            // Captcha recusado é nosso erro de leitura, não veredito: tenta de novo em sessão nova.
            if ($volta < $tentativas && $this->captchaRecusado($parcial)) {
                continue;
            }

            // 🔴 PASSO 3: a própria resposta diz se há documento para buscar. O `oncomplete` do
            // botão vem renderizado pelo servidor com `if(false)` quando NÃO há, e com a condição
            // verdadeira quando há — e aí ele clica no submit escondido, que é o que baixa o PDF.
            if (($submit = $this->submitLiberado($parcial)) === null) {
                return $this->desfecho($pedido, $tipo, $documento, $gasto, $api);
            }

            $documentoFinal = $this->postar($cliente, $formulario['action'],
                $this->campos($formulario, $documento, $texto) + [
                    $submit => (string) config('consultas.providers.sefaz_ma.rotulo_submit', 'Emitir Certidão'),
                ]);

            if ($documentoFinal === null) {
                return $this->falha('retry', 0,
                    'A SEFAZ-MA liberou a certidão mas não entregou o documento.',
                    price: $gasto, origemRespondeu: true);
            }

            return $this->desfecho($documentoFinal, $tipo, $documento, $gasto, $api);
        }

        return $this->falha('retry', 0,
            'Não conseguimos ler o captcha da SEFAZ-MA em '.$tentativas.' tentativas.', price: $gasto);
    }

    /**
     * Os dados do formulário que o POST precisa devolver intactos.
     *
     * @return array{action: string, viewstate: string, captcha: string, campo_captcha: string, campo_documento: string}|null
     */
    private function formulario(string $html): ?array
    {
        $action = $this->casar('/<form[^>]*\baction="([^"]+)"/i', $html);
        $viewstate = $this->casar('/name="javax\.faces\.ViewState"[^>]*value="([^"]*)"/i', $html);
        $captcha = $this->casar('/<img[^>]*\bsrc="([^"]+)"[^>]*\bid="[^"]*captcha[^"]*"/i', $html)
            ?: $this->casar('/<img[^>]*\bid="[^"]*captcha[^"]*"[^>]*\bsrc="([^"]+)"/i', $html);

        $texto = $this->camposDeTexto($html);
        $campoCaptcha = $this->campoPorTamanho($texto, exato: true);
        $campoDocumento = $this->campoPorTamanho($texto, exato: false, exceto: $campoCaptcha);

        $emissao = $this->gatilhoDeEmissao($html);

        if ($action === '' || $captcha === '' || $campoDocumento === '' || $campoCaptcha === ''
            || $emissao === null) {
            return null;
        }

        return [
            // A action traz o `jsessionid` embutido, e ele não é opcional: postar na URL "limpa"
            // faz o JSF tratar o pedido como sessão nova e perder o `ViewState`.
            'action' => $this->absoluta(html_entity_decode($action, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'viewstate' => $viewstate !== '' ? $viewstate : 'j_id1',
            'captcha' => $this->absoluta(html_entity_decode($captcha, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'campo_captcha' => $campoCaptcha,
            'campo_documento' => $campoDocumento,
            'container' => $emissao['container'],
            'gatilho_emissao' => $emissao['fonte'],
        ];
    }

    /**
     * O componente que PEDE a certidão, achado pela estrutura: o botão cujo `onclick` manda clicar
     * no `input` de `type=submit` da tela.
     *
     * 🔴 Nada de nome cravado, por dois motivos medidos em 31/10/2026: os `id` do JSF são gerados,
     * e o botão visível (`type=button`) NÃO é o submit — ele dispara um A4J e só o `oncomplete`
     * dele clica no submit escondido. Procurar "o botão de emitir" pelo rótulo acharia o errado.
     *
     * @return array{container: string, fonte: string}|null
     */
    private function gatilhoDeEmissao(string $html): ?array
    {
        if (preg_match('/<input[^>]*type="?submit"?[^>]*>/i', $html, $tag) !== 1
            || preg_match('/\bid="([^"]+)"/i', $tag[0], $id) !== 1) {
            return null;
        }

        preg_match_all('/<input[^>]*type="?button"?[^>]*>/i', $html, $botoes);

        foreach ($botoes[0] as $botao) {
            $onclick = html_entity_decode(
                $this->casar('/onclick="([^"]+)"/i', $botao), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (! str_contains($onclick, "getElementById('".$id[1]."')")
                && ! str_contains($onclick, 'getElementById("'.$id[1].'")')) {
                continue;
            }

            $container = $this->casar("/'containerId'\s*:\s*'([^']+)'/", $onclick);
            $fonte = $this->casar("/'parameters'\s*:\s*\{\s*'([^']+)'/", $onclick)
                ?: $this->casar("/'similarityGroupingId'\s*:\s*'([^']+)'/", $onclick);

            if ($container !== '' && $fonte !== '') {
                return ['container' => $container, 'fonte' => $fonte];
            }
        }

        return null;
    }

    /**
     * Seleciona CPF/CNPJ como um navegador: dispara o `A4J.AJAX.Submit` do rádio e relê o
     * formulário que a origem devolve re-renderizado.
     *
     * 🔴 **Sem este passo o servlet da origem ESTOURA** — medido em 31/10/2026, no primeiro ato:
     * `java.lang.NullPointerException` na tela deles, com `HTTP 200`. O `onclick` do rádio carrega
     * tudo o que o passo precisa (`containerId` → `AJAXREQUEST`, e o componente de origem como
     * parâmetro), então nada aqui é nome cravado: se a origem renumerar os `j_id`, isto acompanha.
     *
     * Devolve o formulário relido, ou `null` quando o passo não acontece — e aí seguimos com o
     * formulário de antes, que é o que o ato de 31/10 provou não bastar, mas o desfecho disso é
     * `retry`, nunca veredito.
     *
     * @param  array{action: string, viewstate: string, captcha: string, campo_captcha: string, campo_documento: string}  $formulario
     * @return array{action: string, viewstate: string, captcha: string, campo_captcha: string, campo_documento: string}|null
     */
    private function trocarTipo(PendingRequest $cliente, string $html, array $formulario): ?array
    {
        if (($gatilho = $this->gatilhoDoRadio($html)) === null) {
            return null;
        }

        $prefixo = $this->casar('/^([^:]+):/', $formulario['campo_documento']) ?: 'form1';

        $resposta = $this->postar($cliente, $formulario['action'], [
            $prefixo => $prefixo,
            $prefixo.':tipoEmissao' => '2',
            $formulario['campo_documento'] => '',
            $formulario['campo_captcha'] => '',
            'javax.faces.ViewState' => $formulario['viewstate'],
            // O RichFaces 3.3 identifica o pedido parcial pelo container e pelo componente fonte.
            'AJAXREQUEST' => $gatilho['container'],
            $gatilho['fonte'] => $gatilho['fonte'],
        ]);

        if ($resposta === null) {
            return null;
        }

        $corpo = $this->utf8($resposta->body());

        // 🔴 A resposta do A4J é PARCIAL: não tem `<form>`, `action` nem a imagem do captcha —
        // só o pedaço re-renderizado. Reparsear como se fosse página inteira devolvia `null`, e o
        // ato caía de volta no formulário de IE. Foi exatamente esse o bug dos dois atos de
        // 31/10/2026. Aqui se MESCLA: o que muda vem do parcial, o resto fica.
        $texto = $this->camposDeTexto($corpo);
        $captcha = $this->campoPorTamanho($texto, exato: true) ?: $formulario['campo_captcha'];
        $documento = $this->campoPorTamanho($texto, exato: false, exceto: $captcha);

        if ($documento === '') {
            return null;
        }

        $relido = $formulario;
        $relido['campo_documento'] = $documento;
        $relido['campo_captcha'] = $captcha;

        // O parcial re-renderiza o painel inteiro, inclusive os botões: se o gatilho mudou de id,
        // é o do parcial que vale.
        if (($emissao = $this->gatilhoDeEmissao($corpo)) !== null) {
            $relido['container'] = $emissao['container'];
            $relido['gatilho_emissao'] = $emissao['fonte'];
        }

        // O RichFaces devolve o `ViewState` da vez num span próprio.
        if (($novo = $this->casar('/id="ajax-view-state".*?name="javax\.faces\.ViewState"[^>]*value="([^"]*)"/is', $corpo)) !== '') {
            $relido['viewstate'] = $novo;
        }

        return $relido;
    }

    /**
     * O `containerId` e o componente de origem do `A4J.AJAX.Submit` do rádio de CPF/CNPJ, lidos do
     * próprio `onclick` — por isso renumeração de `j_id` no deploy da origem não quebra nada.
     *
     * @return array{container: string, fonte: string}|null
     */
    private function gatilhoDoRadio(string $html): ?array
    {
        if (preg_match('/<input[^>]*tipoEmissao[^>]*value="2"[^>]*onclick="([^"]+)"/i', $html, $tag) !== 1) {
            return null;
        }

        $onclick = html_entity_decode($tag[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $container = $this->casar("/'containerId'\s*:\s*'([^']+)'/", $onclick);
        $fonte = $this->casar("/'parameters'\s*:\s*\{\s*'([^']+)'/", $onclick)
            ?: $this->casar("/'similarityGroupingId'\s*:\s*'([^']+)'/", $onclick);

        return $container !== '' && $fonte !== ''
            ? ['container' => $container, 'fonte' => $fonte]
            : null;
    }

    /**
     * Os `input` de texto do pedaço de HTML, com o `maxlength` de cada um.
     *
     * @return array<string, int>
     */
    private function camposDeTexto(string $html): array
    {
        preg_match_all('/<input[^>]*>/i', $html, $tags);
        $campos = [];

        foreach ($tags[0] as $tag) {
            if (preg_match('/type="?text/i', $tag) !== 1
                || preg_match('/name="([^"]+)"/i', $tag, $nome) !== 1) {
                continue;
            }

            $campos[html_entity_decode($nome[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')]
                = preg_match('/maxlength="(\d+)"/i', $tag, $max) === 1 ? (int) $max[1] : 0;
        }

        return $campos;
    }

    /**
     * Acha um campo pelo TAMANHO, nunca pelo nome.
     *
     * 🔴 Duas razões, as duas medidas em 31/10/2026: os `id` do JSF são gerados e mudam no deploy
     * da origem; e o campo do documento **troca de nome** quando o tipo muda
     * (`inscricaoEstadual`, 9, para a IE → `cpfCnpj`, 14, para CPF/CNPJ). Casar por nome quebra nos
     * dois casos, e em silêncio.
     *
     * @param  array<string, int>  $campos
     * @param  bool  $exato  `true` busca o campo do captcha (tamanho exato); `false`, o do
     *                       documento (tamanho de documento para cima)
     */
    private function campoPorTamanho(array $campos, bool $exato, string $exceto = ''): string
    {
        $captcha = (int) config('consultas.providers.sefaz_ma.tamanho_captcha', 4);
        $minimo = (int) config('consultas.providers.sefaz_ma.tamanho_minimo_documento', 9);

        foreach ($campos as $nome => $tamanho) {
            if ($nome === $exceto) {
                continue;
            }

            if ($exato ? $tamanho === $captcha : $tamanho >= $minimo) {
                return $nome;
            }
        }

        return '';
    }

    /**
     * O que os POSTs mandam, com a grafia exata medida em 31/10/2026.
     *
     * 🔴 **Envio FIEL ao estado atual da tela**, como o navegador faz — a mesma lição que MT
     * cobrou: mandar um punhado de campos escolhidos a dedo é o que faz servlet estourar.
     *
     * @param  array{action: string, viewstate: string, captcha: string, campo_captcha: string, campo_documento: string, container: string, gatilho_tipo: string, gatilho_emissao: string}  $formulario
     * @return array<string, string>
     */
    private function campos(array $formulario, string $documento, string $captcha): array
    {
        $prefixo = $this->casar('/^([^:]+):/', $formulario['campo_documento']) ?: 'form1';

        return [
            // O JSF exige o nome do form como campo, senão descarta o pedido sem dizer por quê.
            $prefixo => $prefixo,
            $prefixo.':tipoEmissao' => '2',
            $formulario['campo_documento'] => $documento,
            $formulario['campo_captcha'] => $captcha,
            'javax.faces.ViewState' => $formulario['viewstate'],
        ];
    }

    /**
     * O nome do submit escondido, quando a resposta do passo 2 diz que há documento para buscar.
     *
     * 🔴 **A condição é RENDERIZADA PELO SERVIDOR**, e é o contrato inteiro do desfecho:
     * `oncomplete: function(...){ if(false){ document.getElementById('form1:btn').click() } }`.
     * Com `false` não há certidão (e o motivo está na área de mensagens); com a condição
     * verdadeira, o clique no `form1:btn` — que tem `visibility: hidden` e
     * `onclick="this.form.target='_blank'"` — é o que baixa o PDF.
     *
     * Devolve `null` quando não há liberação: aí o desfecho sai do texto, nunca de chute.
     */
    private function submitLiberado(string $corpo): ?string
    {
        if (preg_match('/if\s*\(\s*(?:false|0)\s*\)/i', $corpo) === 1) {
            return null;
        }

        return preg_match(
            '/if\s*\([^)]*\)\s*\{\s*document\.getElementById\(\s*[\'"]([^\'"]+)[\'"]\s*\)\.click\(\)/i',
            $corpo, $achado) === 1 ? $achado[1] : null;
    }

    private function resolverCaptcha(PendingRequest $cliente, string $url, TwoCaptcha|CapSolver $ocr): ?string
    {
        try {
            $imagem = $cliente->get($url);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if (! str_contains((string) $imagem->header('Content-Type'), 'image')) {
            return null;
        }

        $tamanho = (int) config('consultas.providers.sefaz_ma.tamanho_captcha', 4);

        // Tamanho fixo vai declarado: o operador devolvia 3 caracteres para desafio de 4 (lição dos
        // Bombeiros SP, 2026-10-01).
        $texto = $ocr->resolverImagem(base64_encode($imagem->body()), [
            'case' => true, 'min' => $tamanho, 'max' => $tamanho,
        ]);
        // O CapSolver não recebe min/max no ImageToTextTask: conferir antes do ato.
        if ($ocr instanceof CapSolver && (! ctype_alnum($texto ?? '') || strlen($texto ?? '') !== $tamanho)) {
            return null;
        }

        return $texto;
    }

    private function captchaRecusado(string $corpo): bool
    {
        $regex = (string) config('consultas.providers.sefaz_ma.captcha_recusado_regex', '');

        return $regex !== '' && preg_match($regex, $this->limpar($corpo)) === 1;
    }

    private function desfecho(Response $resposta, string $tipo, string $documento, float $gasto, bool $api = false): RespostaProvider
    {
        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF')
            || str_contains((string) $resposta->header('Content-Type'), 'application/pdf')) {
            if ($api) {
                return \App\Services\Consultas\Pdf\DocumentoEstadualApi::conferir('MA', $corpo, $documento,
                    $this->rawPdf($corpo, $tipo, $documento), $resposta->status(), $gasto);
            }

            return new RespostaProvider('sucesso', $resposta->status(),
                $this->rawPdf($corpo, $tipo, $documento),
                billable: false, price: $gasto, origemRespondeu: true);
        }

        $texto = $this->limpar($this->utf8($corpo));
        $restrita = (string) config('consultas.providers.sefaz_ma.restrita_regex', '');

        if ($restrita !== '' && $texto !== '' && preg_match($restrita, $texto) === 1) {
            return new RespostaProvider('sucesso', $resposta->status(), [
                'tipo_consulta' => $tipo,
                'documento' => $documento,
                'restrita_contribuinte' => true,
                'mensagem_origem' => $this->mensagem($texto),
            ], billable: false, price: $gasto, origemRespondeu: true);
        }

        $guardado = $this->guardarTelaDesconhecida($corpo);

        return $this->falha('retry', $resposta->status(),
            ($this->mensagem($texto) ?: 'A SEFAZ-MA respondeu num formato não reconhecido.')
                .($guardado !== null ? " [tela guardada em {$guardado}]" : ''),
            price: $gasto, origemRespondeu: true);
    }

    /** @return array<string, mixed> */
    private function rawPdf(string $pdf, string $tipo, string $documento): array
    {
        return array_filter([
            'tipo_consulta' => $tipo,
            'documento' => $documento,
            ...$this->camposDoTexto(TextoPdf::melhorEsforco($pdf, true)),
            'certidao_pdf_base64' => base64_encode($pdf),
            'certidao_pdf_sha256' => hash('sha256', $pdf),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Os campos do documento, MEDIDOS na certidão real 269601/26 (ato de 31/10/2026).
     *
     * 🔴 **A primeira versão destas expressões, escrita sem ver certidão nenhuma, não só errou:
     * ela INVENTOU.** O padrão genérico `(?:NÚMERO|CERTIDÃO|CND)\s*N?…` casou com
     * "CERTIDÃO" + "N" e devolveu `certidao_codigo = "EGATIVA"`, recortado de "NEGATIVA" — um
     * número falso no bloco do cliente, pior que campo vazio. Quinta UF seguida em que ler o
     * documento "de cabeça" deu errado, e a única em que o erro foi positivo em vez de nulo.
     * Por isso cada expressão abaixo cita o rótulo exato do PDF, e há teste contra o texto real.
     *
     * @return array<string, string>
     */
    private function camposDoTexto(string $bruto): array
    {
        $texto = preg_replace('/\s+/u', ' ', $bruto) ?? '';

        return [
            // "CERTIDÃO NEGATIVA DE DÉBITO"
            'situacao' => $this->casar('/CERTID.O\s+(NEGATIVA|POSITIVA(?:\s+COM\s+EFEITO\s+DE\s+NEGATIVA)?)/iu', $texto),
            // "Nº 269601/26" — o número vem SOZINHO depois do "Nº", sem a palavra certidão perto.
            'certidao_codigo' => preg_replace('/\s+/', '',
                $this->casar('/N[ºo°]\s*:?\s*(\d{3,}\s*\/\s*\d{2,4})/u', $texto)),
            // "Data da 31/10/2026 03:22:08" (o rótulo quebra no layout do PDF)
            'data_emissao' => $this->casar('/Data\s+da\s+(?:emiss.o\s+)?(\d{2}\/\d{2}\/\d{4})/iu', $texto),
            // "Validade da Certidão: 90 (noventa) dias: 29/01/2027."
            'data_validade' => $this->casar('/Validade\s+da\s+Certid.o:.*?(\d{2}\/\d{2}\/\d{4})/iu', $texto),
            'prazo_dias' => $this->casar('/Validade\s+da\s+Certid.o:\s*(\d{1,3})/iu', $texto),
        ];
    }

    private function guardarTelaDesconhecida(string $corpo): ?string
    {
        if (! (bool) config('consultas.providers.sefaz_ma.guardar_tela_desconhecida', true)) {
            return null;
        }

        try {
            $caminho = 'cnd-estadual-desconhecida/ma-'.now()->format('Ymd-His').'-'
                .substr(hash('sha256', $corpo), 0, 8).'.html';
            Storage::disk('local')->put($caminho, substr($corpo, 0, self::MAX_GUARDADO));

            return $caminho;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function cliente(CookieJar $jar): PendingRequest
    {
        $cliente = Http::timeout((int) config('consultas.providers.sefaz_ma.timeout', 60))
            ->withHeaders([
                // Identificação HONESTA, não disfarce — a lição que MT cobrou em 31/10/2026.
                'User-Agent' => (string) config('consultas.providers.sefaz_ma.user_agent',
                    'OficialData/1.0 (+https://oficialdata.com.br)'),
            ])
            ->withOptions(['cookies' => $jar]);

        // A origem não serve o próprio intermediário; o remendo mantém a verificação estrita.
        if (($bundle = CadeiaIncompleta::bundle('sefaz_ma')) !== null) {
            $cliente = $cliente->withOptions(['verify' => $bundle]);
        }

        return $cliente;
    }

    private function obter(PendingRequest $cliente, string $url): ?Response
    {
        try {
            return $cliente->get($url);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @param  array<string, string>  $campos */
    private function postar(PendingRequest $cliente, string $url, array $campos): ?Response
    {
        try {
            return $cliente->asForm()->post($url, $campos);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function absoluta(string $url): string
    {
        if (str_starts_with($url, 'http')) {
            return $url;
        }

        $partes = parse_url($this->url('formulario_url'));

        return ($partes['scheme'] ?? 'https').'://'.($partes['host'] ?? 'sistemas1.sefaz.ma.gov.br')
            .'/'.ltrim($url, '/');
    }

    private function url(string $chave): string
    {
        return (string) config("consultas.providers.sefaz_ma.{$chave}",
            'https://sistemas1.sefaz.ma.gov.br/certidoes/jsp/emissaoCertidaoNegativa/emissaoCertidaoNegativa.jsf');
    }

    private function utf8(string $corpo): string
    {
        return mb_check_encoding($corpo, 'UTF-8')
            ? $corpo
            : (string) mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }

    /** `script` e `style` saem ANTES do `strip_tags`, senão o JS da página entra no texto. */
    private function limpar(string $html): string
    {
        $visivel = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html);

        return trim((string) preg_replace('/\s+/u', ' ',
            html_entity_decode(strip_tags($visivel), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function mensagem(string $texto): string
    {
        return mb_substr($texto, 0, 220);
    }

    private function casar(string $regex, string $texto): string
    {
        return preg_match($regex, $texto, $m) ? trim($m[1]) : '';
    }

    private function falha(string $status, int $http, string $mensagem, float $price = 0.0, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, $http, [], $mensagem,
            billable: false, price: $price, origemRespondeu: $origemRespondeu);
    }
}
