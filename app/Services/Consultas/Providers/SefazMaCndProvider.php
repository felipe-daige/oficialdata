<?php

namespace App\Services\Consultas\Providers;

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

        if (! $this->ocr->configurado()) {
            return $this->falha('retry', 0, 'O leitor de captcha não está configurado para a SEFAZ-MA.');
        }

        $tentativas = max(1, (int) config('consultas.providers.sefaz_ma.tentativas_captcha', 3));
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

            if (($texto = $this->resolverCaptcha($cliente, $formulario['captcha'])) === null) {
                $gasto += $custoPorTentativa;

                continue;
            }

            $gasto += $custoPorTentativa;

            $resposta = $this->postar($cliente, $formulario['action'],
                $this->campos($formulario, $tipo, $documento, $texto));

            if ($resposta === null) {
                return $this->falha('retry', 0, 'O portal da SEFAZ-MA não respondeu ao pedido da certidão.',
                    price: $gasto, origemRespondeu: true);
            }

            // Captcha recusado é nosso erro de leitura, não veredito: tenta de novo em sessão nova.
            if ($volta < $tentativas && $this->captchaRecusado($resposta)) {
                continue;
            }

            return $this->desfecho($resposta, $tipo, $documento, $gasto);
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

        $campoDocumento = $this->casar('/<input[^>]*\bname="([^"]*inscricaoEstadual)"/i', $html);
        $campoCaptcha = $this->campoDoCaptcha($html, $campoDocumento);

        if ($action === '' || $captcha === '' || $campoDocumento === '' || $campoCaptcha === '') {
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
        ];
    }

    /**
     * O campo da resposta do captcha: o `input` de texto com `maxlength=4` que não é o do
     * documento. Achado pela estrutura porque o nome é um `j_id` gerado pelo JSF.
     */
    private function campoDoCaptcha(string $html, string $campoDocumento): string
    {
        $tamanho = (int) config('consultas.providers.sefaz_ma.tamanho_captcha', 4);

        preg_match_all('/<input[^>]*>/i', $html, $tags);

        foreach ($tags[0] as $tag) {
            if (preg_match('/type="?text/i', $tag) !== 1
                || preg_match('/maxlength="'.$tamanho.'"/i', $tag) !== 1
                || preg_match('/name="([^"]+)"/i', $tag, $nome) !== 1
                || $nome[1] === $campoDocumento) {
                continue;
            }

            return $nome[1];
        }

        return '';
    }

    /**
     * O que o POST manda, com a grafia exata medida em 31/10/2026.
     *
     * @param  array{action: string, viewstate: string, captcha: string, campo_captcha: string, campo_documento: string}  $formulario
     * @return array<string, string>
     */
    private function campos(array $formulario, string $tipo, string $documento, string $captcha): array
    {
        $prefixo = $this->casar('/^([^:]+):/', $formulario['campo_documento']) ?: 'form1';

        return [
            // O JSF exige o nome do form como campo, senão descarta o pedido sem dizer por quê.
            $prefixo => $prefixo,
            // ⚠️ HIPÓTESE a confirmar no 1º ato: `1` é Inscrição Estadual e `2` é CPF/CNPJ, e
            // trocar o rádio na tela dispara um `A4J.AJAX.Submit` que troca a máscara do MESMO
            // campo. Mandamos `2` com o documento no campo de sempre, sem o passo de AJAX.
            $prefixo.':tipoEmissao' => '2',
            $formulario['campo_documento'] => $documento,
            $formulario['campo_captcha'] => $captcha,
            'javax.faces.ViewState' => $formulario['viewstate'],
            $prefixo.':btn' => (string) config('consultas.providers.sefaz_ma.rotulo_submit', 'Emitir Certidão'),
        ];
    }

    private function resolverCaptcha(PendingRequest $cliente, string $url): ?string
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
        return $this->ocr->resolverImagem(base64_encode($imagem->body()), [
            'case' => true, 'min' => $tamanho, 'max' => $tamanho,
        ]);
    }

    private function captchaRecusado(Response $resposta): bool
    {
        $regex = (string) config('consultas.providers.sefaz_ma.captcha_recusado_regex', '');

        return $regex !== '' && preg_match($regex, $this->limpar($this->utf8($resposta->body()))) === 1;
    }

    private function desfecho(Response $resposta, string $tipo, string $documento, float $gasto): RespostaProvider
    {
        $corpo = $resposta->body();

        if (str_starts_with($corpo, '%PDF')
            || str_contains((string) $resposta->header('Content-Type'), 'application/pdf')) {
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
     * ⚠️ **As expressões abaixo são HIPÓTESE.** Nenhuma certidão do MA foi lida ainda, e em GO, BA,
     * MS e MT as primeiras tentativas de ler o documento "de cabeça" estavam TODAS erradas — em MT
     * o número só apareceu depois do ato. Campo que não casar fica vazio, e a fonte devolve
     * `INDETERMINADO` com o documento anexado em vez de chutar veredito.
     *
     * @return array<string, string>
     */
    private function camposDoTexto(string $bruto): array
    {
        $texto = preg_replace('/\s+/u', ' ', $bruto) ?? '';

        return [
            'situacao' => $this->casar('/CERTID.O\s+(NEGATIVA|POSITIVA(?:\s+COM\s+EFEITO\s+DE\s+NEGATIVA)?)/iu', $texto),
            'certidao_codigo' => $this->casar('/(?:N[ÚU]MERO|CERTID.O|CND)\s*N?[ºO°o]?\.?\s*[:\-]?\s*([\w.\/-]{6,})/iu', $texto),
            'data_emissao' => $this->casar('/(?:Data\s+(?:da\s+)?emiss.o|Emitida?\s+em)\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto),
            'data_validade' => $this->casar('/v.lida\s+at.\s*:?\s*(\d{2}\/\d{2}\/\d{4})/iu', $texto),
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
